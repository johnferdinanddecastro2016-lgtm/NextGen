<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PaidNotificationTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['gcash'])]
    #[TestWith(['bank_transfer'])]
    public function test_verifying_full_payment_replaces_old_payment_reminders_with_paid(string $method): void
    {
        $customer = User::factory()->create(['role' => 'user']);
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['customer_user_id' => $customer->id, 'status' => 'confirmed', 'payment_method' => $method]);
        Notification::create(['user_id' => $customer->id, 'booking_id' => $booking->id, 'title' => 'Booking confirmed', 'message' => 'Please pay now using your selected payment method.', 'is_read' => false]);
        $payment = Payment::create(['booking_id' => $booking->id, 'amount' => $booking->total_amount, 'method' => $method, 'status' => 'pending']);

        $this->actingAs($customer)->get(route('customer.notifications'))->assertOk()->assertSee('To Pay')->assertSee('awaiting verification')->assertDontSee('Payment verified — Paid');
        $this->actingAs($staff)->patch(route('payments.review', $payment), ['status' => 'paid'])->assertSessionHasNoErrors();

        $this->actingAs($customer)->get(route('customer.notifications'))->assertOk()
            ->assertSee('Payment verified — Paid')->assertSee('No further payment is required.')
            ->assertSee('Paid · Balance:')->assertSee('View booking')
            ->assertDontSee('To Pay')->assertDontSee('Please pay')->assertDontSee('Pay now')->assertDontSee('awaiting verification');
    }

    #[TestWith(['failed', 5000])]
    #[TestWith(['refunded', 5000])]
    #[TestWith(['paid', 1750])]
    public function test_rejected_refunded_or_partial_payments_do_not_show_fully_paid(string $status, int $amount): void
    {
        $customer = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['customer_user_id' => $customer->id, 'status' => 'confirmed', 'payment_method' => 'gcash']);
        Notification::create(['user_id' => $customer->id, 'booking_id' => $booking->id, 'title' => 'Booking confirmed', 'message' => 'Please pay the remaining balance.', 'is_read' => false]);
        Payment::create(['booking_id' => $booking->id, 'amount' => $amount, 'method' => 'gcash', 'status' => $status]);

        $this->actingAs($customer)->get(route('customer.notifications'))->assertOk()
            ->assertDontSee('Payment verified — Paid')->assertDontSee('No further payment is required.')
            ->assertSee('Pay now');
    }
}
