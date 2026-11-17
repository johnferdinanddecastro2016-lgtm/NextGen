@extends('layouts.app')

@section('title', 'Add Room or Facility')

@section('content')
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">Rooms and facilities</div>
            <h1 class="page-title">Add a room or facility</h1>
            <div class="welcome-subtitle">Set up the details your team needs to welcome guests.</div>
        </div>
        <a href="{{ route('resources.index') }}" class="button button-secondary">Back to rooms</a>
    </div>
    <form action="{{ route('resources.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @include('resources.form', ['resource' => null])
    </form>
</div>
@endsection
