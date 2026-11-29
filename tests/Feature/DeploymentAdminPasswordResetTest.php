<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DeploymentAdminPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_allows_admin_login_and_revokes_existing_sessions(): void
    {
        config(['auth.admin.email' => 'owner@example.com', 'auth.admin.password' => 'new-deployment-password-123']);
        $owner = User::factory()->create(['username' => 'admin', 'email' => 'owner@example.com', 'role' => 'owner']);
        $otherUser = User::factory()->create(['role' => 'staff']);
        $originalOtherPassword = $otherUser->password;
        DB::table('sessions')->insert(['id' => 'old-admin-session', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        $migration = require database_path('migrations/2026_11_29_221404_reset_deployment_admin_password.php');
        $migration->up();

        $this->assertTrue(Hash::check('new-deployment-password-123', $owner->fresh()->password));
        $this->assertNull($owner->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'old-admin-session']);
        $this->assertSame($originalOtherPassword, $otherUser->fresh()->password);
        $this->post('/login', ['login' => 'admin', 'password' => 'new-deployment-password-123'])->assertRedirect('/owner-dashboard');
        $this->assertAuthenticatedAs($owner);
    }

    public function test_reset_does_not_change_a_non_owner_account_named_admin(): void
    {
        config(['auth.admin.email' => 'staff@example.com', 'auth.admin.password' => 'new-deployment-password-123']);
        $staff = User::factory()->create(['username' => 'admin', 'email' => 'staff@example.com', 'role' => 'staff']);
        $originalPassword = $staff->password;
        $migration = require database_path('migrations/2026_11_29_221404_reset_deployment_admin_password.php');
        $migration->up();
        $this->assertSame($originalPassword, $staff->fresh()->password);
    }

    public function test_reset_refuses_a_weak_password(): void
    {
        config(['auth.admin.email' => 'owner@example.com', 'auth.admin.password' => 'short']);
        User::factory()->create(['username' => 'admin', 'email' => 'owner@example.com', 'role' => 'owner']);
        $migration = require database_path('migrations/2026_11_29_221404_reset_deployment_admin_password.php');
        $this->expectException(\RuntimeException::class);
        $migration->up();
    }
}
