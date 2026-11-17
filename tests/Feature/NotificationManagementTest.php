<?php

namespace Tests\Feature;

use App\Jobs\DeliverBookingNotification;
use App\Models\Booking;
use App\Models\NotificationDelivery;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class NotificationManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_owner_can_view_notification_history_without_provider_credentials_being_exposed(): void
    {
        config(['mail.default' => 'log', 'mail.mailers.smtp.password' => 'private-mail-password', 'sms.enabled' => true, 'sms.account_sid' => 'private-sid', 'sms.auth_token' => 'private-sms-token', 'sms.from' => '+15551234567']);
        $owner = User::factory()->create(['role' => 'owner']);
        $booking = Booking::factory()->create();
        NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed', 'channel' => 'email', 'status' => 'failed']);

        $this->actingAs($owner)->get(route('notifications.index'))->assertOk()
            ->assertSee('Email & SMS delivery')->assertSee('Failed')->assertSee($booking->reference)->assertSee('Retry notification')
            ->assertDontSee('private-mail-password')->assertDontSee('private-sid')->assertDontSee('private-sms-token');
    }

    #[TestWith(['manager'])]
    #[TestWith(['staff'])]
    #[TestWith(['user'])]
    public function test_non_owners_cannot_access_notification_management(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))->get(route('notifications.index'))->assertForbidden();
    }

    public function test_guest_cannot_access_delivery_history(): void
    {
        $this->get(route('notifications.index'))->assertRedirectToRoute('login');
    }

    public function test_channel_filters_and_empty_states_work(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $booking = Booking::factory()->create();
        NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'cancelled', 'channel' => 'sms', 'status' => 'failed']);
        NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'rescheduled', 'channel' => 'email', 'status' => 'queued']);

        $this->actingAs($owner)->get(route('notifications.index', ['channel' => 'sms']))->assertOk()
            ->assertViewHas('deliveries', fn ($deliveries): bool => $deliveries->total() === 1 && $deliveries->first()->channel === 'sms');
        $this->get(route('notifications.index', ['q' => 'nonexistent-event']))->assertOk()->assertSee('No notification records match your filters.');
        $this->get(route('notifications.index', ['channel' => 'invalid']))->assertSessionHasErrors('channel');
    }

    public function test_unknown_outcomes_are_not_offered_a_retry_button(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $booking = Booking::factory()->create();
        NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed', 'channel' => 'sms', 'status' => 'outcome_unknown']);

        $this->actingAs($owner)->get(route('notifications.index'))->assertOk()->assertSee('Provider review required')->assertDontSee('Retry notification');
    }

    public function test_composite_local_fallback_is_not_reported_as_external_acceptance(): void
    {
        config(['mail.default' => 'local_fallback', 'mail.mailers.local_fallback' => ['transport' => 'failover', 'mailers' => ['array']]]);
        $booking = Booking::factory()->create();
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed', 'channel' => 'email']);

        (new DeliverBookingNotification($delivery->id))->handle();

        $this->assertSame('outcome_unknown', $delivery->fresh()->status);
        $this->assertSame(1, $delivery->fresh()->attempts);
    }

    public function test_provider_status_timeout_preserves_last_known_sms_state(): void
    {
        Http::preventStrayRequests();
        config(['sms.enabled' => true, 'sms.account_sid' => 'AC'.str_repeat('a', 32), 'sms.auth_token' => 'private-token', 'sms.from' => '+15551234567']);
        $reference = 'SM'.str_repeat('b', 32);
        Http::fake(['https://api.twilio.com/2010-04-01/Accounts/*/Messages/'.$reference.'.json' => Http::failedConnection()]);
        $owner = User::factory()->create(['role' => 'owner']);
        $booking = Booking::factory()->create();
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed', 'channel' => 'sms', 'status' => 'accepted_by_provider', 'provider_reference' => $reference]);

        $this->actingAs($owner)->postJson('/api/v1/notifications/'.$delivery->id.'/refresh')->assertStatus(502)
            ->assertJsonPath('message', 'The SMS provider could not be reached. Existing delivery status was preserved.');

        $this->assertSame('accepted_by_provider', $delivery->fresh()->status);
        $this->assertSame($reference, $delivery->fresh()->provider_reference);
    }
}
