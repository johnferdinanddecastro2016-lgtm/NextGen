@extends('layouts.app')

@section('title', 'Account settings')

@section('content')
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">Your admin account</div>
            <h1 class="page-title">Account settings</h1>
            <p class="welcome-subtitle">Manage your sign-in email and password.</p>
        </div>
    </div>

    @if(session('status'))
        <div class="flash-message success" role="status">{{ session('status') }}</div>
    @endif

    <div class="grid items-start gap-6 xl:grid-cols-2">
        <form method="POST" action="{{ route('account.email') }}" class="panel p-6" aria-label="Change email">
            @csrf
            @method('PUT')
            <h2 class="panel-title">Change email</h2>
            <p class="mt-2 text-sm text-slate-500">Current email: {{ $user->email }}</p>
            <div class="mt-5 grid gap-4">
                <div class="form-group">
                    <label for="account-email">New email address</label>
                    <input id="account-email" name="email" type="email" value="{{ old('email', $user->email) }}" class="input" autocomplete="email" maxlength="255" required @error('email', 'emailUpdate') aria-invalid="true" aria-describedby="account-email-error" @enderror>
                    @error('email', 'emailUpdate')<p id="account-email-error" class="text-xs text-red-700">{{ $message }}</p>@enderror
                </div>
                <div class="form-group">
                    <label for="email-current-password">Current password</label>
                    <input id="email-current-password" name="current_password" type="password" class="input" autocomplete="current-password" required @error('current_password', 'emailUpdate') aria-invalid="true" aria-describedby="email-password-error" @enderror>
                    @error('current_password', 'emailUpdate')<p id="email-password-error" class="text-xs text-red-700">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="form-actions"><button type="submit" class="button button-dark">Update email</button></div>
        </form>

        <form method="POST" action="{{ route('account.password') }}" class="panel p-6" aria-label="Change password">
            @csrf
            @method('PUT')
            <h2 class="panel-title">Change password</h2>
            <p class="mt-2 text-sm text-slate-500">Use at least 12 characters for your new password.</p>
            <div class="mt-5 grid gap-4">
                <div class="form-group">
                    <label for="password-current">Current password</label>
                    <input id="password-current" name="current_password" type="password" class="input" autocomplete="current-password" required @error('current_password', 'passwordUpdate') aria-invalid="true" aria-describedby="password-current-error" @enderror>
                    @error('current_password', 'passwordUpdate')<p id="password-current-error" class="text-xs text-red-700">{{ $message }}</p>@enderror
                </div>
                <div class="form-group">
                    <label for="password-new">New password</label>
                    <input id="password-new" name="password" type="password" class="input" autocomplete="new-password" minlength="12" required @error('password', 'passwordUpdate') aria-invalid="true" aria-describedby="password-new-error" @enderror>
                    @error('password', 'passwordUpdate')<p id="password-new-error" class="text-xs text-red-700">{{ $message }}</p>@enderror
                </div>
                <div class="form-group">
                    <label for="password-confirmation">Confirm new password</label>
                    <input id="password-confirmation" name="password_confirmation" type="password" class="input" autocomplete="new-password" minlength="12" required>
                </div>
            </div>
            <div class="form-actions"><button type="submit" class="button button-dark">Update password</button></div>
        </form>
    </div>
</div>
@endsection
