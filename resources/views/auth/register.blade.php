@extends('layouts.app')

@section('title', 'Sign up')

@section('content')
<div class="auth-shell">
    <div class="auth-card">
        <div class="auth-panel">
            <x-auth-brand />
            <div class="eyebrow">Welcome to NextGen</div>
            <h2>Sign up</h2>

            @if ($errors->any())
                <div class="flash-message error" role="alert">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            <form action="{{ route('register.submit') }}" method="POST" class="auth-form" aria-label="Create account details">
                @csrf
                <div class="form-group">
                    <label for="name">Full name</label>
                    <input id="name" name="name" type="text" class="input" value="{{ old('name') }}" placeholder="Enter your full name" autocomplete="name" maxlength="255" required>
                </div>
                <div class="form-group">
                    <label for="username">Username</label>
                    <input id="username" name="username" type="text" class="input" value="{{ old('username') }}" placeholder="Choose a username" autocomplete="username" maxlength="255" required>
                </div>
                <div class="form-group">
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" class="input" value="{{ old('email') }}" placeholder="Enter your email" autocomplete="email" maxlength="255" required>
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input id="password" name="password" type="password" class="input" placeholder="At least 12 characters" autocomplete="new-password" minlength="12" required>
                </div>
                <div class="form-group">
                    <label for="password_confirmation">Confirm password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" class="input" placeholder="Confirm your password" autocomplete="new-password" minlength="12" required>
                </div>
                <button type="submit" class="button button-dark">Create account</button>
            </form>

            <p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Log in</a></p>
        </div>
    </div>
</div>
@endsection
