@extends('layouts.app')

@section('title', 'My Profile')

@section('content')
<div class="page-wrap customer-profile">
    <section class="profile-header-card" aria-label="My Profile">
        <div class="profile-cover"><span>NEXTGEN PASCUAL RESORT</span><p>Your space. Your next getaway.</p></div>
        <div class="profile-identity-row">
            <div class="profile-identity"><x-user-avatar :user="$user" class="profile-avatar" /><div class="profile-name"><h1>{{ $user->name }}</h1><p>{{ '@'.$user->username }} <span aria-hidden="true">&middot;</span> Customer account</p></div></div>
            <div class="profile-header-actions"><a href="#profile-photo-editor" onclick="document.getElementById('profile-photo-editor').open = true" class="button button-secondary">Change photo</a><a href="#personal-information" class="button button-dark"><x-icon name="edit" /> Edit profile</a></div>
        </div>
        <details id="profile-photo-editor" class="profile-photo-editor" @if($errors->profilePhoto->any()) open @endif><summary>Profile picture</summary>
            <form method="POST" action="{{ route('profile.photo.update') }}" enctype="multipart/form-data" class="profile-photo-form">
                @csrf @method('PUT')
                <div class="form-group"><label for="profile-photo">Choose a profile picture</label><input id="profile-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" class="input" required><p class="text-xs text-slate-500">JPG, PNG, or WebP. Maximum 2 MB and 4096 × 4096 pixels.</p>@error('photo', 'profilePhoto')<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div><button class="button button-dark" type="submit">Upload photo</button>
            </form>
        </details>
        <nav class="profile-section-nav" aria-label="Profile sections"><a href="#personal-information">About</a><a href="#account-security" onclick="document.getElementById('account-security').open = true">Password &amp; security</a><a href="{{ route('my-booking') }}">My bookings</a></nav>
    </section>
    <div class="profile-content-grid">
        <aside class="profile-intro-column">
            <section class="panel profile-intro"><h2>Intro</h2><p class="profile-intro-description">A little about you, all in one place.</p>
                <dl class="profile-intro-details">
                    <div><dt><x-icon name="user" /> Full name</dt><dd>{{ $user->name }}</dd></div>
                    <div><dt>Email address</dt><dd>{{ $user->email }}</dd></div>
                    <div><dt>Contact number</dt><dd>{{ $user->phone ?: 'Not added yet' }}</dd></div>
                    <div><dt>Address</dt><dd>{{ $user->address ?: 'Not added yet' }}</dd></div>
                    <div><dt>Joined</dt><dd>{{ $user->created_at->format('F Y') }}</dd></div>
                </dl>
                <a href="#personal-information" class="button button-secondary profile-intro-edit">Edit your details</a>
            </section>
            <section class="panel profile-account-note"><span class="profile-account-dot" aria-hidden="true"></span><div><strong>Your personal account</strong><p>Keep your contact details up to date for your next stay.</p></div></section>
        </aside>
        <div class="profile-forms">
            <form id="personal-information" method="POST" action="{{ route('profile.update') }}" class="panel profile-details-card" aria-label="Personal information">
                @csrf @method('PUT')
                <div class="profile-card-heading"><span class="profile-card-icon"><x-icon name="user" /></span><div><h2>Personal information</h2><p>Update the details on your profile.</p></div></div>
                <div class="form-grid">
                    @foreach (['name' => 'Full name', 'username' => 'Username', 'email' => 'Email address', 'phone' => 'Contact number'] as $field => $label)
                        <div class="form-group">
                            <label for="profile-{{ $field }}">{{ $label }}</label>
                            <input id="profile-{{ $field }}" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : ($field === 'phone' ? 'tel' : 'text') }}" value="{{ old($field, $user->{$field}) }}" class="input" maxlength="{{ $field === 'phone' ? 11 : 255 }}" autocomplete="{{ $field === 'phone' ? 'tel' : $field }}" @required($field !== 'phone')>
                            @error($field)<p class="text-xs text-red-700">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                    <div class="form-group sm:col-span-2"><label for="profile-address">Address</label><textarea id="profile-address" name="address" class="textarea" rows="3" maxlength="2000" autocomplete="street-address">{{ old('address', $user->address) }}</textarea>@error('address')<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div>
                    <div class="form-group sm:col-span-2"><label for="profile-current-password">Current password</label><input id="profile-current-password" name="current_password" type="password" class="input" autocomplete="current-password"><p class="text-xs text-slate-500">Required only when changing your email address or username.</p>@error('current_password')<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div>
                </div>
                <div class="form-actions"><button type="submit" class="button button-dark">Save profile</button></div>
            </form>
            <details id="account-security" class="panel profile-details-card profile-password-card" @if($errors->passwordUpdate->any()) open @endif>
                <summary class="profile-password-summary">Change password <span>Open settings</span></summary>
                <form method="POST" action="{{ route('profile.password') }}" aria-label="Change password">
                @csrf @method('PUT')
                <div class="profile-card-heading"><span class="profile-card-icon"><x-icon name="check" /></span><div><h2>Change password</h2><p>Keep your account secure with a strong password.</p></div></div>
                <div class="form-grid">
                    <div class="form-group sm:col-span-2"><label for="password-current">Current password</label><input id="password-current" name="current_password" type="password" class="input" autocomplete="current-password" required>@error('current_password', 'passwordUpdate')<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div>
                    <div class="form-group"><label for="password-new">New password</label><input id="password-new" name="password" type="password" class="input" autocomplete="new-password" minlength="12" required><p class="text-xs text-slate-500">Use at least 12 characters.</p>@error('password', 'passwordUpdate')<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div>
                    <div class="form-group"><label for="password-confirmation">Confirm new password</label><input id="password-confirmation" name="password_confirmation" type="password" class="input" autocomplete="new-password" minlength="12" required></div>
                </div>
                <div class="form-actions"><button type="submit" class="button button-dark">Update password</button></div>
            </form>
            </details>
        </div>
    </div>
</div>
@endsection
