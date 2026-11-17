<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\PayMongoCheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PayMongoWebhookController extends Controller
{
    public function __invoke(Request $request, PayMongoCheckoutService $checkout): JsonResponse
    {
        $rawPayload = $request->getContent();
        if (! $checkout->hasValidSignature($rawPayload, $request->header('Paymongo-Signature'))) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        $payload = json_decode($rawPayload, true);
        if (! is_array($payload)) {
            return response()->json(['message' => 'Invalid webhook payload.'], 400);
        }

        $event = $payload['data']['attributes']['data'] ?? $payload['data']['data'] ?? null;
        $eventType = $payload['data']['attributes']['type'] ?? $payload['data']['type'] ?? null;
        if ($eventType !== 'checkout_session.payment.paid' || ! is_array($event)) {
            return response()->json(['received' => true]);
        }

        $sessionId = $event['id'] ?? null;
        $attributes = $event['attributes'] ?? [];
        $paidProviderPayment = collect($attributes['payments'] ?? [])->first(
            fn ($providerPayment): bool => is_array($providerPayment) && data_get($providerPayment, 'attributes.status') === 'paid'
        );

        if (! is_string($sessionId) || ! is_array($paidProviderPayment)) {
            return response()->json(['received' => true]);
        }

        $providerPaymentId = $paidProviderPayment['id'] ?? null;
        $providerAmount = data_get($paidProviderPayment, 'attributes.amount');
        $currency = data_get($paidProviderPayment, 'attributes.currency');

        DB::transaction(function () use ($sessionId, $providerPaymentId, $providerAmount, $currency): void {
            $payment = Payment::where('provider_session_id', $sessionId)->lockForUpdate()->first();
            if (! $payment || $payment->status === 'paid') {
                return;
            }

            if (! is_string($providerPaymentId)) {
                Log::warning('PayMongo payment was not reconciled because the provider payment ID was missing.', ['payment_id' => $payment->id]);

                return;
            }

            if (Payment::where('provider_payment_id', $providerPaymentId)->exists()) {
                return;
            }

            $expectedAmount = (int) round((float) $payment->amount * 100);
            if ((int) $providerAmount !== $expectedAmount || $currency !== 'PHP') {
                Log::warning('PayMongo payment was not reconciled because amount or currency differed.', ['payment_id' => $payment->id]);

                return;
            }

            Booking::whereKey($payment->booking_id)->update(['updated_at' => now()]);
            $booking = Booking::lockForUpdate()->find($payment->booking_id);
            if (! $booking) {
                return;
            }

            $paidBefore = (float) $booking->payments()->where('status', 'paid')->where('id', '!=', $payment->id)->sum('amount');
            if (round($paidBefore + (float) $payment->amount, 2) > (float) $booking->total_amount) {
                Log::warning('PayMongo payment was not reconciled because it exceeds the booking balance.', ['payment_id' => $payment->id]);

                return;
            }

            $payment->update([
                'status' => 'paid',
                'paid_at' => today(),
                'provider_payment_id' => $providerPaymentId,
                'reviewed_at' => now(),
                'review_notes' => 'Payment verified automatically by PayMongo webhook.',
            ]);
            if (! $booking->payment_method) {
                $booking->update(['payment_method' => $payment->method]);
            }
            Activity::create([
                'type' => 'payment_provider_verified',
                'description' => 'PayMongo verified payment #'.$payment->id.' for booking #'.$booking->id,
                'subject_type' => Payment::class,
                'subject_id' => $payment->id,
            ]);
        }, 3);

        return response()->json(['received' => true]);
    }
}
