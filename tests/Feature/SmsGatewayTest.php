<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\NotificationDelivery;
use App\SmsGateway;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsGatewayTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_unconfigured_sms_is_recorded_without_any_outbound_request(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        config(['sms.enabled' => false]);
        $booking = Booking::factory()->create();
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed', 'channel' => 'sms']);

        (new SmsGateway)->send($delivery);

        $this->assertSame('not_configured', $delivery->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_provider_acceptance_is_not_delivery_and_philippine_numbers_are_normalized(): void
    {
        Http::preventStrayRequests();
        config(['sms.enabled' => true, 'sms.account_sid' => 'ACtest', 'sms.auth_token' => 'test-token', 'sms.from' => '+15551234567']);
        Http::fake(['https://api.twilio.com/2010-04-01/Accounts/ACtest/Messages.json' => Http::response(['sid' => 'SM'.str_repeat('a', 32), 'status' => 'queued'], 201)]);
        $booking = Booking::factory()->create(['guest_phone' => '09171234567']);
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed', 'channel' => 'sms']);

        (new SmsGateway)->send($delivery);

        $this->assertSame('accepted_by_provider', $delivery->fresh()->status);
        Http::assertSent(fn ($request): bool => $request['To'] === '+639171234567' && $request->hasHeader('Authorization'));
    }

    public function test_verified_provider_delivery_updates_status_only_after_authenticated_lookup(): void
    {
        Http::preventStrayRequests();
        config(['sms.enabled' => true, 'sms.account_sid' => 'ACtest', 'sms.auth_token' => 'test-token', 'sms.from' => '+15551234567']);
        $sid = 'SM'.str_repeat('a', 32);
        Http::fake(['https://api.twilio.com/2010-04-01/Accounts/ACtest/Messages/'.$sid.'.json' => Http::response(['sid' => $sid, 'status' => 'delivered'])]);
        $booking = Booking::factory()->create();
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed', 'channel' => 'sms', 'status' => 'accepted_by_provider', 'provider_reference' => $sid]);

        (new SmsGateway)->refresh($delivery);

        $this->assertSame('delivered', $delivery->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_provider_rejection_stores_failure_without_credentials(): void
    {
        Http::preventStrayRequests();
        config(['sms.enabled' => true, 'sms.account_sid' => 'ACtest', 'sms.auth_token' => 'secret-token', 'sms.from' => '+15551234567']);
        Http::fake(['https://api.twilio.com/2010-04-01/Accounts/ACtest/Messages.json' => Http::response(['message' => 'secret-token'], 401)]);
        $booking = Booking::factory()->create(['guest_phone' => '09171234567']);
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed', 'channel' => 'sms']);

        (new SmsGateway)->send($delivery);

        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertStringNotContainsString('secret-token', $delivery->fresh()->error);
        Http::assertSentCount(1);
    }
}
