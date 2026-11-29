<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ResortApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['Room'])]
    #[TestWith(['Cottage'])]
    #[TestWith(['Function Hall'])]
    #[TestWith(['Pool'])]
    public function test_manager_can_create_update_upload_and_remove_a_listing(string $type): void
    {
        Storage::fake('public');
        $manager = User::factory()->create(['role' => 'manager']);
        $data = ['name' => 'Test space', 'type' => $type, 'description' => 'A comfortable space.', 'capacity' => 4, 'rate' => 1200, 'amenities' => ['Wi-Fi'], 'status' => 'available'];

        $response = $this->actingAs($manager)->postJson('/api/v1/resources', $data)->assertOk();
        $id = $response->json('id');
        $this->post('/api/v1/resources/'.$id, array_replace($data, ['name' => 'Updated', 'image' => UploadedFile::fake()->image('room.jpg')]), ['Accept' => 'application/json'])->assertOk();
        $resource = Resource::findOrFail($id);
        Storage::disk('public')->assertExists($resource->image);
        $this->assertSame(['Wi-Fi'], $resource->amenities);
        $this->deleteJson('/api/v1/resources/'.$id)->assertOk();

        $this->assertDatabaseMissing('resources', ['id' => $id]);
        $this->assertDatabaseHas('activities', ['type' => 'resource_removed', 'subject_id' => $id]);
    }

    public function test_removing_a_listing_with_booking_history_is_rejected_without_archiving(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $booking = Booking::factory()->create(['status' => 'completed']);

        $this->actingAs($owner)->deleteJson('/api/v1/resources/'.$booking->resource_id)->assertUnprocessable()->assertJsonValidationErrors('resource');

        $this->assertTrue($booking->resource->fresh()->is_active);
        $this->assertDatabaseMissing('activities', ['type' => 'resource_removed', 'subject_id' => $booking->resource_id]);
        $this->assertModelExists($booking);
    }

    public function test_customer_creation_edit_search_and_history_are_connected(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $data = ['name' => 'Juan Dela Cruz', 'email' => 'juan@example.test', 'phone' => '09171234567', 'address' => 'Pangasinan'];

        $created = $this->actingAs($staff)->postJson('/api/v1/customers', $data)->assertOk();
        $id = $created->json('id');
        $this->putJson('/api/v1/customers/'.$id, array_replace($data, ['phone' => '09991234567']))->assertOk();
        Booking::factory()->create(['customer_id' => $id]);
        $this->getJson('/api/v1/customers?q=Juan')->assertOk()->assertJsonPath('data.0.bookings_count', 1)->assertJsonPath('data.0.phone', '09991234567');
        $this->getJson('/api/v1/bookings?customer_id='.$id)->assertOk()->assertJsonCount(1, 'data');

        $this->assertDatabaseHas('activities', ['subject_id' => $id, 'type' => 'customer_saved']);
    }

    public function test_staff_can_complete_arrival_and_departure_workflow(): void
    {
        Notification::fake();
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create();
        Payment::create(['booking_id' => $booking->id, 'amount' => $booking->total_amount, 'method' => 'cash', 'status' => 'paid']);
        $this->actingAs($staff);

        foreach (['confirmed', 'checked-in', 'checked-out', 'completed'] as $status) {
            $this->patchJson('/api/v1/bookings/'.$booking->id, ['status' => $status])->assertOk()->assertJsonPath('status', $status);
        }

        $this->assertSame('completed', $booking->fresh()->status);
        Notification::assertCount(4);
    }

    public function test_invalid_status_transition_does_not_modify_booking(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create();

        $this->actingAs($staff)->patchJson('/api/v1/bookings/'.$booking->id, ['status' => 'checked-out'])->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertSame('pending', $booking->fresh()->status);
    }

    public function test_staff_dashboard_excludes_revenue(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        Resource::factory()->create(['type' => 'Room']);

        $this->actingAs($staff)->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('metrics.Total Rooms', 1)->assertJsonMissingPath('metrics.Recorded Revenue')->assertJsonCount(0, 'revenue');
    }

    #[TestWith(['daily'])]
    #[TestWith(['weekly'])]
    #[TestWith(['monthly'])]
    #[TestWith(['available'])]
    #[TestWith(['booked'])]
    #[TestWith(['cancelled'])]
    #[TestWith(['payments'])]
    #[TestWith(['revenue'])]
    #[TestWith(['occupancy'])]
    public function test_reports_exclude_unverified_and_refunded_payments_and_export_csv(string $type): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $booking = Booking::factory()->create(['check_in' => '2026-12-01', 'check_out' => '2026-12-03']);
        foreach (['paid' => 1000, 'pending' => 2000, 'refunded' => 500] as $status => $amount) {
            Payment::create(['booking_id' => $booking->id, 'amount' => $amount, 'status' => $status, 'method' => 'cash', 'paid_at' => '2026-12-01']);
        }
        $url = '/api/v1/reports?'.http_build_query(['from' => '2026-12-01', 'to' => '2026-12-31', 'type' => $type]);

        $this->actingAs($manager)->getJson($url)->assertOk()->assertJsonPath('revenue', '1000.00');
        $this->get($url.'&format=csv')->assertOk()->assertDownload('resort-'.$type.'.csv');
    }

    public function test_invalid_image_is_rejected_without_creating_listing(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);

        $this->actingAs($manager)->post('/api/v1/resources', ['name' => 'Unsafe', 'type' => 'Room', 'description' => 'Room', 'capacity' => 2, 'rate' => 1000, 'status' => 'available', 'image' => UploadedFile::fake()->create('payload.php', 1, 'text/plain')], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->assertDatabaseCount('resources', 0);
    }

    public function test_booking_json_preserves_philippine_calendar_dates_without_utc_shift(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $booking = Booking::factory()->create(['check_in' => '2031-01-01', 'check_out' => '2031-01-03']);

        $this->actingAs($owner)->getJson('/api/v1/bookings/'.$booking->id)->assertOk()->assertJsonPath('check_in', '2031-01-01')->assertJsonPath('check_out', '2031-01-03');
    }

    #[TestWith(['paid'])]
    #[TestWith(['pending'])]
    public function test_rescheduling_cannot_reduce_price_below_recorded_or_reserved_payments(string $paymentStatus): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $room = Resource::factory()->create(['rate' => 1000]);
        $booking = Booking::factory()->create(['resource_id' => $room->id, 'check_in' => '2030-12-01', 'check_out' => '2030-12-03', 'total_amount' => 2000]);
        Payment::create(['booking_id' => $booking->id, 'amount' => 1500, 'method' => 'gcash', 'status' => $paymentStatus]);

        $this->actingAs($staff)->patchJson('/api/v1/bookings/'.$booking->id, ['check_in' => '2030-12-01', 'check_out' => '2030-12-02'])->assertUnprocessable()->assertJsonValidationErrors('check_out');

        $this->assertSame('2030-12-03', $booking->fresh()->check_out->toDateString());
        $this->assertSame('2000.00', $booking->fresh()->total_amount);
    }
}
