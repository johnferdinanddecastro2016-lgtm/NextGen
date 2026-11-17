@extends('layouts.app')
@section('title', 'Edit user account')
@section('content')
<div class="page-wrap">
    <div class="welcome-row"><div><div class="eyebrow">Team access</div><h1 class="page-title">Edit user account</h1><div class="welcome-subtitle">Manage account details and permitted roles.</div></div><a href="{{ route('users.index') }}" class="button button-neutral">Back to users</a></div>
    @include('users.form', ['user' => $user ?? null])
</div>
@endsection
