<?php

namespace Tests\Feature;

use App\BookingStatusNotification;
use App\BookingWorkflow;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DfdWorkflowTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['confirmed'])]
    #[TestWith(['checked-in'])]
    public function test_reserved_rooms_block_only_overlapping_dates(string $status): void
    {
        $this->travelTo('2026-11-10 10:00:00');
        $room = Resource::factory()->create();
        Booking::factory()->create(['resource_id' => $room->id, 'status' => $status, 'check_in' => '2026-12-01', 'check_out' => '2026-12-03']);

        $this->getJson('/api/v1/resources?check_in=2026-12-01&check_out=2026-12-02')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/resources?check_in=2026-12-03&check_out=2026-12-04')->assertOk()->assertJsonPath('data.0.id', $room->id);
        $this->getJson('/api/v1/resources?check_in=2026-11-20&check_out=2026-11-21')->assertOk()->assertJsonPath('data.0.id', $room->id);
    }

    public function test_future_booking_marks_room_reserved_but_keeps_other_dates_available(): void
    {
        $this->travelTo('2026-11-10 10:00:00');
        $room = Resource::factory()->create(['status' => 'booked']);
        Booking::factory()->create(['resource_id' => $room->id, 'status' => 'confirmed', 'check_in' => '2026-12-01', 'check_out' => '2026-12-03']);

        app(BookingWorkflow::class)->syncAvailability($room->fresh());

        $this->assertSame('booked', $room->fresh()->status);
        $this->assertTrue(Resource::whereKey($room->id)->availableBetween('2026-11-20', '2026-11-21')->exists());
        $this->assertFalse(Resource::whereKey($room->id)->availableBetween('2026-12-01', '2026-12-02')->exists());
    }

    public function test_reschedule_and_cancel_notify_customer_and_record_action(): void
    {
        Notification::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $customer = User::factory()->create(['role' => 'user']);
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['created_by' => $customer->id, 'status' => 'confirmed', 'check_in' => '2026-12-01', 'check_out' => '2026-12-03']);

        $this->actingAs($staff)->put(route('bookings.update', $booking), ['check_in' => '2026-12-10', 'check_out' => '2026-12-12'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('notification_deliveries', ['booking_id' => $booking->id, 'event' => 'rescheduled']);
        $this->assertSame('2026-12-10', $booking->fresh()->check_in->toDateString());
        $this->assertSame('2026-12-12', $booking->fresh()->check_out->toDateString());
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseHas('activities', ['subject_id' => $booking->id, 'type' => 'booking_rescheduled']);
        $this->put(route('bookings.update', $booking), ['status' => 'cancelled', 'cancellation_reason' => 'Guest request'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('notification_deliveries', ['booking_id' => $booking->id, 'event' => 'cancelled']);
        $this->assertDatabaseCount('notifications', 0);
        Notification::assertSentOnDemand(BookingStatusNotification::class, fn ($notice): bool => $notice->status === 'rescheduled');
        Notification::assertSentOnDemand(BookingStatusNotification::class, fn ($notice): bool => $notice->status === 'cancelled');
    }

    public function test_availability_report_uses_selected_dates_and_exports_that_report(): void
    {
        $this->travelTo('2026-11-10 10:00:00');
        $owner = User::factory()->create(['role' => 'owner']);
        $room = Resource::factory()->create(['name' => 'Reserved suite']);
        Resource::factory()->create(['name' => 'Open suite']);
        Booking::factory()->create(['resource_id' => $room->id, 'status' => 'confirmed', 'check_in' => '2026-12-01', 'check_out' => '2026-12-03']);
        $query = ['report_type' => 'availability', 'from' => '2026-12-01', 'to' => '2026-12-03'];

        $this->actingAs($owner)->get(route('reports.index', $query))->assertOk()->assertViewHas('availableRooms', 1)->assertViewHas('bookedRooms', 1)->assertSee('Availability for selected dates')->assertSee('Booked / reserved');
        $export = $this->get(route('reports.index', $query + ['format' => 'csv']))->assertOk()->assertDownload();

        $this->assertStringContainsString('Reserved suite', $export->streamedContent());
        $this->assertStringNotContainsString('Paid revenue', $export->streamedContent());
    }

    public function test_booking_report_is_available_to_manager_but_not_staff(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($manager)->get(route('reports.index', ['report_type' => 'bookings', 'period' => 'weekly']))->assertOk()->assertSee('Weekly booking report');
        $this->actingAs($staff)->get(route('reports.index'))->assertForbidden();
    }

    public function test_availability_report_accepts_empty_optional_date_fields(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);

        $this->actingAs($owner)->get(route('reports.index', ['report_type' => 'availability', 'from' => '', 'to' => '']))->assertOk()->assertSee('Availability for selected dates');
    }

    public function test_revenue_report_counts_only_verified_payments_and_exports_selected_type(): void
    {
        $this->travelTo('2026-11-10 10:00:00');
        $owner = User::factory()->create(['role' => 'owner']);
        $booking = Booking::factory()->create();
        Payment::create(['booking_id' => $booking->id, 'method' => 'cash', 'status' => 'paid', 'amount' => 100, 'paid_at' => today()]);
        Payment::create(['booking_id' => $booking->id, 'method' => 'gcash', 'status' => 'pending', 'amount' => 500, 'paid_at' => today()]);
        Payment::create(['booking_id' => $booking->id, 'method' => 'gcash', 'status' => 'refunded', 'amount' => 300, 'paid_at' => today()]);
        $query = ['report_type' => 'revenue', 'from' => '2026-11-10', 'to' => '2026-11-10', 'period' => 'daily'];

        $this->actingAs($owner)->get(route('reports.index', $query))->assertOk()->assertViewHas('totalRevenue', 100);
        $export = $this->get(route('reports.index', $query + ['format' => 'csv']))->assertOk()->assertDownload();

        $this->assertStringContainsString('2026-11-10,100', $export->streamedContent());
        $this->assertStringNotContainsString('Bookings', $export->streamedContent());
    }
}
