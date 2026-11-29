<?php

namespace Tests\Feature;

use App\BookingStatusNotification;
use App\Jobs\DeliverBookingNotification;
use App\Models\Booking;
use App\Models\NotificationDelivery;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class IntegrationReadinessTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_owner_sees_setup_gaps_without_secret_values(): void
    {
        config(['mail.default' => 'array', 'sms.enabled' => false, 'services.paymongo.secret_key' => null, 'sms.auth_token' => 'private-token', 'services.paymongo.webhook_secret' => 'private-webhook-secret']);
        $owner = User::factory()->create(['role' => 'owner']);

        $this->actingAs($owner)->get(route('settings.resort'))->assertOk()
            ->assertSee('Payment & notification setup')->assertSee('Setup required')
            ->assertDontSee('private-token')->assertDontSee('private-webhook-secret');
    }

    public function test_sandbox_configuration_is_not_claimed_as_verified_live_payments(): void
    {
        config(['services.paymongo.secret_key' => 'sk_test_private', 'services.paymongo.webhook_secret' => 'private-webhook']);

        $this->actingAs(User::factory()->create(['role' => 'owner']))->get(route('settings.resort'))->assertOk()
            ->assertSee('Sandbox credentials are present')->assertSee('Configuration present')->assertDontSee('sk_test_private');
    }

    #[TestWith(['accepted_by_transport'])]
    #[TestWith(['accepted_by_provider'])]
    #[TestWith(['delivered'])]
    #[TestWith(['outcome_unknown'])]
    #[TestWith(['not_configured'])]
    public function test_notification_job_replay_does_not_resend_a_processed_message(string $status): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        $booking = Booking::factory()->create();
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed', 'channel' => 'email', 'status' => $status, 'attempts' => 1]);

        (new DeliverBookingNotification($delivery->id))->handle();

        $this->assertSame($status, $delivery->fresh()->status);
        $this->assertSame(1, $delivery->fresh()->attempts);
        Mail::assertNothingOutgoing();
    }

    public function test_invalid_mail_sender_is_reported_without_attempting_delivery(): void
    {
        Mail::fake();
        config(['mail.from.address' => 'your_verified_sender_email']);
        $booking = Booking::factory()->create();
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed', 'channel' => 'email']);

        (new DeliverBookingNotification($delivery->id))->handle();

        $this->assertSame('not_configured', $delivery->fresh()->status);
        $this->assertSame(1, $delivery->fresh()->attempts);
        Mail::assertNothingOutgoing();
    }

    public function test_guest_status_email_includes_the_reference_and_lookup_link(): void
    {
        $booking = Booking::factory()->create();

        $message = (new BookingStatusNotification($booking->id, 'pending', $booking->resource->name, $booking->check_in->toDateString(), $booking->check_out->toDateString()))->toMail(new \stdClass);

        $this->assertContains('Booking reference: '.$booking->reference, $message->introLines);
        $this->assertSame(route('customer.reservation'), $message->actionUrl);
    }

    public function test_pending_transfer_blocks_a_second_proof_without_extra_files(): void
    {
        Storage::fake('local');
        config(['services.paymongo.secret_key' => null, 'payments.gcash.account_name' => 'Resort', 'payments.gcash.number' => '09171234567']);
        $customer = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['customer_user_id' => $customer->id, 'payment_method' => 'gcash', 'total_amount' => 5000, 'status' => 'confirmed']);
        Payment::create(['booking_id' => $booking->id, 'amount' => 500, 'method' => 'gcash', 'status' => 'pending', 'reference' => 'FIRST123']);

        $this->actingAs($customer)->postJson(route('payments.submit', $booking), ['method' => 'gcash', 'amount' => 500, 'reference' => '9876543210123', 'receipt' => UploadedFile::fake()->image('proof.jpg')])
            ->assertUnprocessable()->assertJsonValidationErrors('amount');

        $this->assertDatabaseCount('payments', 1);
        Storage::disk('local')->assertDirectoryEmpty('payment-receipts');
    }
}
