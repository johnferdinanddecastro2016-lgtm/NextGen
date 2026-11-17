<?php

namespace Tests\Integration;

use App\Models\Booking;
use App\Models\NotificationDelivery;
use App\SmsGateway;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsTransportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_real_php_transport_submits_form_and_checks_provider_status_through_simulation(): void
    {
        $this->configureProxy();
        $booking = Booking::factory()->create(['guest_phone' => '09171234567']);
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed', 'channel' => 'sms']);

        (new SmsGateway)->send($delivery);
        $this->assertSame('accepted_by_provider', $delivery->fresh()->status);
        (new SmsGateway)->refresh($delivery->fresh());

        $this->assertSame('delivered', $delivery->fresh()->status);
    }

    public function test_real_provider_rejection_preserves_failed_status(): void
    {
        $this->configureProxy();
        $booking = Booking::factory()->create(['guest_phone' => '09171234567']);
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'reject-test', 'channel' => 'sms']);

        (new SmsGateway)->send($delivery);

        $this->assertSame('failed', $delivery->fresh()->status);
    }

    private function configureProxy(): void
    {
        $proxy = getenv('HTTPS_PROXY');
        $certificate = getenv('NODE_EXTRA_CA_CERTS');
        $this->assertIsString($proxy, 'Run this transport suite with Postman simulation --proxy --lift.');
        $this->assertStringContainsString('127.0.0.1:7012', $proxy);
        config(['sms.enabled' => true, 'sms.account_sid' => 'ACtest', 'sms.auth_token' => 'simulation-only-token', 'sms.from' => '+15551234567']);
        Http::globalOptions(['proxy' => $proxy, 'verify' => $certificate ?: true]);
    }
}
