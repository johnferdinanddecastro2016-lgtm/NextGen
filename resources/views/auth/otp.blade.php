@extends('layouts.app')
@section('title', 'Verify sign-in')
@section('content')
<div class="auth-shell">
    <div class="auth-card">
        <div class="auth-panel">
            <x-auth-brand />
            <div class="eyebrow">Email verification</div>
            <h2>Enter your sign-in code</h2>
            <p class="auth-description">Enter the 6-digit code sent to {{ $maskedEmail }}. It expires in 5 minutes. Check your spam folder too.</p>
            @if(session('status'))<div class="flash-message success" role="status">{{ session('status') }}</div>@endif
            @if($errors->any())<div class="flash-message error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
            <form method="POST" action="{{ route('login.otp.verify') }}" class="auth-form">
                @csrf
                <div class="form-group"><label for="code">Verification code</label><input id="code" name="code" class="input" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required autofocus></div>
                <button type="submit" class="button button-dark">Verify and sign in</button>
            </form>
            <form method="POST" action="{{ route('login.otp.resend') }}" class="auth-form">@csrf<button type="submit" class="button button-secondary">Resend code</button></form>
            <a href="{{ route('login') }}" class="button button-neutral">Back to login</a>
        </div>
    </div>
</div>
@endsection
