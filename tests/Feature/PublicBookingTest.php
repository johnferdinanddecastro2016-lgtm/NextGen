<?php

namespace Tests\Feature;

use App\BookingStatusNotification;
use App\Models\Booking;
use App\Models\ResortSetting;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicBookingTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_staff_reservation_persists_price_customer_consent_and_notification(): void
    {
        Notification::fake();
        $room = Resource::factory()->create(['rate' => 1200, 'capacity' => 3]);

        $staff = User::factory()->create(['role' => 'staff']);
        $response = $this->actingAs($staff)->postJson('/api/v1/reservations', $this->payload($room) + ['total_amount' => 1, 'status' => 'confirmed']);

        $response->assertCreated()->assertJsonPath('total_amount', '2400.00')->assertJsonPath('status', 'pending');
        $booking = Booking::sole();
        $this->assertNotNull($booking->privacy_consented_at);
        $this->assertSame($staff->id, $booking->created_by);
        $this->assertDatabaseHas('customers', ['id' => $booking->customer_id, 'email' => 'guest@example.test']);
        $this->assertDatabaseHas('activities', ['subject_id' => $booking->id, 'type' => 'booking_created']);
        $this->assertDatabaseHas('notification_deliveries', ['booking_id' => $booking->id, 'event' => 'pending']);
        Notification::assertSentOnDemand(BookingStatusNotification::class);
        $this->postJson('/api/v1/lookup', ['reference' => $booking->reference, 'phone' => $booking->guest_phone])
            ->assertOk()->assertJsonPath('balance', 2400)->assertJsonMissingPath('guest_email')->assertJsonMissingPath('lookup_hash');
    }

    #[DataProvider('invalidReservations')]
    public function test_invalid_guest_reservation_returns_422_without_creating_records(array $changes, string $field): void
    {
        Notification::fake();
        $this->travelTo('2026-11-06 10:00:00');
        $room = Resource::factory()->create(['capacity' => 4]);

        $this->actingAs(User::factory()->create(['role' => 'staff']))->postJson('/api/v1/reservations', array_replace($this->payload($room), $changes))->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseCount('customers', 0);
        Notification::assertNothingSent();
    }

    public static function invalidReservations(): array
    {
        return [
            'missing name' => [['guest_name' => ''], 'guest_name'], 'invalid email' => [['guest_email' => 'invalid'], 'guest_email'],
            'missing phone' => [['guest_phone' => ''], 'guest_phone'], 'past date' => [['check_in' => '2020-01-01'], 'check_in'],
            'reversed dates' => [['check_out' => '2026-11-20'], 'check_out'], 'missing checkout' => [['check_out' => null], 'check_out'],
            'zero guests' => [['guests' => 0], 'guests'], 'capacity exceeded' => [['guests' => 5], 'guests'],
            'fractional guests' => [['guests' => 1.5], 'guests'], 'missing consent' => [['privacy_consent' => false], 'privacy_consent'],
            'unknown resource' => [['resource_id' => 99999], 'resource_id'], 'array email' => [['guest_email' => []], 'guest_email'],
            'long name' => [['guest_name' => str_repeat('x', 256)], 'guest_name'],
        ];
    }

    public function test_overlap_is_rejected_and_cancellation_releases_dates(): void
    {
        Notification::fake();
        $room = Resource::factory()->create();
        $payload = $this->payload($room);

        $this->actingAs(User::factory()->create(['role' => 'staff']));
        $first = $this->postJson('/api/v1/reservations', $payload)->assertCreated();
        $this->postJson('/api/v1/reservations', $payload)->assertUnprocessable()->assertJsonValidationErrors('resource_id');
        $this->postJson('/api/v1/reservation-change', ['reference' => $first->json('reference'), 'phone' => $payload['guest_phone'], 'action' => 'cancel'])->assertOk()->assertJsonPath('status', 'cancelled');
        $this->postJson('/api/v1/reservations', $payload)->assertCreated();

        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_wrong_key_and_unknown_reference_return_identical_404(): void
    {
        $booking = Booking::factory()->create(['lookup_hash' => hash('sha256', 'correct-secret')]);

        $wrong = $this->postJson('/api/v1/lookup', ['reference' => $booking->reference, 'secret' => 'wrong-secret'])->assertNotFound();
        $missing = $this->postJson('/api/v1/lookup', ['reference' => 'NPR-MISSING', 'secret' => 'wrong-secret'])->assertNotFound();

        $this->assertSame($wrong->json('message'), $missing->json('message'));
    }

    public function test_configured_reschedule_notice_prevents_late_changes(): void
    {
        $this->travelTo('2026-11-06 10:00:00');
        ResortSetting::create(['key' => 'reschedule_notice_hours', 'value' => '72']);
        $booking = Booking::factory()->create(['check_in' => '2026-11-07', 'check_out' => '2026-11-08', 'lookup_hash' => hash('sha256', 'secret')]);

        $this->postJson('/api/v1/reservation-change', ['reference' => $booking->reference, 'secret' => 'secret', 'action' => 'reschedule', 'check_in' => '2026-11-20', 'check_out' => '2026-11-21'])->assertUnprocessable()->assertJsonValidationErrors('check_in');

        $this->assertSame('2026-11-07', $booking->fresh()->check_in->toDateString());
    }

    public function test_combined_availability_filters_exclude_wrong_capacity_type_price_and_dates(): void
    {
        $room = Resource::factory()->create(['type' => 'Room', 'rate' => 1500, 'capacity' => 4]);
        Resource::factory()->create(['type' => 'Cottage', 'rate' => 1500, 'capacity' => 4]);
        Resource::factory()->create(['type' => 'Room', 'rate' => 3000, 'capacity' => 4]);
        Resource::factory()->create(['type' => 'Room', 'rate' => 1500, 'capacity' => 2]);
        $reserved = Resource::factory()->create(['type' => 'Room', 'rate' => 1500, 'capacity' => 4]);
        Booking::factory()->create(['resource_id' => $reserved->id, 'check_in' => '2026-12-01', 'check_out' => '2026-12-03']);

        $this->getJson('/api/v1/resources?'.http_build_query(['check_in' => '2026-12-01', 'check_out' => '2026-12-03', 'guests' => 3, 'type' => 'Room', 'min_price' => 1000, 'max_price' => 2000]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $room->id);
    }

    private function payload(Resource $room): array
    {
        return ['guest_address' => 'Manila', 'payment_method' => 'cash', 'resource_id' => $room->id, 'guest_name' => 'Guest Name', 'guest_email' => 'guest@example.test', 'guest_phone' => '09171234567', 'check_in' => today()->addDays(20)->toDateString(), 'check_out' => today()->addDays(22)->toDateString(), 'guests' => 2, 'privacy_consent' => true];
    }

    public function test_stale_booked_label_does_not_permanently_block_open_dates(): void
    {
        $room = Resource::factory()->create(['status' => 'booked']);

        $this->getJson('/api/v1/resources?check_in=2030-12-01&check_out=2030-12-03')->assertOk()->assertJsonPath('data.0.id', $room->id);
    }
}
