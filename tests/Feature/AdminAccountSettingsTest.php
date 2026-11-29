<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AdminAccountSettingsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_owner_sees_account_settings_navigation_and_both_forms(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($owner)->get(route('account.edit'))->assertOk()
            ->assertSee('Account settings')->assertSee('Change email')->assertSee('Change password')
            ->assertSee($owner->email)->assertDontSee($owner->password);
        $this->get(route('owner.dashboard'))->assertOk()->assertSee(route('account.edit'));
    }

    public function test_guests_cannot_access_account_settings(): void
    {
        $this->get(route('account.edit'))->assertRedirectToRoute('login');
        $this->put(route('account.email'), [])->assertRedirectToRoute('login');
        $this->put(route('account.password'), [])->assertRedirectToRoute('login');
    }

    #[TestWith(['user'])]
    #[TestWith(['manager'])]
    #[TestWith(['staff'])]
    public function test_non_owners_cannot_use_admin_account_settings(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user)->get(route('account.edit'))->assertForbidden();
        $this->put(route('account.email'), [])->assertForbidden();
        $this->put(route('account.password'), [])->assertForbidden();
    }

    public function test_email_change_updates_only_the_owner_and_allows_login_with_new_email(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'password' => 'original-admin-password']);
        $other = User::factory()->create(['role' => 'staff']);
        $otherEmail = $other->email;
        $oldToken = $owner->remember_token;
        DB::table('sessions')->insert(['id' => 'old-email-session', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->actingAs($owner)->put(route('account.email'), ['email' => 'changed@example.test', 'current_password' => 'original-admin-password', 'user_id' => $other->id, 'role' => 'user'])
            ->assertRedirectToRoute('account.edit')->assertSessionHasNoErrors();

        $this->assertSame('changed@example.test', $owner->fresh()->email);
        $this->assertSame('owner', $owner->fresh()->role);
        $this->assertSame($otherEmail, $other->fresh()->email);
        $this->assertNull($owner->fresh()->email_verified_at);
        $this->assertNotSame($oldToken, $owner->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'old-email-session']);
        $this->assertAuthenticatedAs($owner);
        $this->post(route('logout'));
        $this->post(route('login.submit'), ['login' => 'changed@example.test', 'password' => 'original-admin-password'])->assertRedirectToRoute('owner.dashboard');
        $this->assertAuthenticatedAs($owner);
    }

    #[TestWith(['new@example.test', 'wrong-password', 'current_password'])]
    #[TestWith(['invalid-email', 'password', 'email'])]
    public function test_invalid_email_changes_preserve_credentials(string $email, string $password, string $error): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $originalEmail = $owner->email;
        $this->actingAs($owner)->put(route('account.email'), ['email' => $email, 'current_password' => $password])
            ->assertSessionHasErrorsIn('emailUpdate', $error);
        $this->assertSame($originalEmail, $owner->fresh()->email);
    }

    public function test_email_change_rejects_missing_fields_and_another_accounts_email(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $other = User::factory()->create(['role' => 'user']);
        $this->actingAs($owner)->put(route('account.email'), [])->assertSessionHasErrorsIn('emailUpdate', ['email', 'current_password']);
        $this->put(route('account.email'), ['email' => $other->email, 'current_password' => 'password'])->assertSessionHasErrorsIn('emailUpdate', 'email');
        $this->assertSame($owner->email, $owner->fresh()->email);
    }

    public function test_owner_can_change_password_and_changes_survive_deployment_initialization(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'password' => 'original-admin-password']);
        DB::table('sessions')->insert(['id' => 'old-password-session', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $this->actingAs($owner)->put(route('account.password'), ['current_password' => 'original-admin-password', 'password' => 'new-admin-password-123', 'password_confirmation' => 'new-admin-password-123'])
            ->assertRedirectToRoute('account.edit')->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'old-password-session']);
        $this->assertTrue(Hash::check('new-admin-password-123', $owner->fresh()->password));
        $this->artisan('resort:initialize-deployment')->assertSuccessful();
        $this->post(route('logout'));
        $this->post(route('login.submit'), ['login' => $owner->email, 'password' => 'original-admin-password'])->assertSessionHasErrors('login');
        $this->assertGuest();
        $this->post(route('login.submit'), ['login' => $owner->email, 'password' => 'new-admin-password-123'])->assertRedirectToRoute('owner.dashboard');
        $this->assertAuthenticatedAs($owner);
    }

    #[TestWith(['wrong', 'new-admin-password-123', 'new-admin-password-123', 'current_password'])]
    #[TestWith(['password', 'short', 'short', 'password'])]
    #[TestWith(['password', 'new-admin-password-123', 'mismatch-password-123', 'password'])]
    public function test_invalid_password_changes_preserve_credentials(string $current, string $password, string $confirmation, string $error): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $originalPassword = $owner->password;
        $this->actingAs($owner)->put(route('account.password'), ['current_password' => $current, 'password' => $password, 'password_confirmation' => $confirmation])
            ->assertSessionHasErrorsIn('passwordUpdate', $error);
        $this->assertSame($originalPassword, $owner->fresh()->password);
    }
}
