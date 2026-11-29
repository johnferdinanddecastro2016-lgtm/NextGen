<?php

namespace Tests\Feature;

use App\BookingStatusNotification;
use App\Models\Booking;
use App\Models\Notification as CustomerNotice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CustomerNotificationTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['gcash', 'GCash'])]
    #[TestWith(['bank_transfer', 'Bank Transfer'])]
    public function test_confirmation_notifies_customer_and_customer_can_submit_payment(string $method, string $label): void
    {
        Notification::fake();
        Storage::fake('local');
        config(['services.paymongo.secret_key' => null, 'payments.gcash.number' => '09171234567', 'payments.gcash.account_name' => 'Test Resort', 'payments.bank_transfer' => ['bank_name' => 'Test Bank', 'account_number' => '123456789', 'account_name' => 'Test Resort']]);
        $customer = User::factory()->create(['role' => 'user']);
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['created_by' => $customer->id, 'status' => 'pending', 'payment_method' => $method, 'total_amount' => 2000, 'deposit_amount' => 700]);

        if (! $booking->payments()->where('status', 'paid')->exists()) {
            Payment::create(['booking_id' => $booking->id, 'amount' => $booking->deposit_amount, 'method' => 'cash', 'status' => 'paid']);
        }
        $this->actingAs($staff)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();

        $notice = CustomerNotice::sole();
        $this->assertSame($customer->id, $notice->user_id);
        $this->assertSame($booking->id, $notice->booking_id);
        $this->assertFalse($notice->is_read);
        $this->assertStringContainsString('Please pay using '.$label, $notice->message);
        Notification::assertSentOnDemand(BookingStatusNotification::class);
        $this->actingAs($customer)->get(route('customer.notifications'))->assertOk()->assertSee('Pay now')->assertSee('Notifications, 1 unread');
        $this->patch(route('customer.notifications.read', $notice))->assertRedirect(route('bookings.show', $booking).'#booking-payment');
        $this->assertTrue($notice->fresh()->is_read);
        $this->get(route('bookings.show', $booking))->assertOk()->assertSee('Please pay using '.$label)->assertSee('Pay for your reservation');
        $this->post(route('payments.submit', $booking), ['method' => $method, 'amount' => 1300, 'reference' => '1234567890123', 'receipt' => UploadedFile::fake()->create('receipt.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
        $payment = Payment::where('status', 'pending')->sole();
        $this->assertSame('pending', $payment->status);
        Storage::disk('local')->assertExists($payment->receipt_path);
        $this->get(route('customer.notifications'))->assertOk()->assertDontSee('Pay now')->assertSee('awaiting verification');
    }

    public function test_repeated_confirmation_does_not_duplicate_customer_notice(): void
    {
        Notification::fake();
        $customer = User::factory()->create(['role' => 'user']);
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['created_by' => $customer->id, 'status' => 'pending']);

        if (! $booking->payments()->where('status', 'paid')->exists()) {
            Payment::create(['booking_id' => $booking->id, 'amount' => $booking->deposit_amount, 'method' => 'cash', 'status' => 'paid']);
        }
        $this->actingAs($staff)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('notifications', 1);
        Notification::assertSentOnDemand(BookingStatusNotification::class);
    }

    public function test_customers_cannot_view_or_read_another_customers_notice_or_booking(): void
    {
        $customer = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $other->id]);
        $notice = CustomerNotice::create(['user_id' => $other->id, 'booking_id' => $booking->id, 'title' => 'Private confirmation', 'message' => 'Private booking details', 'is_read' => false]);

        $this->actingAs($customer)->get(route('customer.notifications'))->assertOk()->assertDontSee('Private booking details');
        $this->patch(route('customer.notifications.read', $notice))->assertNotFound();
        $this->get(route('bookings.show', $booking))->assertNotFound();

        $this->assertFalse($notice->fresh()->is_read);
    }

    public function test_guest_and_staff_cannot_access_customer_notifications(): void
    {
        $this->get(route('customer.notifications'))->assertRedirectToRoute('login');
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->get(route('customer.notifications'))->assertForbidden();
    }

    public function test_cash_confirmation_directs_customer_to_front_desk(): void
    {
        Notification::fake();
        $customer = User::factory()->create(['role' => 'user']);
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['created_by' => $customer->id, 'status' => 'pending', 'payment_method' => 'cash']);

        if (! $booking->payments()->where('status', 'paid')->exists()) {
            Payment::create(['booking_id' => $booking->id, 'amount' => $booking->deposit_amount, 'method' => 'cash', 'status' => 'paid']);
        }
        $this->actingAs($staff)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();

        $this->assertStringContainsString('Please pay cash at the resort front desk', CustomerNotice::sole()->message);
        $this->actingAs($customer)->get(route('customer.notifications'))->assertOk()->assertDontSee('Pay now')->assertSee('View booking');
        Notification::assertSentOnDemand(BookingStatusNotification::class);
    }

    public function test_pending_booking_cannot_accept_customer_payment(): void
    {
        $customer = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $customer->id, 'status' => 'pending']);

        $this->actingAs($customer)->post(route('payments.submit', $booking), ['method' => 'cash'])->assertSessionHasErrors('method');

        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_fully_paid_confirmation_shows_booking_without_requesting_more_payment(): void
    {
        Notification::fake();
        $customer = User::factory()->create(['role' => 'user']);
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['created_by' => $customer->id, 'status' => 'pending', 'payment_method' => 'gcash', 'total_amount' => 2000]);
        Payment::create(['booking_id' => $booking->id, 'method' => 'gcash', 'amount' => 2000, 'status' => 'paid']);

        if (! $booking->payments()->where('status', 'paid')->exists()) {
            Payment::create(['booking_id' => $booking->id, 'amount' => $booking->deposit_amount, 'method' => 'cash', 'status' => 'paid']);
        }
        $this->actingAs($staff)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('Please pay', CustomerNotice::sole()->message);
        $this->actingAs($customer)->get(route('customer.notifications'))->assertOk()->assertDontSee('Pay now')->assertSee('View booking');
        Notification::assertSentOnDemand(BookingStatusNotification::class);
    }

    public function test_confirmation_of_staff_created_booking_does_not_notify_staff_as_customer(): void
    {
        Notification::fake();
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['created_by' => $staff->id, 'status' => 'pending']);

        if (! $booking->payments()->where('status', 'paid')->exists()) {
            Payment::create(['booking_id' => $booking->id, 'amount' => $booking->deposit_amount, 'method' => 'cash', 'status' => 'paid']);
        }
        $this->actingAs($staff)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('notifications', 0);
        Notification::assertSentOnDemand(BookingStatusNotification::class);
    }
}
