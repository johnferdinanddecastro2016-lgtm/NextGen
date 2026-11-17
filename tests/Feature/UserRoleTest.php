<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class UserRoleTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_can_assign_the_srs_manager_role(): void
    {
        $admin = User::factory()->create(['role' => 'owner']);
        $staff = User::factory()->create(['role' => 'staff']);

        $response = $this->actingAs($admin)->put(route('users.update-role', $staff), [
            'role' => 'manager',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame('manager', $staff->fresh()->role);
    }
}
