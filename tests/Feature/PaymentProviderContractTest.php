<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PaymentProviderContractTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['gcash', 'gcash'])]
    #[TestWith(['bank_transfer', 'qrph'])]
    public function test_checkout_sends_the_saved_method_and_centavo_amount_then_waits_for_verification(string $method, string $providerMethod): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.paymongo.com/v2/checkout_sessions' => Http::response(['data' => ['id' => 'cs_contract', 'attributes' => ['checkout_url' => 'https://checkout.paymongo.com/cs_contract']]])]);
        config(['services.paymongo.secret_key' => 'sk_test_contract', 'services.paymongo.webhook_secret' => 'contract-secret']);
        $customer = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['customer_user_id' => $customer->id, 'payment_method' => $method, 'status' => 'confirmed']);

        $this->actingAs($customer)->post(route('payments.submit', $booking), ['method' => $method, 'amount' => 5000])->assertRedirect('https://checkout.paymongo.com/cs_contract');

        $payment = Payment::sole();
        $this->assertSame('pending', $payment->status);
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertSame('cs_contract', $payment->provider_session_id);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.paymongo.com/v2/checkout_sessions'
            && $request['data']['attributes']['line_items'][0]['amount'] === 500000
            && $request['data']['attributes']['line_items'][0]['currency'] === 'PHP'
            && $request['data']['attributes']['payment_method_types'] === [$providerMethod]
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('sk_test_contract:'))
            && $request->hasHeader('Idempotency-Key', 'resort-payment-'.$payment->id));
        Http::assertSentCount(1);
    }

    #[TestWith(['timeout'])]
    #[TestWith(['rejected'])]
    #[TestWith(['unsafe_redirect'])]
    public function test_checkout_failure_preserves_confirmed_booking_and_does_not_credit_balance(string $failure): void
    {
        Http::preventStrayRequests();
        $response = match ($failure) {
            'timeout' => Http::failedConnection(),
            'rejected' => Http::response(['errors' => [['code' => 'api_key_invalid']]], 401),
            default => Http::response(['data' => ['id' => 'cs_contract', 'attributes' => ['checkout_url' => 'https://untrusted.example/checkout']]]),
        };
        Http::fake(['https://api.paymongo.com/v2/checkout_sessions' => $response]);
        config(['services.paymongo.secret_key' => 'sk_test_contract', 'services.paymongo.webhook_secret' => 'contract-secret']);
        $customer = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['customer_user_id' => $customer->id, 'payment_method' => 'gcash', 'status' => 'confirmed']);

        $this->actingAs($customer)->postJson(route('payments.submit', $booking), ['method' => 'gcash', 'amount' => 5000])->assertUnprocessable()->assertJsonValidationErrors('method');

        $payment = Payment::sole();
        $this->assertSame('failed', $payment->status);
        $this->assertNull($payment->paid_at);
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertSame(0, $booking->payments()->where('status', 'paid')->count());
        Http::assertSentCount(1);
    }

    #[TestWith([69999, 'PHP', 'paid'])]
    #[TestWith([70000, 'USD', 'paid'])]
    #[TestWith([70000, 'PHP', 'failed'])]
    public function test_signed_webhook_with_unmatched_transaction_does_not_credit_payment(int $amount, string $currency, string $status): void
    {
        config(['services.paymongo.secret_key' => 'sk_test_contract', 'services.paymongo.webhook_secret' => 'contract-secret']);
        $booking = Booking::factory()->create();
        $payment = Payment::create(['booking_id' => $booking->id, 'method' => 'gcash', 'amount' => 700, 'status' => 'pending', 'provider_session_id' => 'cs_contract']);
        $payload = json_encode(['data' => ['type' => 'event', 'attributes' => ['type' => 'checkout_session.payment.paid', 'data' => ['id' => 'cs_contract', 'attributes' => ['payments' => [['id' => 'pay_contract', 'attributes' => ['status' => $status, 'amount' => $amount, 'currency' => $currency]]]]]]]], JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $signature = 't='.$timestamp.',te='.hash_hmac('sha256', $timestamp.'.'.$payload, 'contract-secret');

        $this->call('POST', route('webhooks.paymongo'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_PAYMONGO_SIGNATURE' => $signature], $payload)->assertOk();

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertNull($payment->fresh()->provider_payment_id);
        $this->assertSame('pending', $booking->fresh()->status);
        $this->assertDatabaseCount('activities', 0);
    }
}
