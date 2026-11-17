<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PayMongoCheckoutService
{
    public function isConfigured(): bool
    {
        return config('services.paymongo.enabled', true) && filled(config('services.paymongo.secret_key'))
            && filled(config('services.paymongo.webhook_secret'));
    }

    /** @return array{session_id: string, checkout_url: string} */
    public function createSession(Payment $payment, Booking $booking, ?string $returnUrl = null): array
    {
        $secretKey = config('services.paymongo.secret_key');
        if (! filled($secretKey)) {
            throw new RuntimeException('Online checkout is not configured.');
        }

        $method = match ($payment->method) {
            'gcash' => 'gcash',
            'bank_transfer' => 'qrph',
            default => throw new RuntimeException('Unsupported checkout method.'),
        };
        $reference = 'NPR-PAY-'.$payment->id;
        $attributes = [
            'line_items' => [[
                'name' => 'Resort reservation '.$booking->reference,
                'amount' => (int) round((float) $payment->amount * 100),
                'currency' => 'PHP',
                'quantity' => 1,
            ]],
            'payment_method_types' => [$method],
            'success_url' => $returnUrl ?: route('bookings.show', $booking),
            'cancel_url' => $returnUrl ?: route('bookings.show', $booking),
            'reference_number' => $reference,
            'metadata' => [
                'payment_id' => (string) $payment->id,
                'booking_reference' => $booking->reference,
            ],
        ];

        try {
            $response = Http::asJson()
                ->withBasicAuth($secretKey, '')
                ->connectTimeout(5)
                ->timeout(15)
                ->withHeaders(['Idempotency-Key' => 'resort-payment-'.$payment->id])
                ->post('https://api.paymongo.com/v2/checkout_sessions', ['data' => ['attributes' => $attributes]]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('The payment provider could not be reached. Please try again.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException('The payment provider could not start checkout. Please try again.');
        }

        $sessionId = $response->json('data.id');
        $checkoutUrl = $response->json('data.attributes.checkout_url');
        $checkoutHost = is_string($checkoutUrl) ? parse_url($checkoutUrl, PHP_URL_HOST) : null;

        if (! is_string($sessionId) || ! is_string($checkoutUrl) || parse_url($checkoutUrl, PHP_URL_SCHEME) !== 'https' || $checkoutHost !== 'checkout.paymongo.com') {
            throw new RuntimeException('The payment provider returned an invalid checkout response.');
        }

        $payment->update([
            'reference' => $reference,
            'provider_session_id' => $sessionId,
            'checkout_url' => $checkoutUrl,
        ]);

        return ['session_id' => $sessionId, 'checkout_url' => $checkoutUrl];
    }

    public function hasValidSignature(string $rawPayload, ?string $header): bool
    {
        if (! is_string($header) || ! filled(config('services.paymongo.webhook_secret'))) {
            return false;
        }

        $parts = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, null);
            if (is_string($key) && is_string($value)) {
                $parts[$key] = $value;
            }
        }

        if (! isset($parts['t'])) {
            return false;
        }

        $signatureKey = $this->isTestSecret() ? 'te' : 'li';
        $provided = $parts[$signatureKey] ?? '';
        $expected = hash_hmac('sha256', $parts['t'].'.'.$rawPayload, config('services.paymongo.webhook_secret'));

        return $provided !== '' && hash_equals($expected, $provided);
    }

    private function isTestSecret(): bool
    {
        return str_starts_with((string) config('services.paymongo.secret_key'), 'sk_test_');
    }
}
