@extends('layouts.app')
@section('title', 'Guests')
@section('content')
<div class="page-wrap">
    <div class="welcome-row"><div><div class="eyebrow">Guest information</div><h1 class="page-title">Guest directory</h1><p class="welcome-subtitle">Record guest details before creating a reservation.</p></div><a href="{{ route('bookings.create') }}" class="button button-dark">New booking</a></div>
    <div class="grid items-start gap-6 xl:grid-cols-[320px_minmax(0,1fr)]">
        <form method="POST" action="{{ $editingGuest ? route('guests.update', $editingGuest) : route('guests.store') }}" class="panel">
            @csrf @if($editingGuest) @method('PUT') @endif
            <div class="panel-heading"><h2 class="panel-title">{{ $editingGuest ? 'Edit guest' : 'Add guest' }}</h2></div>
            <div class="flex flex-col gap-4">@foreach(['name' => 'Full name', 'email' => 'Email address', 'phone' => 'Contact number', 'address' => 'Address'] as $field => $label)<div class="form-group"><label for="guest-{{ $field }}">{{ $label }} *</label><input id="guest-{{ $field }}" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : ($field === 'phone' ? 'tel' : 'text') }}" value="{{ old($field, $editingGuest?->{$field}) }}" maxlength="{{ $field === 'address' ? 2000 : ($field === 'phone' ? 40 : 255) }}" required class="input">@error($field)<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div>@endforeach</div>
            <div class="form-actions"><button class="button button-dark" type="submit">Save guest</button>@if($editingGuest)<a href="{{ route('guests.index') }}" class="button button-secondary">Cancel</a>@endif</div>
        </form>
        <div class="min-w-0"><form method="GET" action="{{ route('guests.index') }}" class="mb-4 flex gap-3"><label class="sr-only" for="guest-search">Search guests</label><input id="guest-search" name="q" value="{{ request('q') }}" class="input" placeholder="Search guest name, email, or contact number"><button class="button button-secondary">Search</button></form>
            <section class="panel table-panel"><table class="data-table"><thead><tr><th>Guest</th><th>Contact</th><th>Bookings</th><th>Actions</th></tr></thead><tbody>@forelse($guests as $guest)<tr><td><strong>{{ $guest->name }}</strong><p class="list-meta">{{ $guest->address }}</p></td><td>{{ $guest->email }}<p class="list-meta">{{ $guest->phone }}</p></td><td>{{ $guest->bookings_count }}</td><td><div class="record-actions"><a href="{{ route('guests.edit', $guest) }}" class="record-action">Edit</a><a href="{{ route('bookings.create', ['guest_id' => $guest->id]) }}" class="record-action">Create booking</a></div></td></tr>@empty<tr><td colspan="4">No guests found.</td></tr>@endforelse</tbody></table></section><div class="mt-4">{{ $guests->links() }}</div>
        </div>
    </div>
</div>
@endsection
