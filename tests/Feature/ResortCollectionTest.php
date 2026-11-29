<?php

namespace Tests\Feature;

use App\Models\Resource;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ResortCollectionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_collection_adds_rooms_halls_and_resort_cottages_without_changing_existing_spaces(): void
    {
        $existing = Resource::factory()->create(['type' => 'Room', 'rate' => 4250, 'status' => 'maintenance', 'image' => 'uploads/custom-room.jpg']);
        $migration = require database_path('migrations/2026_11_29_224040_add_resort_rooms_halls_and_cottages.php');
        $migration->up();

        $this->assertDatabaseCount('resources', 8);
        $this->assertSame(4, Resource::where('type', 'Room')->count());
        $this->assertSame(2, Resource::where('type', 'Function Hall')->count());
        $this->assertSame(2, Resource::where('type', 'Cottage')->count());
        $this->assertDatabaseHas('resources', ['name' => 'Deluxe Room', 'rate' => 4250, 'status' => 'available', 'is_active' => true]);
        $this->assertDatabaseHas('resources', ['name' => 'Poolside Nipa Cottage', 'image' => 'facilities/cottage.jpg', 'quantity' => 3]);
        $this->assertDatabaseHas('resources', ['id' => $existing->id, 'image' => 'uploads/custom-room.jpg', 'status' => 'maintenance', 'rate' => 4250]);

        foreach (Resource::where('id', '!=', $existing->id)->get() as $resource) {
            $this->assertNotFalse(getimagesize(public_path('images/'.$resource->image)));
        }
    }

    public function test_collection_preserves_customized_matching_entries_and_does_not_duplicate_on_retry(): void
    {
        $custom = Resource::factory()->create(['name' => 'Family Room', 'type' => 'Room', 'rate' => 5300, 'capacity' => 10, 'status' => 'maintenance']);
        $migration = require database_path('migrations/2026_11_29_224040_add_resort_rooms_halls_and_cottages.php');
        $migration->up();
        $migration->up();
        $this->assertDatabaseCount('resources', 7);
        $this->assertDatabaseHas('resources', ['id' => $custom->id, 'name' => 'Family Room', 'rate' => 5300, 'capacity' => 10, 'status' => 'maintenance']);
    }

    public function test_empty_database_is_left_for_deployment_initialization(): void
    {
        $migration = require database_path('migrations/2026_11_29_224040_add_resort_rooms_halls_and_cottages.php');
        $migration->up();
        $this->assertDatabaseCount('resources', 0);
    }
}
