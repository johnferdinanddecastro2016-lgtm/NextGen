<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class LanConfiguration
{
    /** @return array{url: string, certificate: string, username: ?string, password: ?string} */
    public function configure(string $address, int $port, string $environmentFile, bool $rotateDefaultOwner = false): array
    {
        $parts = explode('.', $address);
        $private = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && (
            $parts[0] === '10' || $parts[0] === '127' || ($parts[0] === '192' && $parts[1] === '168') || ($parts[0] === '172' && (int) $parts[1] >= 16 && (int) $parts[1] <= 31)
        );
        if (! $private || $port < 1024 || $port > 65535) {
            throw new RuntimeException('Use a private IPv4 address and a port between 1024 and 65535.');
        }
        if (! is_file($environmentFile) || ! is_writable($environmentFile)) {
            throw new RuntimeException('The environment file must exist and be writable.');
        }
        $directory = (string) config('lan.directory');
        File::ensureDirectoryExists($directory, 0700);
        $original = File::get($environmentFile);
        if (! is_file($directory.'/.env.before-lan')) {
            File::put($directory.'/.env.before-lan', $original);
            chmod($directory.'/.env.before-lan', 0600);
        }
        $certificate = $this->certificate($directory, $address);
        $url = 'https://'.$address.':'.$port;
        $values = ['APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_URL' => $url, 'SESSION_DRIVER' => 'database', 'SESSION_SECURE_COOKIE' => 'true', 'SESSION_HTTP_ONLY' => 'true', 'SESSION_ENCRYPT' => 'true', 'SESSION_DOMAIN' => 'null', 'QUEUE_CONNECTION' => 'database', 'CACHE_STORE' => 'database', 'LOG_CHANNEL' => 'daily', 'LOG_LEVEL' => 'info'];
        $contents = $original;
        foreach ($values as $key => $value) {
            $contents = preg_replace('/^'.preg_quote($key, '/').'=.*/m', $key.'='.$value, $contents, -1, $count);
            if ($count === 0) {
                $contents = rtrim($contents)."\n".$key.'='.$value."\n";
            }
        }
        $username = null;
        $password = null;
        DB::transaction(function () use ($rotateDefaultOwner, &$username, &$password, $environmentFile, $contents): void {
            if ($rotateDefaultOwner) {
                $owner = User::where('role', 'owner')->where('is_active', true)->lockForUpdate()->first();
                if (! $owner) {
                    throw new RuntimeException('An active owner account is required before enabling LAN access.');
                }
                if (Hash::check('password123', $owner->password) || Hash::check('password', $owner->password)) {
                    $username = $owner->username;
                    $password = bin2hex(random_bytes(16));
                    $owner->forceFill(['password' => $password, 'remember_token' => null])->save();
                    DB::table('sessions')->where('user_id', $owner->id)->delete();
                }
            }
            if (File::put($environmentFile, $contents, true) === false) {
                throw new RuntimeException('LAN environment settings could not be saved.');
            }
        });

        return ['url' => $url, 'certificate' => $certificate, 'username' => $username, 'password' => $password];
    }

    private function certificate(string $directory, string $address): string
    {
        $path = $directory.'/site.crt';
        $keyPath = $directory.'/site.key';
        $existing = is_file($path) ? openssl_x509_parse(File::get($path)) : false;
        if ($existing && is_file($keyPath) && $existing['validTo_time_t'] > time() + 7 * 86400 && in_array('IP Address:'.$address, array_map('trim', explode(',', $existing['extensions']['subjectAltName'] ?? '')), true)) {
            return $path;
        }
        $config = $directory.'/openssl.cnf';
        File::put($config, "[req]\ndistinguished_name=dn\nreq_extensions=server\n[dn]\n[server]\nbasicConstraints=critical,CA:FALSE\nkeyUsage=critical,digitalSignature,keyEncipherment\nextendedKeyUsage=serverAuth\nsubjectAltName=@names\n[names]\nDNS.1=localhost\nIP.1=127.0.0.1\nIP.2=".$address."\n");
        $options = ['config' => $config, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
        $key = openssl_pkey_new($options);
        $request = $key ? openssl_csr_new(['commonName' => 'NextGen Resort LAN', 'organizationName' => 'NextGen Resort', 'countryName' => 'PH'], $key, $options) : false;
        $signed = $request ? openssl_csr_sign($request, null, $key, 365, ['config' => $config, 'x509_extensions' => 'server', 'digest_alg' => 'sha256'], random_int(1, PHP_INT_MAX)) : false;
        if (! $signed || ! openssl_pkey_export($key, $privateKey, null, $options) || ! openssl_x509_export($signed, $publicCertificate)) {
            throw new RuntimeException('The local HTTPS certificate could not be generated.');
        }
        File::put($keyPath, $privateKey);
        File::put($path, $publicCertificate);
        chmod($keyPath, 0600);

        return $path;
    }
}
