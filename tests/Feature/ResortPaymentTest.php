<?php

namespace Tests\Feature;

use App\Jobs\DeliverBookingNotification;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ResortPaymentTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['cash', 'paid'])]
    #[TestWith(['gcash', 'pending'])]
    #[TestWith(['bank_transfer', 'pending'])]
    #[TestWith(['card', 'pending'])]
    public function test_payment_records_cash_and_requires_verification_for_transfers(string $method, string $status): void
    {
        Queue::fake([DeliverBookingNotification::class]);
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create();

        $this->actingAs($staff)->postJson('/api/v1/payments', ['booking_id' => $booking->id, 'amount' => 1000, 'method' => $method, 'reference' => 'REF123', 'paid_at' => today()->toDateString()])->assertCreated()->assertJsonPath('status', $status);

        $this->assertDatabaseHas('payments', ['booking_id' => $booking->id, 'amount' => 1000, 'status' => $status]);
        $this->assertDatabaseHas('notification_deliveries', ['booking_id' => $booking->id, 'event' => 'payment recorded']);
    }

    #[TestWith([-1])]
    #[TestWith([0])]
    #[TestWith([1000.001])]
    #[TestWith([5000.01])]
    public function test_invalid_amount_does_not_create_payment(float $amount): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['total_amount' => 5000]);

        $this->actingAs($staff)->postJson('/api/v1/payments', ['booking_id' => $booking->id, 'amount' => $amount, 'method' => 'cash', 'paid_at' => today()->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('amount');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_duplicate_transaction_reference_is_rejected(): void
    {
        Queue::fake();
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create();
        $data = ['booking_id' => $booking->id, 'amount' => 500, 'method' => 'gcash', 'reference' => 'REF123', 'paid_at' => today()->toDateString()];

        $this->actingAs($staff)->postJson('/api/v1/payments', $data)->assertCreated();
        $this->postJson('/api/v1/payments', $data)->assertUnprocessable()->assertJsonValidationErrors('reference');

        $this->assertDatabaseCount('payments', 1);
        Queue::assertPushed(DeliverBookingNotification::class);
    }

    public function test_unverified_payment_reserves_balance_until_review(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['total_amount' => 1000]);
        Payment::create(['booking_id' => $booking->id, 'amount' => 800, 'method' => 'gcash', 'status' => 'pending']);

        $this->actingAs($staff)->postJson('/api/v1/payments', ['booking_id' => $booking->id, 'amount' => 300, 'method' => 'cash', 'paid_at' => today()->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('booking_id');

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_verified_payment_cannot_be_verified_twice_and_only_owner_can_record_refund(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $owner = User::factory()->create(['role' => 'owner']);
        $booking = Booking::factory()->create();
        $payment = Payment::create(['booking_id' => $booking->id, 'amount' => 1000, 'method' => 'gcash', 'status' => 'pending', 'paid_at' => today()]);
        $url = '/api/v1/payments/'.$payment->id;

        $this->actingAs($staff)->patchJson($url, ['status' => 'paid', 'review_notes' => 'Verified in merchant account'])->assertOk()->assertJsonPath('status', 'paid');
        $this->patchJson($url, ['status' => 'paid', 'review_notes' => 'Duplicate'])->assertUnprocessable();
        $this->patchJson($url, ['status' => 'refunded', 'review_notes' => 'Refund sent'])->assertForbidden();
        $this->actingAs($owner)->patchJson($url, ['status' => 'refunded', 'review_notes' => 'Refund transaction confirmed', 'refund_reference' => 'REFUND123', 'current_password' => 'password'])->assertOk();

        $this->assertSame('refunded', $payment->fresh()->status);
        $this->assertDatabaseHas('activities', ['subject_id' => $payment->id, 'type' => 'payment_refunded']);
    }

    public function test_non_cash_payment_requires_transaction_reference(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create();

        $this->actingAs($staff)->postJson('/api/v1/payments', ['booking_id' => $booking->id, 'amount' => 100, 'method' => 'card', 'paid_at' => today()->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('reference');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cash_payment_accepts_the_philippine_calendar_date_after_utc_midnight_boundary(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-06 01:00:00', 'Asia/Manila'));
        Queue::fake([DeliverBookingNotification::class]);
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create();

        $this->actingAs($staff)->postJson('/api/v1/payments', ['booking_id' => $booking->id, 'amount' => 100, 'method' => 'cash', 'paid_at' => '2026-11-06'])->assertCreated();

        $this->assertDatabaseHas('payments', ['booking_id' => $booking->id, 'status' => 'paid']);
    }
}
