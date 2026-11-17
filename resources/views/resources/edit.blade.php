@extends('layouts.app')

@section('title', 'Edit Room or Facility')

@section('content')
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">Rooms and facilities</div>
            <h1 class="page-title">Edit room or facility</h1>
            <div class="welcome-subtitle">Update details, pricing, and availability for {{ $resource->name }}.</div>
        </div>
        <a href="{{ route('resources.show', $resource) }}" class="button button-secondary">Back to details</a>
    </div>
    <form action="{{ route('resources.update', $resource) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        @include('resources.form', ['resource' => $resource])
    </form>
</div>
@endsection
