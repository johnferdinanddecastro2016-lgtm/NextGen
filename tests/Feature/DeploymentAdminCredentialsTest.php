<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeploymentAdminCredentialsTest extends TestCase
{
    use RefreshDatabase;

    public function test_environment_email_and_password_replace_existing_owner_credentials(): void
    {
        $owner = User::factory()->create(['username' => 'admin', 'email' => 'old@example.com', 'role' => 'owner']);
        config(['auth.admin.email' => 'admin@gmail.com', 'auth.admin.password' => 'updated-admin-password-123']);
        $migration = require database_path('migrations/2026_11_29_223106_sync_deployment_admin_credentials.php');
        $migration->up();

        $this->assertDatabaseHas('users', ['id' => $owner->id, 'email' => 'admin@gmail.com', 'role' => 'owner']);
        $this->post('/login', ['login' => 'admin@gmail.com', 'password' => 'updated-admin-password-123'])->assertRedirect('/owner-dashboard');
        $this->assertAuthenticatedAs($owner);
    }

    public function test_email_collision_preserves_both_accounts(): void
    {
        $owner = User::factory()->create(['username' => 'admin', 'email' => 'old@example.com', 'role' => 'owner']);
        $otherUser = User::factory()->create(['email' => 'admin@gmail.com', 'role' => 'user']);
        config(['auth.admin.email' => 'admin@gmail.com', 'auth.admin.password' => 'updated-admin-password-123']);
        $migration = require database_path('migrations/2026_11_29_223106_sync_deployment_admin_credentials.php');
        try {
            $migration->up();
            $this->fail('Expected duplicate email to be rejected.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('ADMIN_EMAIL already belongs to another account. No account was changed.', $exception->getMessage());
        }
        $this->assertSame('old@example.com', $owner->fresh()->email);
        $this->assertSame('admin@gmail.com', $otherUser->fresh()->email);
    }

    public function test_weak_environment_password_is_rejected(): void
    {
        User::factory()->create(['username' => 'admin', 'role' => 'owner']);
        config(['auth.admin.email' => 'admin@gmail.com', 'auth.admin.password' => 'short']);
        $migration = require database_path('migrations/2026_11_29_223106_sync_deployment_admin_credentials.php');
        $this->expectException(\RuntimeException::class);
        $migration->up();
    }
}
