<?php

namespace Tests\Feature;

use App\BookingStatusNotification;
use App\Jobs\DeliverBookingNotification;
use App\Models\Booking;
use App\Models\NotificationDelivery;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class NotificationDeliveryTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_local_mail_transport_is_never_reported_as_external_delivery(): void
    {
        config(['mail.default' => 'array']);
        $booking = Booking::factory()->create();
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed']);

        (new DeliverBookingNotification($delivery->id))->handle();

        $this->assertSame('not_configured', $delivery->fresh()->status);
        $this->assertSame(1, $delivery->fresh()->attempts);
    }

    public function test_final_failure_records_sanitized_error_without_transport_secrets(): void
    {
        $booking = Booking::factory()->create();
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed']);

        (new DeliverBookingNotification($delivery->id))->failed(new \RuntimeException('secret-password transport credential'));

        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertStringNotContainsString('secret-password', $delivery->fresh()->error);
    }

    public function test_owner_can_retry_failed_notification(): void
    {
        Queue::fake();
        $owner = User::factory()->create(['role' => 'owner']);
        $booking = Booking::factory()->create();
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed', 'status' => 'failed']);

        $this->actingAs($owner)->postJson('/api/v1/notifications/'.$delivery->id.'/retry')->assertOk()->assertJsonPath('status', 'queued');

        Queue::assertPushed(DeliverBookingNotification::class, fn ($job): bool => $job->deliveryId === $delivery->id);
        $this->assertDatabaseHas('activities', ['subject_id' => $delivery->id, 'type' => 'notification_retried']);
    }

    public function test_accepted_notification_cannot_be_accidentally_retried(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $booking = Booking::factory()->create();
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed', 'status' => 'accepted_by_transport']);

        $this->actingAs($owner)->postJson('/api/v1/notifications/'.$delivery->id.'/retry')->assertUnprocessable();

        $this->assertSame('accepted_by_transport', $delivery->fresh()->status);
    }

    public function test_confirmation_template_contains_dates_without_credentials(): void
    {
        $message = (new BookingStatusNotification(12, 'confirmed', 'Garden room', '2026-12-01', '2026-12-03'))->toMail(new \stdClass);

        $this->assertSame('Booking #12 - Confirmed', $message->subject);
        $this->assertContains('Check-in: 2026-12-01', $message->introLines);
        $this->assertContains('Check-out: 2026-12-03', $message->introLines);
    }
}
