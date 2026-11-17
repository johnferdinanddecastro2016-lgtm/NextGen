<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RefundRecordingTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_owner_records_a_completed_manual_refund_once_and_preserves_verification_history(): void
    {
        Http::preventStrayRequests();
        $owner = User::factory()->create(['role' => 'owner']);
        $booking = Booking::factory()->create(['status' => 'cancelled']);
        $payment = Payment::create(['booking_id' => $booking->id, 'method' => 'cash', 'amount' => 1000, 'status' => 'paid', 'paid_at' => today(), 'review_notes' => 'Original verification']);
        $data = ['current_password' => 'password', 'refund_reference' => 'RETURN123', 'review_notes' => 'Cash returned to guest.'];

        $this->actingAs($owner)->post(route('payments.refund', $payment), $data)->assertSessionHasNoErrors();

        $payment->refresh();
        $this->assertSame('refunded', $payment->status);
        $this->assertStringContainsString('Original verification', $payment->review_notes);
        $this->assertStringContainsString('RETURN123', $payment->review_notes);
        $this->assertNotNull($payment->paid_at);
        $this->assertDatabaseHas('activities', ['type' => 'payment_refunded', 'user_id' => $owner->id, 'subject_id' => $payment->id]);
        $this->post(route('payments.refund', $payment), $data)->assertSessionHasErrors('status');
        $this->assertDatabaseCount('activities', 1);
        Http::assertNothingSent();
    }

    #[TestWith(['staff'])]
    #[TestWith(['manager'])]
    #[TestWith(['user'])]
    public function test_only_an_owner_can_record_refunds(string $role): void
    {
        $payment = Payment::create(['booking_id' => Booking::factory()->create()->id, 'method' => 'cash', 'amount' => 1000, 'status' => 'paid']);

        $this->actingAs(User::factory()->create(['role' => $role]))->post(route('payments.refund', $payment), [])->assertForbidden();

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_refund_requires_password_and_reference_and_cannot_override_provider_payments(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $payment = Payment::create(['booking_id' => Booking::factory()->create()->id, 'method' => 'gcash', 'amount' => 1000, 'status' => 'paid', 'provider_session_id' => 'cs_provider']);

        $this->actingAs($owner)->post(route('payments.refund', $payment), ['current_password' => 'wrong', 'review_notes' => 'Refund'])->assertSessionHasErrors(['current_password', 'refund_reference']);
        $this->post(route('payments.refund', $payment), ['current_password' => 'password', 'review_notes' => 'Refund', 'refund_reference' => 'RETURN123'])->assertSessionHasErrors('status');

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertDatabaseCount('activities', 0);
    }
}
