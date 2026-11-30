<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BrevoOtpTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function configureBrevo(): void
    {
        config([
            'mail.default' => 'brevo',
            'mail.from.address' => 'sender@example.test',
            'mail.from.name' => 'Pascual Resort',
            'services.brevo.key' => 'test-brevo-key',
        ]);
        Http::preventStrayRequests();
    }

    public function test_login_sends_otp_to_the_customer_and_requires_the_delivered_code(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<accepted@brevo.test>'], 201)]);
        $user = User::factory()->unverified()->create(['role' => 'user', 'email' => 'customer@example.test']);

        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password'])
            ->assertRedirectToRoute('login.otp');
        $this->assertGuest();
        $code = '';
        Http::assertSent(function (Request $request) use (&$code): bool {
            preg_match('/one-time sign-in code is: (\d{6})/', $request['htmlContent'], $matches);
            $code = $matches[1] ?? '';

            return $request->method() === 'POST'
                && $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && $request->hasHeader('api-key', 'test-brevo-key')
                && $request['sender'] === ['email' => 'sender@example.test', 'name' => 'Pascual Resort']
                && $request['to'] === [['email' => 'customer@example.test']]
                && $request['subject'] === 'Your sign-in verification code'
                && strlen($code) === 6;
        });
        Http::assertSentCount(1);

        $this->post(route('login.otp.verify'), ['code' => $code])->assertRedirectToRoute('resources.index');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    #[TestWith([401, ['message' => 'invalid API key']])]
    #[TestWith([403, ['message' => 'sender not verified']])]
    #[TestWith([429, ['message' => 'quota exceeded']])]
    #[TestWith([500, ['message' => 'provider unavailable']])]
    #[TestWith([201, []])]
    public function test_provider_failure_does_not_leave_a_usable_otp_challenge(int $status, array $body): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/v3/smtp/email' => Http::response($body, $status)]);
        $user = User::factory()->unverified()->create(['role' => 'user']);

        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('login', 'The sign-in code could not be sent. Please sign in again or contact the resort.')
            ->assertSessionMissing('login_otp_challenge');

        $this->assertGuest();
        $this->assertNull($user->fresh()->email_verified_at);
        Http::assertSentCount(1);
    }

    public function test_connection_failure_keeps_the_customer_logged_out(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/v3/smtp/email' => Http::failedConnection()]);
        $user = User::factory()->unverified()->create(['role' => 'user']);

        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('login')
            ->assertSessionMissing('login_otp_challenge');

        $this->assertGuest();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_missing_api_key_blocks_login_before_attempting_delivery(): void
    {
        $this->configureBrevo();
        config(['services.brevo.key' => null]);
        Http::fake();
        $user = User::factory()->unverified()->create(['role' => 'user']);

        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('login', 'Email sign-in is unavailable. The resort owner must complete the sender email configuration.')
            ->assertSessionMissing('login_otp_challenge');

        $this->assertGuest();
        Http::assertNothingSent();
    }
}
