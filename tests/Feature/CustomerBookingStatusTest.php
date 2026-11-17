<?php

namespace Tests\Feature;

use App\BookingStatusNotification;
use App\Jobs\DeliverBookingNotification;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CustomerBookingStatusTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['owner'])]
    #[TestWith(['staff'])]
    public function test_cash_booking_confirmation_is_connected_across_customer_pages_until_cash_is_recorded(string $role): void
    {
        Queue::fake([DeliverBookingNotification::class]);
        $customer = User::factory()->create(['role' => 'user']);
        $actor = User::factory()->create(['role' => $role]);
        $booking = Booking::factory()->create(['customer_user_id' => $customer->id, 'payment_method' => 'cash', 'guest_phone' => '09171234567']);
        $lookup = ['reference' => $booking->reference, 'phone' => $booking->guest_phone];

        $this->actingAs($customer)->get(route('my-booking'))->assertOk()->assertSee('data-status="pending"', false);
        $this->actingAs($actor)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();

        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertDatabaseCount('payments', 0);
        $this->actingAs($customer)->get(route('my-booking'))->assertOk()->assertSee('data-status="confirmed"', false)->assertDontSee('data-status="to-pay"', false);
        $this->get(route('bookings.show', $booking))->assertOk()->assertSee('data-status="confirmed"', false)->assertSee('Please pay cash at the resort front desk.');
        $this->get(route('my-booking', ['status' => 'confirmed']))->assertOk()->assertViewHas('bookings', fn ($bookings): bool => $bookings->pluck('id')->all() === [$booking->id]);
        $this->get(route('my-booking', ['status' => 'to-pay']))->assertOk()->assertViewHas('bookings', fn ($bookings): bool => $bookings->isEmpty());
        $this->get(route('customer.notifications'))->assertOk()->assertSee('Booking confirmed')->assertDontSee('To Pay')->assertDontSee('Payment verified — Paid');
        $this->postJson('/api/v1/lookup', $lookup)->assertOk()->assertJsonPath('status', 'confirmed')->assertJsonPath('payment_status', 'Unpaid');

        $this->actingAs($actor)->post(route('payments.store'), ['booking_id' => $booking->id, 'method' => 'cash', 'amount' => $booking->total_amount])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payments', ['booking_id' => $booking->id, 'status' => 'paid', 'method' => 'cash']);
        $this->actingAs($customer)->get(route('customer.notifications'))->assertOk()->assertSee('Payment verified — Paid')->assertDontSee('To Pay');
        $this->postJson('/api/v1/lookup', $lookup)->assertOk()->assertJsonPath('status', 'confirmed')->assertJsonPath('payment_status', 'Paid')->assertJsonPath('balance', 0);
        Queue::assertPushed(DeliverBookingNotification::class);
    }

    public function test_customer_status_moves_from_pending_to_pay_then_confirmed_after_payment_review(): void
    {
        Queue::fake([DeliverBookingNotification::class]);
        $customer = User::factory()->create(['role' => 'user']);
        $owner = User::factory()->create(['role' => 'owner']);
        $booking = Booking::factory()->create(['customer_user_id' => $customer->id, 'payment_method' => 'gcash']);

        $this->actingAs($customer)->get(route('my-booking'))->assertOk()->assertSee('data-status="pending"', false);
        $this->actingAs($owner)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->actingAs($customer)->get(route('bookings.show', $booking))->assertOk()->assertSee('data-status="to-pay"', false);
        $this->get(route('customer.notifications'))->assertOk()->assertSee('Booking approved — To Pay');
        $payment = Payment::create(['booking_id' => $booking->id, 'amount' => 1750, 'method' => 'gcash', 'status' => 'pending']);
        $this->get(route('my-booking'))->assertOk()->assertSee('data-status="to-pay"', false);
        $this->actingAs($owner)->patch(route('payments.review', $payment), ['status' => 'paid'])->assertSessionHasNoErrors();
        $this->actingAs($customer)->get(route('my-booking'))->assertOk()->assertSee('data-status="confirmed"', false)->assertDontSee('data-status="to-pay"', false);
        Queue::assertPushed(DeliverBookingNotification::class);
    }

    #[TestWith(['pending'])]
    #[TestWith(['failed'])]
    #[TestWith(['refunded'])]
    public function test_unverified_or_refunded_payments_keep_the_customer_status_to_pay(string $paymentStatus): void
    {
        $customer = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['customer_user_id' => $customer->id, 'status' => 'confirmed']);
        Payment::create(['booking_id' => $booking->id, 'amount' => 1750, 'method' => 'gcash', 'status' => $paymentStatus]);

        $this->actingAs($customer)->get(route('my-booking'))->assertOk()->assertSee('data-status="to-pay"', false);

        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_customer_status_filters_match_the_displayed_status(): void
    {
        $customer = User::factory()->create(['role' => 'user']);
        $unpaid = Booking::factory()->create(['customer_user_id' => $customer->id, 'status' => 'confirmed']);
        $paid = Booking::factory()->create(['customer_user_id' => $customer->id, 'status' => 'confirmed']);
        Payment::create(['booking_id' => $paid->id, 'amount' => 1750, 'method' => 'cash', 'status' => 'paid']);

        $this->actingAs($customer)->get(route('my-booking', ['status' => 'to-pay']))->assertOk()
            ->assertViewHas('bookings', fn ($bookings): bool => $bookings->pluck('id')->all() === [$unpaid->id]);
        $this->get(route('my-booking', ['status' => 'confirmed']))->assertOk()
            ->assertViewHas('bookings', fn ($bookings): bool => $bookings->pluck('id')->all() === [$paid->id]);
    }

    public function test_confirmation_email_does_not_claim_an_unpaid_booking_is_confirmed(): void
    {
        $booking = Booking::factory()->create(['status' => 'confirmed', 'payment_method' => 'gcash']);

        $message = (new BookingStatusNotification($booking->id, 'confirmed', $booking->resource->name, $booking->check_in->toDateString(), $booking->check_out->toDateString()))->toMail(new \stdClass);

        $this->assertStringContainsString('To Pay', $message->subject);
        $this->assertStringNotContainsString('Booking confirmed', $message->subject);
    }

    public function test_public_reservation_lookup_reports_to_pay_until_payment_is_verified(): void
    {
        $booking = Booking::factory()->create(['status' => 'confirmed', 'guest_phone' => '09171234567']);
        $credentials = ['reference' => $booking->reference, 'phone' => $booking->guest_phone];

        $this->postJson('/api/v1/lookup', $credentials)->assertOk()->assertJsonPath('status', 'to-pay');

        Payment::create(['booking_id' => $booking->id, 'amount' => 1750, 'method' => 'cash', 'status' => 'paid']);
        $this->postJson('/api/v1/lookup', $credentials)->assertOk()->assertJsonPath('status', 'confirmed');
    }
}
