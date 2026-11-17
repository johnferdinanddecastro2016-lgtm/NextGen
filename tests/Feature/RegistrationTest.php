<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\LoginOtpNotification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guests_can_open_the_registration_form(): void
    {
        $this->get(route('register'))->assertOk()
            ->assertSee('Create account')
            ->assertDontSee('Account registration is not available yet');
    }

    public function test_registration_creates_a_user_account_and_requires_login_before_access(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'sender@example.test', 'mail.mailers.smtp.username' => 'sender@example.test', 'mail.mailers.smtp.password' => 'test-only']);
        $payload = $this->registrationData();

        $response = $this->post(route('register.submit'), $payload + ['role' => 'owner']);

        $response->assertRedirectToRoute('login')->assertSessionHas('status', 'Account created successfully. Please log in to continue.');
        $user = User::where('email', $payload['email'])->sole();
        $this->assertSame('user', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertSame($payload['name'], $user->name);
        $this->assertSame($payload['username'], $user->username);
        $this->assertTrue(Hash::check($payload['password'], $user->password));
        $this->assertGuest();
        $this->get(route('login'))->assertOk()->assertSee('Account created successfully. Please log in to continue.');
        $this->get(route('resources.index'))->assertRedirectToRoute('login');

        $this->assertNull($user->email_verified_at);
        $this->post(route('login.submit'), ['login' => $payload['username'], 'password' => $payload['password']])->assertRedirectToRoute('login.otp');
        $this->assertGuest();
        $code = '';
        Notification::assertSentOnDemand(LoginOtpNotification::class, function ($notification, $channels, $notifiable) use (&$code, $user): bool {
            preg_match('/\b[0-9]{6}\b/', implode(' ', $notification->toMail($notifiable)->introLines), $matches);
            $code = $matches[0] ?? '';

            return $notifiable->routes['mail'] === $user->email && $channels === ['mail'] && $code !== '';
        });
        $this->post(route('login.otp.verify'), ['code' => $code])->assertRedirectToRoute('resources.index');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_duplicate_email_and_username_are_rejected(): void
    {
        $payload = $this->registrationData();
        User::factory()->create(['email' => $payload['email'], 'username' => $payload['username']]);

        $response = $this->from(route('register'))->post(route('register.submit'), $payload);

        $response->assertRedirectToRoute('register')->assertSessionHasErrors(['email', 'username']);
        $this->assertDatabaseCount('users', 1);
        $this->assertGuest();
    }

    #[DataProvider('invalidRegistrationData')]
    public function test_invalid_registration_is_rejected(array $overrides, array $fields): void
    {
        $payload = array_replace($this->registrationData(), $overrides);

        $response = $this->from(route('register'))->post(route('register.submit'), $payload);

        $response->assertRedirectToRoute('register')->assertSessionHasErrors($fields);
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_authenticated_users_cannot_create_another_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('register.submit'), $this->registrationData())->assertRedirect();

        $this->assertDatabaseCount('users', 1);
        $this->assertAuthenticatedAs($user);
    }

    /** @return array<string, array{array<string, mixed>, list<string>}> */
    public static function invalidRegistrationData(): array
    {
        return [
            'required fields' => [['name' => '', 'username' => '', 'email' => '', 'password' => ''], ['name', 'username', 'email', 'password']],
            'invalid email' => [['email' => 'invalid'], ['email']],
            'invalid username' => [['username' => 'name@example.com'], ['username']],
            'short password' => [['password' => 'short', 'password_confirmation' => 'short'], ['password']],
            'password mismatch' => [['password_confirmation' => 'different-password'], ['password']],
            'long fields' => [['name' => str_repeat('a', 256), 'username' => str_repeat('b', 256), 'email' => str_repeat('c', 250).'@example.com'], ['name', 'username', 'email']],
            'non-string fields' => [['name' => [], 'username' => [], 'email' => [], 'password' => []], ['name', 'username', 'email', 'password']],
        ];
    }

    /** @return array{name: string, username: string, email: string, password: string, password_confirmation: string} */
    private function registrationData(): array
    {
        return [
            'name' => 'New User',
            'username' => 'new_staff',
            'email' => 'new.staff@example.com',
            'password' => 'secure-password123',
            'password_confirmation' => 'secure-password123',
        ];
    }
}
