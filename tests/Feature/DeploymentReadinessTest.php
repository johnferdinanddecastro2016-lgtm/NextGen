<?php

namespace Tests\Feature;

use App\Jobs\DeliverBookingNotification;
use App\Models\Booking;
use App\Models\NotificationDelivery;
use App\Models\Resource;
use App\Models\User;
use App\Services\IntegrationReadiness;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DeploymentReadinessTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_sms_configuration_cannot_hide_missing_email_needed_for_customer_login(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.password' => null, 'sms.enabled' => true, 'sms.account_sid' => 'ACtest', 'sms.auth_token' => 'test-only', 'sms.from' => '+15551234567']);

        $checks = collect(app(IntegrationReadiness::class)->productionChecks())->keyBy('name');

        $this->assertFalse($checks['Notification transport']['ready']);
        $this->artisan('resort:check-production')->expectsOutputToContain('Production blockers remain')->assertFailed();
    }

    #[TestWith(['array'])]
    #[TestWith(['log'])]
    #[TestWith(['failover'])]
    #[TestWith(['roundrobin'])]
    public function test_local_or_composite_mail_alias_cannot_start_customer_otp(string $transport): void
    {
        Notification::fake();
        config(['mail.default' => 'qa_alias', 'mail.mailers.qa_alias' => ['transport' => $transport, 'mailers' => ['array']]]);
        $customer = User::factory()->create(['role' => 'user']);

        $this->post(route('login.submit'), ['login' => $customer->email, 'password' => 'password'])
            ->assertSessionHasErrors('login')->assertSessionMissing('login_otp_challenge');

        $this->assertGuest();
        $this->assertDatabaseCount('activities', 0);
        Notification::assertNothingSent();
    }

    public function test_incomplete_smtp_alias_is_reported_without_attempting_delivery(): void
    {
        Notification::fake();
        config(['mail.default' => 'qa_smtp', 'mail.mailers.qa_smtp' => ['transport' => 'smtp', 'host' => 'smtp.example.test', 'username' => 'sender@example.test', 'password' => null]]);
        $booking = Booking::factory()->create();
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed']);

        (new DeliverBookingNotification($delivery->id))->handle();

        $this->assertSame('not_configured', $delivery->fresh()->status);
        $this->assertSame(1, $delivery->fresh()->attempts);
        Notification::assertNothingSent();
    }

    public function test_local_mail_alias_is_not_reported_as_external_acceptance(): void
    {
        config(['mail.default' => 'qa_local', 'mail.mailers.qa_local' => ['transport' => 'array']]);
        $booking = Booking::factory()->create();
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'confirmed']);

        (new DeliverBookingNotification($delivery->id))->handle();

        $this->assertSame('not_configured', $delivery->fresh()->status);
        $this->assertSame(1, $delivery->fresh()->attempts);
    }

    #[TestWith([true, 'sk_test_fixture', 'test-secret', false])]
    #[TestWith([true, null, null, false])]
    #[TestWith([true, 'sk_live_fixture', 'test-secret', true])]
    #[TestWith([false, null, null, true])]
    public function test_launch_checks_require_live_checkout_or_explicit_manual_payment_mode(bool $enabled, ?string $key, ?string $webhook, bool $ready): void
    {
        config(['services.paymongo.enabled' => $enabled, 'services.paymongo.secret_key' => $key, 'services.paymongo.webhook_secret' => $webhook]);

        $checks = collect(app(IntegrationReadiness::class)->productionChecks())->keyBy('name');

        $this->assertSame($ready, $checks['Live payment mode']['ready']);
    }

    public function test_reserved_room_still_offers_booking_for_other_dates_but_rejects_overlaps(): void
    {
        $this->travelTo('2026-11-13 10:00:00');
        Notification::fake();
        $customer = User::factory()->create(['role' => 'user']);
        $room = Resource::factory()->create(['status' => 'booked']);
        Booking::factory()->create(['resource_id' => $room->id, 'status' => 'confirmed', 'check_in' => '2026-12-01', 'check_out' => '2026-12-03']);
        $data = ['resource_id' => $room->id, 'guest_name' => $customer->name, 'guest_email' => $customer->email, 'guest_phone' => '09171234567', 'guest_address' => 'Manila', 'guests' => 1, 'units' => 1, 'payment_method' => 'cash', 'privacy_consent' => true, 'check_in' => '2026-12-01', 'check_out' => '2026-12-02'];

        $this->actingAs($customer)->get(route('resources.show', $room))->assertOk()->assertSee('Book now')
            ->assertSee(route('customer.book', ['resource_id' => $room->id]), false);
        $this->post(route('customer.book.store'), $data)->assertSessionHasErrors('resource_id');
        $this->assertDatabaseCount('bookings', 1);
        $this->post(route('customer.book.store'), array_replace($data, ['check_in' => '2026-12-03', 'check_out' => '2026-12-04']))
            ->assertSessionHasNoErrors()->assertRedirectToRoute('customer.reservation');
        $this->assertDatabaseCount('bookings', 2);
        $this->assertDatabaseHas('bookings', ['resource_id' => $room->id, 'customer_user_id' => $customer->id, 'check_in' => '2026-12-03', 'status' => 'pending']);
    }
}
