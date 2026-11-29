<?php

namespace Tests\Feature;

use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InitializeDeploymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_initializes_owner_and_spaces_and_preserves_changes_on_restart(): void
    {
        config(['auth.admin.email' => 'owner@example.com', 'auth.admin.password' => 'initial-secure-password-123']);
        $this->artisan('resort:initialize-deployment')->assertSuccessful();
        $owner = User::sole();
        $this->assertTrue($owner->isOwner());
        $this->assertTrue(Hash::check('initial-secure-password-123', $owner->password));
        $this->assertDatabaseCount('resources', 11);
        $this->assertDatabaseHas('resources', ['type' => 'Cottage', 'image' => 'facilities/cottage.jpg']);
        Resource::where('type', 'Room')->update(['rate' => 1234]);
        $owner->update(['password' => 'changed-secure-password-123']);

        $this->artisan('resort:initialize-deployment')->assertSuccessful();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('resources', 11);
        $this->assertTrue(Hash::check('changed-secure-password-123', $owner->fresh()->password));
        $this->assertDatabaseHas('resources', ['type' => 'Room', 'rate' => 1234]);
    }

    public function test_refuses_missing_credentials_without_creating_data(): void
    {
        config(['auth.admin.email' => null, 'auth.admin.password' => null]);
        $this->artisan('resort:initialize-deployment')->assertFailed();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('resources', 0);
    }

    public function test_existing_spaces_are_preserved_on_initialization(): void
    {
        config(['auth.admin.email' => 'owner@example.com', 'auth.admin.password' => 'initial-secure-password-123']);
        $resource = Resource::factory()->create();
        $this->artisan('resort:initialize-deployment')->assertSuccessful();
        $this->assertDatabaseCount('resources', 1);
        $this->assertModelExists($resource);
    }
}
