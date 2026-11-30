<?php

namespace App\Services;

use App\Models\ResortSetting;
use App\Models\User;
use Aws\Ses\SesClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Mailer\Bridge\Postmark\Transport\PostmarkTransportFactory;

class IntegrationReadiness
{
    /** @return list<array{name: string, ready: bool, detail: string}> */
    public function productionChecks(): array
    {
        $settings = ResortSetting::values();
        $fresh = static function (string $key, int $seconds): bool {
            $timestamp = (int) Cache::get($key, 0);

            return $timestamp > 0 && $timestamp <= now()->timestamp && $timestamp >= now()->timestamp - $seconds;
        };
        $defaultPassword = User::whereIn('role', ['owner', 'manager', 'staff'])->get(['password'])->contains(
            fn (User $user): bool => Hash::check('password123', $user->password) || Hash::check('password', $user->password)
        );
        $policiesReviewed = collect(['booking_terms', 'cancellation_policy', 'rescheduling_policy', 'privacy_notice'])
            ->every(fn (string $key): bool => filled($settings[$key] ?? null) && ! str_starts_with($settings[$key], 'DEFAULT'));
        $integrations = collect($this->checks())->keyBy('name');
        $backupExists = is_file((string) Cache::get('operations:last_backup_path', ''));
        $mirrorExists = is_file((string) Cache::get('operations:last_backup_mirror_path', ''));
        $separateMirror = $backupExists && $mirrorExists
            && realpath((string) Cache::get('operations:last_backup_path')) !== realpath((string) Cache::get('operations:last_backup_mirror_path'));

        return [
            ['name' => 'Production environment', 'ready' => app()->isProduction(), 'detail' => 'Use APP_ENV=production on the business server.'],
            ['name' => 'Debug disabled', 'ready' => ! config('app.debug'), 'detail' => 'Use APP_DEBUG=false on the business server.'],
            ['name' => 'HTTPS URL', 'ready' => parse_url(config('app.url'), PHP_URL_SCHEME) === 'https', 'detail' => 'Set APP_URL to the actual HTTPS domain and configure the server certificate.'],
            ['name' => 'Protected sessions', 'ready' => (bool) config('session.secure') && (bool) config('session.http_only') && (bool) config('session.encrypt'), 'detail' => 'Enable secure, HTTP-only, encrypted sessions.'],
            ['name' => 'Owner access', 'ready' => User::where('role', 'owner')->where('is_active', true)->exists() && ! $defaultPassword, 'detail' => 'Keep an active owner and replace all default staff passwords before launch.'],
            ['name' => 'Business details', 'ready' => filled($settings['contact_phone']) && filter_var($settings['contact_email'], FILTER_VALIDATE_EMAIL) !== false && filled($settings['address']), 'detail' => 'Save the real business contacts and address in Resort settings.'],
            ['name' => 'Reviewed policies', 'ready' => $policiesReviewed, 'detail' => 'Replace the placeholder booking, cancellation, rescheduling, and privacy text with the actual business policies.'],
            ['name' => 'Notification transport', 'ready' => $integrations['Email notifications']['configured'], 'detail' => 'Configure external email for required customer sign-in codes and booking messages. SMS alone cannot deliver email OTP codes. Verify real inbox delivery.'],
            ['name' => 'Live payment mode', 'ready' => ! config('services.paymongo.enabled') || (app(PayMongoCheckoutService::class)->isConfigured() && str_starts_with((string) config('services.paymongo.secret_key'), 'sk_live_')), 'detail' => 'Use configured live PayMongo credentials and verify the signed webhook, or disable PAYMONGO_ENABLED to use staff-verified manual payments.'],
            ['name' => 'Queue worker observed', 'ready' => config('queue.default') !== 'sync' && config('queue.default') !== 'null' && $fresh('operations:queue_heartbeat', 180), 'detail' => 'A worker must report a heartbeat within the last three minutes.'],
            ['name' => 'Scheduler observed', 'ready' => $fresh('operations:scheduler_heartbeat', 180), 'detail' => 'The scheduler must report a heartbeat within the last three minutes.'],
            ['name' => 'Verified backup', 'ready' => $backupExists && $fresh('operations:last_backup', (int) config('backup.maximum_age_hours', 26) * 3600), 'detail' => 'Create a verified encrypted backup at least daily. Built-in snapshots support SQLite; other engines require a provider backup strategy.'],
            ['name' => 'Independent backup copy', 'ready' => $separateMirror && config('backup.mirror_independent') && filled(config('backup.mirror_directory')) && $fresh('operations:last_backup_mirror', (int) config('backup.maximum_age_hours', 26) * 3600), 'detail' => 'Copy backups to a separate protected disk or offsite mount. Set RESORT_BACKUP_MIRROR_INDEPENDENT=true only after verifying that storage survives loss of this server. A second folder alone is insufficient.'],
            ['name' => 'Restore drill', 'ready' => $fresh('operations:last_restore_test', 30 * 86400), 'detail' => 'Restore an isolated copy and verify it at least monthly.'],
        ];
    }

