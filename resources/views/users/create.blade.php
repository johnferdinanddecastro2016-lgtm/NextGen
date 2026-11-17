@extends('layouts.app')
@section('title', 'Create account')
@section('content')
<div class="page-wrap">
    <div class="welcome-row"><div><div class="eyebrow">Team access</div><h1 class="page-title">Create account</h1><div class="welcome-subtitle">Create login details for a staff account.</div></div><a href="{{ route('users.index') }}" class="button button-neutral">Back to users</a></div>
    @include('users.form', ['user' => $user ?? null, 'staffOnly' => false])
</div>
@endsection
