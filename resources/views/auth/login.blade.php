@extends('layouts.app')

@section('title', 'Login')

@section('content')
<div class="auth-shell">
    <div class="auth-card">
        <div class="auth-panel">
            <x-auth-brand />
            <div class="eyebrow">Welcome back</div>
            <h2>Sign in</h2>

            @if (session('status'))
                <div class="flash-message success" role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="flash-message error" role="alert">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <form action="{{ route('login.submit') }}" method="POST" class="auth-form">
                @csrf
                <div class="form-group">
                    <label for="login">Username or Email</label>
                    <div class="input-wrap">
                        <x-icon name="user" class="icon" />
                        <input id="login" name="login" type="text" class="input" value="{{ old('login') }}" placeholder="Enter username or email" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-wrap">
                        <x-icon name="resource" class="icon" />
                        <input id="password" name="password" type="password" class="input" placeholder="Password" required>
                    </div>
                </div>

                <button type="submit" class="button button-dark button-submit">
                    <span>Log in</span>
                    <x-icon name="arrow-right" />
                </button>
            </form>

            <p class="auth-switch">Don't have an account? <a href="{{ route('register') }}">Sign up</a></p>

            <p class="auth-switch"><a href="{{ route('password.request') }}">Forgot password?</a></p>

        </div>
    </div>
</div>
@endsection