    /** @return list<array{name: string, configured: bool, detail: string}> */
    public function checks(): array
    {
        $mailConfigured = $this->emailConfigured();
        $smsConfigured = config('sms.enabled') && filled(config('sms.account_sid')) && filled(config('sms.auth_token')) && filled(config('sms.from'));
        $checkoutConfigured = app(PayMongoCheckoutService::class)->isConfigured();
        $testCheckout = str_starts_with((string) config('services.paymongo.secret_key'), 'sk_test_');
        $checks = [
            ['name' => 'Email notifications', 'configured' => $mailConfigured, 'detail' => $mailConfigured ? 'External transport selected. A real delivery still needs to be verified.' : 'Set a valid sender and external mail transport; log/array transports do not deliver email.'],
            ['name' => 'SMS notifications', 'configured' => (bool) $smsConfigured, 'detail' => $smsConfigured ? 'Provider credentials are present. Verify a real message in the provider console.' : 'Enable SMS and configure the provider account, token, and approved sender.'],
            ['name' => 'Online payment verification', 'configured' => $checkoutConfigured, 'detail' => $checkoutConfigured ? ($testCheckout ? 'Sandbox credentials are present. Test checkout and signed webhook delivery before enabling live payments.' : 'Credentials are present. Live checkout and signed webhook delivery still require verification.') : 'Configure PayMongo checkout and webhook secrets to enable provider-verified checkout. Manual transfers can still be reviewed by staff.'],
            ['name' => 'Background notifications', 'configured' => config('queue.default') !== 'null', 'detail' => config('queue.default') === 'sync' ? 'Notifications run immediately with the synchronous queue.' : 'Run and monitor a queue worker for the configured connection. Configuration alone does not prove the worker is running.'],
        ];
        foreach (['gcash' => 'GCash receiving account', 'bank_transfer' => 'Bank receiving account'] as $method => $label) {
            $account = ResortSetting::paymentAccount($method);
            $configured = filled($account['number']) && filled($account['account_name']) && ($method !== 'bank_transfer' || filled($account['bank_name']));
            $checks[] = ['name' => $label, 'configured' => $configured, 'detail' => $configured ? 'Receiving details are present. Staff must match each transfer with funds received.' : 'Add the verified receiving account in Payment settings before requesting transfers.'];
        }

        return $checks;
    }

    public function emailConfigured(): bool
    {
        if (filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        $mailer = config('mail.mailers.'.config('mail.default'), []);

        return match ($mailer['transport'] ?? null) {
            'emailjs' => filled(config('services.emailjs.service_id')) && filled(config('services.emailjs.template_id')) && filled(config('services.emailjs.public_key')),
            'brevo' => filled(config('services.brevo.key')),
            'smtp' => filled($mailer['host'] ?? null) && filled($mailer['username'] ?? null) && filled($mailer['password'] ?? null),
            'sendmail' => filled($mailer['path'] ?? null) && is_executable(strtok($mailer['path'], ' ')),
            'ses', 'ses-v2' => class_exists(SesClient::class) && filled(config('services.ses.key')) && filled(config('services.ses.secret')),
            'postmark' => class_exists(PostmarkTransportFactory::class) && filled(config('services.postmark.key')),
            'resend' => class_exists(\Resend::class) && filled(config('services.resend.key')),
            default => false,
        };
    }
}
