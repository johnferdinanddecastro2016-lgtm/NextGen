@extends('layouts.app')

@section('title', isset($token) ? 'New Password' : 'Reset Password')

@section('content')
<div class="auth-shell">
    <div class="auth-card">
        <div class="auth-panel">
            <x-auth-brand />
            <div class="eyebrow">Account security</div>
            <h2>{{ isset($token) ? 'Choose a new password' : 'Reset your password' }}</h2>
            <p class="auth-description">{{ isset($token) ? 'Choose a strong password with at least 12 characters.' : 'Enter your account email to request a secure password reset link.' }}</p>
            @if(session('status'))<div class="flash-message success" role="status">{{ session('status') }}</div>@endif
            @if($errors->any())
                <div class="flash-message error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
            @endif
            <form method="post" action="{{ isset($token) ? route('password.update') : route('password.email') }}" class="auth-form">
                @csrf
                <div class="form-group"><label for="recovery-email">Email address</label><input id="recovery-email" class="input" type="email" name="email" autocomplete="email" value="{{ old('email', request('email')) }}" required></div>
                @isset($token)
                    <input type="hidden" name="token" value="{{ $token }}">
                    <div class="form-group"><label for="recovery-password">New password</label><input id="recovery-password" class="input" type="password" name="password" minlength="12" autocomplete="new-password" required></div>
                    <div class="form-group"><label for="recovery-confirmation">Confirm password</label><input id="recovery-confirmation" class="input" type="password" name="password_confirmation" minlength="12" autocomplete="new-password" required></div>
                @endisset
                <button class="button {{ isset($token) ? 'button-success' : 'button-dark' }}" type="submit">{{ isset($token) ? 'Save new password' : 'Request reset link' }}</button>
                <a href="{{ route('login') }}" class="button button-neutral">Back to login</a>
            </form>
        </div>
    </div>
</div>
@endsection
