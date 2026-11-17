<?php

namespace App;

use App\Models\NotificationDelivery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class SmsGateway
{
    public function send(NotificationDelivery $delivery): void
    {
        $delivery->increment('attempts');
        $credentials = $this->credentials();
        if (! $credentials) {
            $delivery->update(['status' => 'not_configured', 'error' => 'Twilio credentials or approved sender are not configured.']);

            return;
        }
        $booking = $delivery->booking;
        $phone = preg_replace('/[\s()\-]+/', '', $booking->guest_phone ?? '');
        if (preg_match('/^09\d{9}$/', $phone)) {
            $phone = '+63'.substr($phone, 1);
        }
        if (! preg_match('/^\+[1-9]\d{7,14}$/', $phone)) {
            $delivery->update(['status' => 'failed', 'error' => 'Guest contact number must be a valid international mobile number.']);

            return;
        }
        try {
            $response = Http::asForm()->withBasicAuth($credentials['sid'], $credentials['token'])->connectTimeout(5)->timeout(15)
                ->post('https://api.twilio.com/2010-04-01/Accounts/'.$credentials['sid'].'/Messages.json', [
                    'To' => $phone, 'From' => $credentials['from'],
                    'Body' => 'NextGen Pascual Resort: booking '.$booking->reference.' '.$delivery->event.'. Dates '.$booking->check_in->toDateString().' to '.$booking->check_out->toDateString().'. Contact the resort for assistance.',
                ]);
        } catch (ConnectionException $exception) {
            $delivery->update(['status' => 'outcome_unknown', 'error' => 'SMS request timed out or the connection failed. Check the provider console before sending again.']);

            return;
        }
        if (! $response->successful() || ! preg_match('/^SM[a-f0-9]{32}$/i', (string) $response->json('sid'))) {
            $delivery->update(['status' => 'failed', 'error' => 'SMS provider did not accept the request. Verify credentials and sender permissions.']);

            return;
        }
        $delivery->update(['provider_reference' => $response->json('sid'), 'status' => 'accepted_by_provider', 'error' => null]);
    }

    public function refresh(NotificationDelivery $delivery): void
    {
        $credentials = $this->credentials();
        abort_unless($credentials && preg_match('/^SM[a-f0-9]{32}$/i', (string) $delivery->provider_reference), 422, 'A configured provider and message reference are required.');
        try {
            $response = Http::withBasicAuth($credentials['sid'], $credentials['token'])->connectTimeout(5)->timeout(15)
                ->get('https://api.twilio.com/2010-04-01/Accounts/'.$credentials['sid'].'/Messages/'.$delivery->provider_reference.'.json');
        } catch (ConnectionException $exception) {
            abort(502, 'The SMS provider could not be reached. Existing delivery status was preserved.');
        }
        if (! $response->successful() || $response->json('sid') !== $delivery->provider_reference) {
            abort(502, 'The provider could not verify this message status.');
        }
        $status = $response->json('status');
        $delivery->update(['status' => match ($status) {
            'delivered' => 'delivered', 'undelivered', 'failed', 'canceled' => 'failed', default => 'accepted_by_provider',
        }, 'error' => in_array($status, ['failed', 'undelivered', 'canceled'], true) ? 'Provider reported '.$status.'.' : null]);
    }

    /** @return array{sid: string, token: string, from: string}|null */
    private function credentials(): ?array
    {
        if (! config('sms.enabled') || ! config('sms.account_sid') || ! config('sms.auth_token') || ! config('sms.from')) {
            return null;
        }

        return ['sid' => config('sms.account_sid'), 'token' => config('sms.auth_token'), 'from' => config('sms.from')];
    }
}
