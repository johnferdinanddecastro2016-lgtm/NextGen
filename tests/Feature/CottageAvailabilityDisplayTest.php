<?php

namespace Tests\Feature;

use App\BookingWorkflow;
use App\Jobs\DeliverBookingNotification;
use App\Models\Booking;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CottageAvailabilityDisplayTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['pending'])]
    #[TestWith(['confirmed'])]
    #[TestWith(['checked-in'])]
    public function test_active_cottage_bookings_reduce_displayed_availability_without_changing_inventory(string $status): void
    {
        $this->freezeTime();
        $this->actingAs(User::factory()->create(['role' => 'user']));
        $cottage = Resource::factory()->create(['type' => 'Cottage', 'quantity' => 4]);
        Booking::factory()->create(['resource_id' => $cottage->id, 'units' => 1, 'status' => $status, 'check_in' => today(), 'check_out' => today()->addDay()]);

        $this->get(route('resources.index'))->assertOk()->assertSee('3 cottages available');
        $this->actingAs(User::factory()->create(['role' => 'staff']))->get(route('resources.index'))
            ->assertOk()->assertSee('3 cottages available');

        $this->assertSame(4, $cottage->fresh()->quantity);
    }

    public function test_booking_and_cancellation_update_the_available_cottage_count(): void
    {
        Queue::fake([DeliverBookingNotification::class]);
        $this->freezeTime();
        $this->actingAs(User::factory()->create(['role' => 'user']));
        $owner = User::factory()->create(['role' => 'owner']);
        $cottage = Resource::factory()->create(['type' => 'Cottage', 'quantity' => 4]);
        $workflow = app(BookingWorkflow::class);

        $booking = $workflow->create(['resource_id' => $cottage->id, 'guest_name' => 'Test Guest', 'guest_email' => 'guest@example.test', 'guest_phone' => '09171234567', 'guest_address' => 'Manila', 'check_in' => today()->addDays(5)->toDateString(), 'check_out' => today()->addDays(6)->toDateString(), 'units' => 2, 'guests' => 1, 'payment_method' => 'cash', 'privacy_consent' => true], $owner);

        $this->get(route('resources.index'))->assertOk()->assertSee('2 cottages available');
        $workflow->update($booking, ['status' => 'cancelled', 'cancellation_reason' => 'Guest requested cancellation'], $owner);
        $this->get(route('resources.index'))->assertOk()->assertSee('4 cottages available');
        $this->assertSame(4, $cottage->fresh()->quantity);
        Queue::assertPushed(DeliverBookingNotification::class);
    }

    public function test_date_filters_use_only_reservations_overlapping_the_selected_dates(): void
    {
        $this->freezeTime();
        $this->actingAs(User::factory()->create(['role' => 'user']));
        $cottage = Resource::factory()->create(['type' => 'Cottage', 'quantity' => 4]);
        Booking::factory()->create(['resource_id' => $cottage->id, 'units' => 2, 'status' => 'confirmed', 'check_in' => today()->addDays(5), 'check_out' => today()->addDays(6)]);

        $this->get(route('resources.index', ['check_in' => today()->addDays(5)->toDateString(), 'check_out' => today()->addDays(6)->toDateString()]))
            ->assertOk()->assertSee('2 cottages available');
        $this->get(route('resources.index', ['check_in' => today()->addDays(6)->toDateString(), 'check_out' => today()->addDays(7)->toDateString()]))
            ->assertOk()->assertSee('4 cottages available');
    }

    public function test_nonoverlapping_and_inactive_stays_do_not_double_count_inventory(): void
    {
        $this->freezeTime();
        $this->actingAs(User::factory()->create(['role' => 'user']));
        $cottage = Resource::factory()->create(['type' => 'Cottage', 'quantity' => 4]);
        foreach ([5, 7] as $day) {
            Booking::factory()->create(['resource_id' => $cottage->id, 'units' => 2, 'status' => 'confirmed', 'check_in' => today()->addDays($day), 'check_out' => today()->addDays($day + 1)]);
        }
        foreach (['cancelled', 'completed', 'checked-out'] as $status) {
            Booking::factory()->create(['resource_id' => $cottage->id, 'units' => 4, 'status' => $status, 'check_in' => today(), 'check_out' => today()->addDays(10)]);
        }

        $this->get(route('resources.index'))->assertOk()->assertSee('2 cottages available');
    }

    public function test_same_day_reservations_release_the_cottages_the_next_day(): void
    {
        $this->freezeTime();
        $this->actingAs(User::factory()->create(['role' => 'user']));
        $cottage = Resource::factory()->create(['type' => 'Cottage', 'quantity' => 4]);
        Booking::factory()->create(['resource_id' => $cottage->id, 'units' => 4, 'status' => 'pending', 'check_in' => today(), 'check_out' => today()]);

        $this->get(route('resources.index'))->assertOk()->assertSee('0 cottages available');

        $this->travel(1)->days();
        $this->get(route('resources.index'))->assertOk()->assertSee('4 cottages available');
    }

    public function test_detail_pages_show_remaining_cottages_and_total_stock(): void
    {
        $cottage = Resource::factory()->create(['type' => 'Cottage', 'quantity' => 4]);
        Booking::factory()->create(['resource_id' => $cottage->id, 'units' => 1, 'status' => 'pending', 'check_in' => today(), 'check_out' => today()->addDay()]);

        $this->get(route('customer.resource', $cottage))->assertOk()->assertSee('3 of 4');
        $this->actingAs(User::factory()->create(['role' => 'staff']))->get(route('resources.show', $cottage))
            ->assertOk()->assertSee('Cottages available');
    }
}
