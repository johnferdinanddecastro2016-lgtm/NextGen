<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class EmailJsOtpTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['API access in strict mode, but no Private Key was provided', 'private_key_missing'])]
    #[TestWith(['Private Key is invalid: secret-value-must-not-be-logged', 'private_key_rejected'])]
    #[TestWith(['API requests are disabled for non-browser applications', 'non_browser_api_disabled'])]
    public function test_provider_diagnostics_identify_configuration_errors_without_exposing_response_secrets(string $body, string $reason): void
    {
        $this->configureEmailJs();
        Http::fake(['api.emailjs.com/api/v1.0/email/send' => Http::response($body, 403)]);

        try {
            Mail::raw('Diagnostic test', fn ($message) => $message->to('customer@example.test')->subject('Test'));
            $this->fail('The rejected email must throw a transport exception.');
        } catch (TransportException $exception) {
            $this->assertStringContainsString('reason='.$reason, $exception->getMessage());
            $this->assertStringContainsString('private_key_configured=yes', $exception->getMessage());
            $this->assertStringNotContainsString('secret-value-must-not-be-logged', $exception->getMessage());
            $this->assertStringNotContainsString('test-private-key', $exception->getMessage());
        }
        Http::assertSentCount(1);
    }

    private function configureEmailJs(): void
    {
        config([
            'mail.default' => 'emailjs',
            'mail.from.address' => 'sender@example.test',
            'mail.from.name' => 'Pascual Resort',
            'services.emailjs.service_id' => 'service_test', 'services.emailjs.template_id' => 'template_test', 'services.emailjs.public_key' => 'test-public-key', 'services.emailjs.private_key' => 'test-private-key',
        ]);
        Http::preventStrayRequests();
    }

    public function test_login_sends_otp_to_the_customer_and_requires_the_delivered_code(): void
    {
        $this->configureEmailJs();
        Http::fake(['api.emailjs.com/api/v1.0/email/send' => Http::response('OK', 200)]);
        $user = User::factory()->unverified()->create(['role' => 'user', 'email' => 'customer@example.test']);

        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password'])
            ->assertRedirectToRoute('login.otp');
        $this->assertGuest();
        $code = '';
        Http::assertSent(function (Request $request) use (&$code): bool {
            preg_match('/one-time sign-in code is: (\d{6})/', $request['template_params']['message'], $matches);
            $code = $matches[1] ?? '';

            return $request->method() === 'POST'
                && $request->url() === 'https://api.emailjs.com/api/v1.0/email/send'
                && $request['service_id'] === 'service_test'
                && $request['template_id'] === 'template_test'
                && $request['user_id'] === 'test-public-key'
                && $request['accessToken'] === 'test-private-key'
                && $request['template_params']['from_name'] === 'Pascual Resort'
                && $request['template_params']['to_email'] === 'customer@example.test'
                && $request['template_params']['subject'] === 'Your sign-in verification code'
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
    #[TestWith([200, []])]
    public function test_provider_failure_does_not_leave_a_usable_otp_challenge(int $status, array $body): void
    {
        $this->configureEmailJs();
        Http::fake(['api.emailjs.com/api/v1.0/email/send' => Http::response($body, $status)]);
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
        $this->configureEmailJs();
        Http::fake(['api.emailjs.com/api/v1.0/email/send' => Http::failedConnection()]);
        $user = User::factory()->unverified()->create(['role' => 'user']);

        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('login')
            ->assertSessionMissing('login_otp_challenge');

        $this->assertGuest();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    #[TestWith(['service_id'])]
    #[TestWith(['template_id'])]
    #[TestWith(['public_key'])]
    public function test_missing_configuration_blocks_login_before_attempting_delivery(string $key): void
    {
        $this->configureEmailJs();
        config(['services.emailjs.'.$key => null]);
        Http::fake();
        $user = User::factory()->unverified()->create(['role' => 'user']);

        $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('login', 'Email sign-in is unavailable. The resort owner must complete the sender email configuration.')
            ->assertSessionMissing('login_otp_challenge');

        $this->assertGuest();
        Http::assertNothingSent();
    }
}
