<?php

namespace Tests\Feature;

use App\BookingStatusNotification;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SrsRequirementsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_date_search_excludes_overlaps_but_allows_adjacent_stays(): void
    {
        $this->travelTo('2026-11-05 10:00:00');
        $staff = User::factory()->create(['role' => 'staff']);
        $room = Resource::factory()->create(['name' => 'Reserved space']);
        Booking::factory()->create(['resource_id' => $room->id, 'check_in' => '2026-12-01', 'check_out' => '2026-12-03', 'status' => 'confirmed']);
        $query = ['check_in' => '2026-12-02', 'check_out' => '2026-12-04'];

        $this->actingAs($staff)->get(route('resources.index', $query))->assertOk()->assertDontSee('Reserved space');
        $this->get(route('resources.index', ['check_in' => '2026-12-03', 'check_out' => '2026-12-05']))->assertOk()->assertSee('Reserved space');
        $this->get(route('resources.index', ['check_in' => '2026-12-03']))->assertSessionHasErrors('check_out');
    }

    public function test_confirmation_updates_occupancy_and_cancellation_releases_the_room(): void
    {
        $this->travelTo('2026-11-05 10:00:00');
        Notification::fake();
        $staff = User::factory()->create(['role' => 'staff']);
        $room = Resource::factory()->create();
        $booking = Booking::factory()->create(['resource_id' => $room->id, 'check_in' => '2026-11-05', 'check_out' => '2026-11-07']);

        Payment::create(['booking_id' => $booking->id, 'amount' => $booking->deposit_amount, 'method' => 'cash', 'status' => 'paid']);
        $this->actingAs($staff)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertSame('booked', $room->fresh()->status);
        $this->post(route('bookings.cancel', $booking), ['cancellation_reason' => 'Guest requested cancellation'])->assertSessionHasNoErrors();

        $this->assertSame('available', $room->fresh()->status);
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame('Guest requested cancellation', $booking->fresh()->cancellation_reason);
        Notification::assertSentOnDemand(BookingStatusNotification::class, fn ($notification, $channels, $notifiable): bool => $notification->status === 'confirmed' && $notifiable->routes['mail'] === $booking->guest_email);
        $this->assertDatabaseHas('activities', ['type' => 'booking_updated', 'subject_id' => $booking->id]);
    }

    #[TestWith(['owner'])]
    #[TestWith(['staff'])]
    public function test_admin_and_staff_can_confirm_and_cancel_with_a_reason(string $role): void
    {
        Notification::fake();
        $actor = User::factory()->create(['role' => $role]);
        $booking = Booking::factory()->create();

        Payment::create(['booking_id' => $booking->id, 'amount' => $booking->deposit_amount, 'method' => 'cash', 'status' => 'paid']);
        $this->actingAs($actor)->get(route('bookings.index'))->assertOk()->assertSee('Confirm')->assertSee('cancellation_reason');
        $this->actingAs($actor)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->post(route('bookings.cancel', $booking), ['cancellation_reason' => 'Room maintenance'])->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame('Room maintenance', $booking->fresh()->cancellation_reason);
        $this->get(route('bookings.show', $booking))->assertOk()->assertSee('Room maintenance');
    }

    public function test_staff_cannot_cancel_without_a_reason(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create();

        $this->actingAs($staff)->post(route('bookings.cancel', $booking))->assertSessionHasErrors('cancellation_reason');
        $this->put(route('bookings.update', $booking), ['status' => 'cancelled'])->assertSessionHasErrors('cancellation_reason');

        $this->assertSame('pending', $booking->fresh()->status);
    }

    public function test_future_reservations_do_not_permanently_block_other_dates(): void
    {
        $this->travelTo('2026-11-05 10:00:00');
        Notification::fake();
        $staff = User::factory()->create(['role' => 'staff']);
        $room = Resource::factory()->create();
        $booking = Booking::factory()->create(['resource_id' => $room->id, 'check_in' => '2026-12-01', 'check_out' => '2026-12-03']);

        Payment::create(['booking_id' => $booking->id, 'amount' => $booking->deposit_amount, 'method' => 'cash', 'status' => 'paid']);
        $this->actingAs($staff)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertSame('booked', $room->fresh()->status);
        $this->post(route('bookings.store'), $this->payload($room, '2026-12-03', '2026-12-05'))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_customer_can_reschedule_and_cancel_only_their_own_booking(): void
    {
        $this->travelTo('2026-11-05 10:00:00');
        Notification::fake();
        $customer = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $customer->id, 'check_in' => '2026-12-01', 'check_out' => '2026-12-03']);
        $other = Booking::factory()->create();

        $this->actingAs($customer)->post(route('bookings.reschedule', $booking), ['check_in' => '2026-12-05', 'check_out' => '2026-12-08'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-05', $booking->fresh()->check_in->toDateString());
        $this->assertSame('7500.00', $booking->fresh()->total_amount);
        $this->post(route('bookings.cancel', $other))->assertNotFound();
        $this->post(route('bookings.cancel', $booking))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertNull($booking->fresh()->cancellation_reason);
    }

    public function test_reschedule_conflict_preserves_the_original_dates(): void
    {
        $this->travelTo('2026-11-05 10:00:00');
        $staff = User::factory()->create(['role' => 'staff']);
        $room = Resource::factory()->create();
        $booking = Booking::factory()->create(['resource_id' => $room->id, 'check_in' => '2026-12-01', 'check_out' => '2026-12-03']);
        Booking::factory()->create(['resource_id' => $room->id, 'check_in' => '2026-12-05', 'check_out' => '2026-12-07']);

        $this->actingAs($staff)->post(route('bookings.reschedule', $booking), ['check_in' => '2026-12-04', 'check_out' => '2026-12-06'])->assertSessionHasErrors('resource_id');

        $this->assertSame('2026-12-01', $booking->fresh()->check_in->toDateString());
    }

    #[TestWith(['cash'])]
    #[TestWith(['gcash'])]
    #[TestWith(['bank_transfer'])]
    #[TestWith(['card'])]
    public function test_staff_can_record_supported_payment_methods(string $method): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create();

        $this->actingAs($staff)->post(route('payments.store'), ['booking_id' => $booking->id, 'amount' => 1000, 'method' => $method, 'reference' => 'STAFF123', 'status' => 'paid'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payments', ['booking_id' => $booking->id, 'amount' => 1000, 'method' => $method]);
    }

    public function test_payment_validation_rejects_overpayment_and_unknown_methods(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['total_amount' => 1000]);
        $data = ['booking_id' => $booking->id, 'amount' => 1001, 'method' => 'cash', 'status' => 'paid'];

        $this->actingAs($staff)->post(route('payments.store'), $data)->assertSessionHasErrors('amount');
        $this->post(route('payments.store'), array_replace($data, ['amount' => 100, 'method' => 'unknown']))->assertSessionHasErrors('method');

        $this->assertDatabaseCount('payments', 0);
    }

    #[TestWith(['daily'])]
    #[TestWith(['weekly'])]
    #[TestWith(['monthly'])]
    public function test_reports_use_paid_transactions_and_support_periods_and_csv(string $period): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $booking = Booking::factory()->create();
        Payment::create(['booking_id' => $booking->id, 'amount' => 1000, 'method' => 'cash', 'status' => 'paid', 'paid_at' => '2026-12-01']);
        Payment::create(['booking_id' => $booking->id, 'amount' => 2000, 'method' => 'gcash', 'status' => 'pending']);
        $query = ['from' => '2026-12-01', 'to' => '2026-12-31', 'period' => $period];

        $this->actingAs($manager)->get(route('reports.index', $query))->assertOk()
            ->assertViewHas('totalRevenue', fn ($total): bool => (float) $total === 1000.0)
            ->assertViewHas('monthlyRevenue', fn ($rows): bool => (float) $rows->sum('revenue') === 1000.0);
        $this->get(route('reports.index', $query + ['format' => 'csv']))->assertOk()->assertDownload('resort-report-'.$period.'.csv');
    }

    public function test_guest_details_are_recorded_and_invalid_dates_are_rejected(): void
    {
        $this->travelTo('2026-11-05 10:00:00');
        Notification::fake();
        $staff = User::factory()->create(['role' => 'staff']);
        $room = Resource::factory()->create();
        $data = $this->payload($room, '2026-12-01', '2026-12-03') + ['guest_phone' => '09171234567', 'guest_address' => 'Pangasinan'];

        $this->actingAs($staff)->post(route('bookings.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('bookings', ['guest_address' => 'Pangasinan', 'guest_phone' => '09171234567']);
        $this->post(route('bookings.store'), array_replace($data, ['check_out' => '2026-11-30']))->assertSessionHasErrors('check_out');
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_cancellation_deadline_is_enforced_when_configured(): void
    {
        $this->travelTo('2026-11-05 10:00:00');
        config(['resort.check_in_time' => '14:00', 'resort.cancellation_notice_hours' => 48]);
        $customer = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $customer->id, 'check_in' => '2026-11-06', 'check_out' => '2026-11-07']);

        $this->actingAs($customer)->post(route('bookings.cancel', $booking))->assertSessionHasErrors('check_in');

        $this->assertSame('pending', $booking->fresh()->status);
    }

    public function test_same_day_facility_booking_blocks_that_day_only(): void
    {
        $this->travelTo('2026-11-05 10:00:00');
        $room = Resource::factory()->create(['type' => 'Function Hall']);
        Booking::factory()->create(['resource_id' => $room->id, 'check_in' => '2026-12-01', 'check_out' => '2026-12-01']);

        $this->assertFalse(Resource::whereKey($room->id)->availableBetween('2026-12-01', '2026-12-01')->exists());
        $this->assertTrue(Resource::whereKey($room->id)->availableBetween('2026-12-02', '2026-12-02')->exists());
    }

    public function test_scheduled_refresh_releases_checked_out_rooms(): void
    {
        $this->travelTo('2026-11-05 10:00:00');
        $room = Resource::factory()->create(['status' => 'booked']);
        Booking::factory()->create(['resource_id' => $room->id, 'status' => 'confirmed', 'check_in' => '2026-11-03', 'check_out' => '2026-11-05']);

        $this->artisan('resort:refresh-availability')->assertSuccessful();

        $this->assertSame('available', $room->fresh()->status);
    }

    public function test_cancelling_a_paid_booking_keeps_the_payment_and_audit_trail(): void
    {
        Notification::fake();
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create();
        $payment = Payment::create(['booking_id' => $booking->id, 'amount' => 1000, 'method' => 'gcash', 'status' => 'paid', 'paid_at' => today()]);

        $this->actingAs($staff)->delete(route('bookings.destroy', $booking), ['cancellation_reason' => 'Guest requested cancellation'])->assertRedirectToRoute('bookings.index');

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertModelExists($payment);
        $this->assertDatabaseHas('activities', ['subject_id' => $booking->id, 'type' => 'booking_updated']);
    }

    /** @return array<string, mixed> */
    private function payload(Resource $room, string $checkIn, string $checkOut): array
    {
        return ['guest_phone' => '09171234567', 'guest_address' => 'Pangasinan', 'guests' => 2, 'payment_method' => 'cash', 'privacy_consent' => true, 'resource_id' => $room->id, 'guest_name' => 'Guest Name', 'guest_email' => 'guest@example.test', 'check_in' => $checkIn, 'check_out' => $checkOut];
    }
}
