<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LanConfiguration;
use App\Services\PayMongoCheckoutService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class LanConfigurationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_lan_setup_enables_https_and_replaces_only_a_default_owner_password(): void
    {
        $directory = $this->workspace();
        $owner = User::factory()->create(['role' => 'owner', 'password' => 'password123', 'remember_token' => 'old-token']);

        $result = app(LanConfiguration::class)->configure('192.168.1.43', 8443, $directory.'/.env', true);

        $this->assertSame('https://192.168.1.43:8443', $result['url']);
        $this->assertSame($owner->username, $result['username']);
        $this->assertSame(32, strlen($result['password']));
        $this->assertTrue(Hash::check($result['password'], $owner->fresh()->password));
        $this->assertNull($owner->fresh()->remember_token);
        $contents = File::get($directory.'/.env');
        $this->assertStringContainsString('APP_DEBUG=false', $contents);
        $this->assertStringContainsString('APP_ENV=production', $contents);
        $this->assertStringContainsString('SESSION_SECURE_COOKIE=true', $contents);
        $this->assertStringContainsString('DB_PASSWORD=keep-existing-secret', $contents);
        $this->assertStringNotContainsString($result['password'], $contents);
        $certificate = openssl_x509_parse(File::get($result['certificate']));
        $this->assertStringContainsString('IP Address:192.168.1.43', $certificate['extensions']['subjectAltName']);
        $this->assertStringContainsString('IP Address:127.0.0.1', $certificate['extensions']['subjectAltName']);
    }

    public function test_starting_again_keeps_a_strong_owner_password_and_existing_certificate(): void
    {
        $directory = $this->workspace();
        $owner = User::factory()->create(['role' => 'owner', 'password' => 'already-strong-password123']);
        $originalHash = $owner->password;
        $configuration = app(LanConfiguration::class);
        $first = $configuration->configure('192.168.1.43', 8443, $directory.'/.env', true);
        $certificate = File::get($first['certificate']);

        $second = $configuration->configure('192.168.1.43', 8443, $directory.'/.env', true);

        $this->assertNull($second['password']);
        $this->assertSame($originalHash, $owner->fresh()->password);
        $this->assertSame($certificate, File::get($second['certificate']));
    }

    #[TestWith(['8.8.8.8'])]
    #[TestWith(['192.168.1.43;invalid'])]
    public function test_public_or_invalid_addresses_are_refused_without_changing_settings(string $address): void
    {
        $directory = $this->workspace();
        $original = File::get($directory.'/.env');
        try {
            app(LanConfiguration::class)->configure($address, 8443, $directory.'/.env');
            $this->fail('Invalid LAN address was accepted.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('private IPv4 address', $exception->getMessage());
        }
        $this->assertSame($original, File::get($directory.'/.env'));
    }

    public function test_lan_payment_switch_prevents_provider_checkout_even_with_keys_present(): void
    {
        config(['services.paymongo.enabled' => false, 'services.paymongo.secret_key' => 'sk_test_fixture', 'services.paymongo.webhook_secret' => 'fixture-secret']);

        $this->assertFalse(app(PayMongoCheckoutService::class)->isConfigured());
    }

    public function test_certificate_is_reissued_when_the_lan_address_changes_to_a_shared_prefix(): void
    {
        $directory = $this->workspace();
        $configuration = app(LanConfiguration::class);
        $first = $configuration->configure('192.168.1.43', 8443, $directory.'/.env');
        $original = File::get($first['certificate']);

        $second = $configuration->configure('192.168.1.4', 8443, $directory.'/.env');

        $this->assertNotSame($original, File::get($second['certificate']));
        $certificate = openssl_x509_parse(File::get($second['certificate']));
        $this->assertContains('IP Address:192.168.1.4', array_map('trim', explode(',', $certificate['extensions']['subjectAltName'])));
    }

    private function workspace(): string
    {
        $directory = storage_path('framework/testing/lan-'.Str::uuid());
        File::ensureDirectoryExists($directory);
        File::put($directory.'/.env', "APP_ENV=local\nAPP_DEBUG=true\nDB_PASSWORD=keep-existing-secret\n");
        config(['lan.directory' => $directory]);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($directory));

        return $directory;
    }
}
