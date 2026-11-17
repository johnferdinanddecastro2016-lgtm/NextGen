<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\LoginOtpNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class LoginOtp
{
    public function send(Request $request, User $user): void
    {
        if (! app(IntegrationReadiness::class)->emailConfigured()) {
            throw ValidationException::withMessages(['login' => 'Email sign-in is unavailable. The resort owner must complete the sender email configuration.']);
        }
        $limitKey = 'login-otp-send:'.$user->id;
        if (RateLimiter::tooManyAttempts($limitKey, 1)) {
            throw ValidationException::withMessages(['code' => 'Please wait one minute before requesting another code.']);
        }
        RateLimiter::hit($limitKey, 60);
        $this->forget($request);
        $request->session()->regenerate();
        $challenge = Str::random(64);
        $code = (string) random_int(100000, 999999);
        Cache::put('login-otp:'.$challenge, [
            'user_id' => $user->id,
            'email' => $user->email,
            'password_fingerprint' => hash('sha256', $user->getAuthPassword()),
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(5)->timestamp,
        ], 300);
        $request->session()->put('login_otp_challenge', $challenge);
        try {
            Notification::route('mail', $user->email)->notifyNow(new LoginOtpNotification($code));
        } catch (Throwable $exception) {
            $this->forget($request);
            report($exception);
            throw ValidationException::withMessages(['login' => 'The sign-in code could not be sent. Please sign in again or contact the resort.']);
        }
    }

    public function pendingUser(Request $request): ?User
    {
        $challenge = $request->session()->get('login_otp_challenge');
        $data = is_string($challenge) ? Cache::get('login-otp:'.$challenge) : null;
        if (! is_array($data) || $data['expires_at'] <= now()->timestamp || $data['attempts'] >= 5) {
            return null;
        }
        $user = User::where('is_active', true)->find($data['user_id']);

        return $user && $user->email === $data['email'] && hash_equals($data['password_fingerprint'], hash('sha256', $user->getAuthPassword())) ? $user : null;
    }

    public function verify(Request $request, string $code): User
    {
        $challenge = $request->session()->get('login_otp_challenge');
        if (! is_string($challenge)) {
            throw ValidationException::withMessages(['code' => 'Your code has expired. Please sign in again.']);
        }
        $user = Cache::lock('login-otp-lock:'.$challenge, 10)->get(function () use ($request, $code, $challenge): User {
            $user = $this->pendingUser($request);
            if (! $user) {
                $this->forget($request);
                throw ValidationException::withMessages(['code' => 'Your code expired or too many attempts were made. Please sign in again.']);
            }
            $data = Cache::get('login-otp:'.$challenge);
            if (! is_array($data)) {
                throw ValidationException::withMessages(['code' => 'Your code expired. Please sign in again.']);
            }
            if (! Hash::check($code, $data['code_hash'])) {
                $data['attempts']++;
                Cache::put('login-otp:'.$challenge, $data, max(1, $data['expires_at'] - now()->timestamp));
                throw ValidationException::withMessages(['code' => 'Incorrect code. Please check your email and try again.']);
            }
            $this->forget($request);
            if (! $user->email_verified_at) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            return $user;
        });
        if (! $user instanceof User) {
            throw ValidationException::withMessages(['code' => 'Verification is already in progress. Please try again.']);
        }

        return $user;
    }

    private function forget(Request $request): void
    {
        $challenge = $request->session()->pull('login_otp_challenge');
        if (is_string($challenge)) {
            Cache::forget('login-otp:'.$challenge);
        }
    }
}
