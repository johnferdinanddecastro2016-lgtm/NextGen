<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_reset_request_has_generic_response_and_sends_real_broker_notification(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])->assertRedirect()->assertSessionHas('status', 'If an account exists, a password reset link has been requested.');
        $this->post('/forgot-password', ['email' => 'missing@example.test'])->assertRedirect()->assertSessionHas('status', 'If an account exists, a password reset link has been requested.');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_valid_token_changes_password_and_revokes_sessions(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        DB::table('sessions')->insert(['id' => 'recovery-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->post('/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'new-secure-password', 'password_confirmation' => 'new-secure-password'])->assertRedirectToRoute('login');

        $this->assertTrue(Hash::check('new-secure-password', $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
    }

    public function test_wrong_token_does_not_change_password(): void
    {
        $user = User::factory()->create();
        $passwordHash = $user->password;

        $this->post('/reset-password', ['email' => $user->email, 'token' => 'invalid', 'password' => 'new-secure-password', 'password_confirmation' => 'new-secure-password'])->assertSessionHasErrors('email');

        $this->assertSame($passwordHash, $user->fresh()->password);
    }
}
