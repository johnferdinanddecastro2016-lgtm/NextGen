<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ReportOccupancyTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_occupancy_counts_completed_room_nights_and_excludes_cancelled_stays(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $room = Resource::factory()->create(['type' => 'Room']);
        $other = Resource::factory()->create(['type' => 'Room']);
        Booking::factory()->create(['resource_id' => $room->id, 'status' => 'completed', 'check_in' => '2026-12-01', 'check_out' => '2026-12-03']);
        Booking::factory()->create(['resource_id' => $other->id, 'status' => 'cancelled', 'check_in' => '2026-12-01', 'check_out' => '2026-12-03']);

        $this->actingAs($owner)->getJson('/api/v1/reports?type=occupancy&from=2026-12-01&to=2026-12-03')->assertOk()->assertJsonPath('occupancy.room_nights', 4)->assertJsonPath('occupancy.occupied_nights', 2)->assertJsonPath('occupancy.percent', 50);
    }

    public function test_report_period_is_bounded_to_prevent_unlimited_query_work(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);

        $this->actingAs($owner)->getJson('/api/v1/reports?type=occupancy&from=2026-01-01&to=2028-01-01')->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    public function test_same_day_stay_counts_only_one_room_night_in_a_longer_report(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $room = Resource::factory()->create(['type' => 'Room']);
        Booking::factory()->create(['resource_id' => $room->id, 'status' => 'completed', 'check_in' => '2026-12-01', 'check_out' => '2026-12-01']);

        $this->actingAs($owner)->getJson('/api/v1/reports?type=occupancy&from=2026-12-01&to=2026-12-04')->assertOk()->assertJsonPath('occupancy.occupied_nights', 1);
    }
}
