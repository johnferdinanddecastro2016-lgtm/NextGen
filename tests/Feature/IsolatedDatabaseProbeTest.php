<?php

namespace Tests\Feature;

use App\Models\Resource;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IsolatedDatabaseProbeTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_fixture_write_is_confined_to_the_in_memory_database(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $resource = Resource::factory()->create(['name' => 'Isolated database sentinel']);

        $this->assertDatabaseHas('resources', ['id' => $resource->id, 'name' => 'Isolated database sentinel']);
    }
}
