<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Booking;
use App\Models\ResortSetting;
use App\Models\User;
use App\Services\LoginOtp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'alpha_dash:ascii', 'unique:users,username'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        User::create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => 'user',
            'is_active' => true,
        ]);

        return redirect()->route('login')->with('status', 'Account created successfully. Please log in to continue.');
    }

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect($this->dashboardRouteFor(Auth::user()->role));
        }

        return view('auth.login');
    }

    public function login(Request $request, LoginOtp $otp): RedirectResponse|JsonResponse
    {
        $credentials = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        if (app()->isProduction() && in_array($credentials['password'], ['password', 'password123'], true)) {
            return back()->withErrors(['login' => 'Default passwords are disabled on the business server. Ask the owner to change your password before signing in.'])->onlyInput('login');
        }

        $field = filter_var($credentials['login'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $user = User::where($field, $credentials['login'])->where('is_active', true)->first();
        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages(['login' => 'Invalid username/email or password.']);
        }
        if ($user->isUser()) {
            $otp->send($request, $user);

            return $request->expectsJson()
                ? response()->json(['otp_required' => true, 'redirect' => route('login.otp')])
                : redirect()->route('login.otp')->with('status', 'A sign-in code has been sent to your email.');
        }

        return $this->completeLogin($request, $user);
    }

    public function showOtp(Request $request, LoginOtp $otp): View|RedirectResponse
    {
        $user = $otp->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['login' => 'Please sign in again to request a new code.']);
        }
        [$local, $domain] = explode('@', $user->email, 2);

        return view('auth.otp', ['maskedEmail' => substr($local, 0, 1).'***@'.$domain]);
    }

    public function verifyOtp(Request $request, LoginOtp $otp): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{6}$/']]);

        return $this->completeLogin($request, $otp->verify($request, $data['code']));
    }

    public function resendOtp(Request $request, LoginOtp $otp): RedirectResponse
    {
        $user = $otp->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['login' => 'Please sign in again to request a new code.']);
        }
        $otp->send($request, $user);

        return redirect()->route('login.otp')->with('status', 'A new code was sent. Only the newest code will work.');
    }

    private function completeLogin(Request $request, User $user): RedirectResponse|JsonResponse
    {
        Auth::login($user);
        $request->session()->regenerate();
        if (! $user->isUser() && parse_url((string) $request->session()->get('url.intended'), PHP_URL_PATH) === '/book-now') {
            $request->session()->forget('url.intended');
        }
        Activity::create(['user_id' => $user->id, 'type' => 'login', 'description' => 'Successful staff or customer login', 'subject_type' => User::class, 'subject_id' => $user->id]);
        if ($request->expectsJson()) {
            return response()->json(['user' => $user, 'policies' => ResortSetting::values(), 'csrf' => csrf_token()]);
        }
        if ($user->isStaff()) {
            $request->session()->forget('url.intended');

            return redirect()->route('staff.dashboard');
        }
        if ($user->isUser()) {
            $intendedUrl = $request->session()->get('url.intended');
            $intendedPath = is_string($intendedUrl) ? parse_url($intendedUrl, PHP_URL_PATH) : null;
            if (is_string($intendedPath) && preg_match('#^/bookings/([0-9]+)(?:/|$)#', $intendedPath, $matches)) {
                $booking = Booking::find((int) $matches[1]);
                if (! $booking || ! $booking->belongsToCustomer($user)) {
                    $request->session()->forget('url.intended');
                }
            }

            return redirect()->intended(route('customer.book'));
        }

        return redirect()->intended($this->dashboardRouteFor($user->role));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    protected function dashboardRouteFor(string $role): string
    {
        return match ($role) {
            'owner' => '/owner-dashboard',
            'manager' => '/dashboard',
            'staff' => '/staff-dashboard',
            'user' => '/resources',
            default => '/',
        };
    }
}
