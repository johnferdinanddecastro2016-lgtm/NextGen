<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResortSetting extends Model
{
    protected $fillable = ['key', 'value'];

    /** @return array<string, mixed> */
    public static function values(): array
    {
        return array_replace([
            'resort_name' => 'NEXTGEN PASCUAL RESORT',
            'introduction' => 'Welcome to your next relaxing getaway.',
            'contact_email' => '', 'contact_phone' => '', 'address' => '',
            'gcash_account_name' => '', 'gcash_number' => '',
            'bank_name' => '', 'bank_account_name' => '', 'bank_account_number' => '',
            'check_in_time' => '14:00', 'check_out_time' => '12:00',
            'cancellation_notice_hours' => 24, 'reschedule_notice_hours' => 24,
            'booking_terms' => 'DEFAULT — owner review required. Requests are subject to confirmation.',
            'cancellation_policy' => 'DEFAULT — owner review required. Contact the resort about refunds.',
            'rescheduling_policy' => 'DEFAULT — owner review required. Changes depend on availability and revised rates.',
            'privacy_notice' => 'DEFAULT — owner review required. Contact details are used to manage your reservation. Contact the resort for access, correction, or retention questions.',
        ], static::pluck('value', 'key')->all());
    }

    /** @return array{bank_name: string|null, account_name: string|null, number: string|null, qr_path: string|null} */
    public static function paymentAccount(string $method): array
    {
        if ($method === 'gcash') {
            return [
                'bank_name' => null,
                'account_name' => static::where('key', 'gcash_account_name')->value('value') ?: config('payments.gcash.account_name'),
                'number' => static::where('key', 'gcash_number')->value('value') ?: config('payments.gcash.number'),
                'qr_path' => static::where('key', 'gcash_qr_path')->value('value'),
            ];
        }

        if ($method === 'bank_transfer') {
            $account = config('payments.bank_transfer', []);

            return [
                'bank_name' => static::where('key', 'bank_name')->value('value') ?: ($account['bank_name'] ?? null),
                'account_name' => static::where('key', 'bank_account_name')->value('value') ?: ($account['account_name'] ?? null),
                'number' => static::where('key', 'bank_account_number')->value('value') ?: ($account['account_number'] ?? null),
                'qr_path' => static::where('key', 'bank_qr_path')->value('value'),
            ];
        }

        return ['bank_name' => null, 'account_name' => null, 'number' => null, 'qr_path' => null];
    }
}
