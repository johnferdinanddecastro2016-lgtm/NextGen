<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CottagePeakAvailabilityTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['pending'])]
    #[TestWith(['confirmed'])]
    #[TestWith(['checked-in'])]
    public function test_a_spanning_request_can_use_the_unit_free_during_adjacent_stays(string $status): void
    {
        Queue::fake();
        $staff = User::factory()->create(['role' => 'staff']);
        $cottage = Resource::factory()->create(['type' => 'Cottage', 'quantity' => 2]);
        foreach ([['2031-04-01', '2031-04-02'], ['2031-04-02', '2031-04-03']] as [$arrival, $departure]) {
            Booking::factory()->create(['resource_id' => $cottage->id, 'units' => 1, 'status' => $status, 'check_in' => $arrival, 'check_out' => $departure]);
        }

        $this->assertSame(1, $cottage->availableUnits('2031-04-01', '2031-04-03'));
        $this->getJson('/api/v1/resources?check_in=2031-04-01&check_out=2031-04-03&units=1')
            ->assertOk()->assertJsonPath('data.0.id', $cottage->id);
        $payload = ['resource_id' => $cottage->id, 'guest_name' => 'Peak capacity guest', 'guest_email' => 'peak@example.test', 'guest_phone' => '09171234567', 'guest_address' => 'Manila', 'check_in' => '2031-04-01', 'check_out' => '2031-04-03', 'guests' => 1, 'units' => 1, 'payment_method' => 'cash', 'privacy_consent' => true];

        $this->actingAs($staff)->postJson('/api/v1/bookings', $payload)->assertCreated()->assertJsonPath('total_amount', '5000.00');
        $this->postJson('/api/v1/bookings', $payload)->assertUnprocessable()->assertJsonValidationErrors('units');
        $this->assertDatabaseCount('bookings', 3);
    }

    public function test_an_interior_peak_blocks_a_request_even_when_arrival_has_free_capacity(): void
    {
        $cottage = Resource::factory()->create(['type' => 'Cottage', 'quantity' => 3]);
        Booking::factory()->create(['resource_id' => $cottage->id, 'units' => 1, 'status' => 'pending', 'check_in' => '2031-04-01', 'check_out' => '2031-04-04']);
        Booking::factory()->create(['resource_id' => $cottage->id, 'units' => 2, 'status' => 'confirmed', 'check_in' => '2031-04-02', 'check_out' => '2031-04-03']);

        $this->getJson('/api/v1/resources?check_in=2031-04-01&check_out=2031-04-04&units=1')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(0, $cottage->availableUnits('2031-04-01', '2031-04-04'));
    }

    public function test_same_day_units_count_at_an_interior_boundary(): void
    {
        $cottage = Resource::factory()->create(['type' => 'Cottage', 'quantity' => 2]);
        Booking::factory()->create(['resource_id' => $cottage->id, 'units' => 2, 'status' => 'pending', 'check_in' => '2031-04-02', 'check_out' => '2031-04-02']);

        $this->getJson('/api/v1/resources?check_in=2031-04-01&check_out=2031-04-03&units=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/resources?check_in=2031-04-03&check_out=2031-04-04&units=2')->assertOk()->assertJsonPath('data.0.id', $cottage->id);
    }

    public function test_rescheduling_excludes_the_current_booking_at_every_boundary(): void
    {
        Queue::fake();
        $staff = User::factory()->create(['role' => 'staff']);
        $cottage = Resource::factory()->create(['type' => 'Cottage', 'quantity' => 2]);
        $own = Booking::factory()->create(['resource_id' => $cottage->id, 'units' => 1, 'status' => 'confirmed', 'check_in' => '2031-04-02', 'check_out' => '2031-04-04']);
        Booking::factory()->create(['resource_id' => $cottage->id, 'units' => 1, 'status' => 'pending', 'check_in' => '2031-04-01', 'check_out' => '2031-04-02']);
        Booking::factory()->create(['resource_id' => $cottage->id, 'units' => 1, 'status' => 'confirmed', 'check_in' => '2031-04-02', 'check_out' => '2031-04-03']);

        $this->actingAs($staff)->post(route('bookings.reschedule', $own), ['check_in' => '2031-04-01', 'check_out' => '2031-04-04'])->assertSessionHasNoErrors();
        $this->assertSame('2031-04-01', $own->fresh()->check_in->toDateString());
    }

    public function test_inactive_reservations_do_not_reduce_capacity(): void
    {
        $cottage = Resource::factory()->create(['type' => 'Cottage', 'quantity' => 2]);
        foreach (['cancelled', 'completed', 'checked-out'] as $status) {
            Booking::factory()->create(['resource_id' => $cottage->id, 'units' => 2, 'status' => $status, 'check_in' => '2031-04-02', 'check_out' => '2031-04-03']);
        }

        $this->getJson('/api/v1/resources?check_in=2031-04-01&check_out=2031-04-04&units=2')->assertOk()->assertJsonPath('data.0.id', $cottage->id);
    }
}
