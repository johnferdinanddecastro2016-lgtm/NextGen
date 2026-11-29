<?php

namespace Tests\Feature;

use App\BookingStatusNotification;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\LoginOtpNotification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class UatWorkflowRegressionTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_booking_email_uses_the_configured_site_instead_of_a_stale_worker_host(bool $hasCustomer): void
    {
        config(['app.url' => 'https://nextgen.test']);
        $customer = $hasCustomer ? User::factory()->create(['role' => 'user']) : null;
        $booking = Booking::factory()->create(['created_by' => null, 'customer_user_id' => $customer?->id]);
        URL::setRequest(Request::create('https://192.168.1.29:8443'));

        $mail = (new BookingStatusNotification($booking->id, 'confirmed', $booking->resource->name, $booking->check_in->toDateString(), $booking->check_out->toDateString()))->toMail(new \stdClass);

        $this->assertSame('https://nextgen.test'.($hasCustomer ? '/bookings/'.$booking->id : '/reservation'), $mail->actionUrl);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_email_booking_destination_is_restored_after_otp_only_for_its_customer(bool $ownsBooking): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'sender@example.test', 'mail.mailers.smtp.username' => 'sender@example.test', 'mail.mailers.smtp.password' => 'test-password']);
        Notification::fake();
        $customer = User::factory()->unverified()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => null, 'customer_user_id' => $ownsBooking ? $customer->id : User::factory()->create(['role' => 'user'])->id]);
        $this->get(route('bookings.show', $booking))->assertRedirectToRoute('login');
        $this->post(route('login.submit'), ['login' => $customer->email, 'password' => 'password'])->assertRedirectToRoute('login.otp');
        $code = '';
        Notification::assertSentOnDemand(LoginOtpNotification::class, function ($notification, $channels, $notifiable) use (&$code): bool {
            preg_match('/\b[0-9]{6}\b/', implode(' ', $notification->toMail($notifiable)->introLines), $matches);
            $code = $matches[0] ?? '';

            return $code !== '';
        });

        $response = $this->post(route('login.otp.verify'), ['code' => $code]);

        $response->assertRedirectToRoute($ownsBooking ? 'bookings.show' : 'resources.index', $ownsBooking ? $booking : [])->assertSessionMissing('url.intended');
        $this->assertAuthenticatedAs($customer);
        $page = $this->get(route('bookings.show', $booking));
        if ($ownsBooking) {
            $page->assertOk();
        } else {
            $page->assertNotFound();
        }
    }

    public function test_staff_card_recording_verification_balance_and_duplicate_protection_are_connected(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['status' => 'confirmed', 'payment_method' => 'card', 'total_amount' => 1000]);
        $data = ['booking_id' => $booking->id, 'method' => 'card', 'amount' => 1000, 'reference' => 'UATCARD123'];
        $this->actingAs($staff)->get(route('bookings.show', $booking))->assertOk()->assertSee('Record payment');

        $this->post(route('payments.store'), $data)->assertSessionHasNoErrors();

        $payment = Payment::sole();
        $this->assertSame($booking->id, $payment->booking_id);
        $this->assertSame('card', $payment->method);
        $this->assertSame('pending', $payment->status);
        $this->patch(route('payments.review', $payment), ['status' => 'paid'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $payment->fresh()->status);
        $this->get(route('bookings.show', $booking))->assertOk()->assertViewHas('balance', 0);
        $this->post(route('payments.store'), $data)->assertSessionHasErrors('reference');
        $this->assertDatabaseCount('payments', 1);
    }
}
