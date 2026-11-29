<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view($request->user()->isOwner() ? 'profile.account' : 'profile.edit', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'alpha_dash:ascii', 'max:255', Rule::unique('users')->ignore($user)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:11', 'regex:/^[0-9]+$/'],
            'address' => ['nullable', 'string', 'max:2000'],
            'current_password' => [Rule::requiredIf($request->input('email') !== $user->email || $request->input('username') !== $user->username), 'nullable', 'current_password'],
        ]);
        unset($data['current_password']);
        $user->fill($data);
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }
        $user->save();

        return to_route('profile.edit')->with('status', 'Your profile has been updated.');
    }

    public function updateEmail(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validateWithBag('emailUpdate', [
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'current_password' => ['required', 'current_password'],
        ]);
        DB::transaction(function () use ($request, $user, $data): void {
            $user->forceFill(['email' => $data['email'], 'remember_token' => Str::random(60)]);
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            $user->save();
            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        });
        $request->session()->regenerate();

        return to_route('account.edit')->with('status', 'Your sign-in email has been changed. Use your new email the next time you log in.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('passwordUpdate', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:12', 'confirmed', 'different:current_password'],
        ]);
        DB::transaction(function () use ($request, $data): void {
            $request->user()->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
            DB::table('sessions')->where('user_id', $request->user()->id)->where('id', '!=', $request->session()->getId())->delete();
        });
        $request->session()->regenerate();

        return to_route($request->user()->isOwner() ? 'account.edit' : 'profile.edit')->with('status', 'Your password has been changed.');
    }

    public function updatePhoto(Request $request): RedirectResponse
    {
        $request->validateWithBag('profilePhoto', [
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
        ]);
        $path = $request->file('photo')->store('profile-photos', 'local');
        if (! $path) {
            throw ValidationException::withMessages(['photo' => 'The photo could not be saved. Please try again.'])->errorBag('profilePhoto');
        }
        try {
            $oldPath = DB::transaction(function () use ($request, $path): ?string {
                $user = User::lockForUpdate()->findOrFail($request->user()->id);
                $oldPath = $user->profile_photo_path;
                $user->forceFill(['profile_photo_path' => $path])->save();

                return $oldPath;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
        if ($oldPath) {
            Storage::disk('local')->delete($oldPath);
        }

        return to_route('profile.edit')->with('status', 'Your profile picture has been updated.');
    }

    public function photo(Request $request): BinaryFileResponse
    {
        $path = $request->user()->profile_photo_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
