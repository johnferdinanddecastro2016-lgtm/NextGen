@extends('layouts.app')

@section('title', 'Edit Booking')

@section('content')
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">Reservation management</div>
            <h1 class="page-title">Update booking</h1>
            <div class="welcome-subtitle">Review the reservation status, dates, and guest requests.</div>
        </div>
        <a href="{{ route('bookings.show', $booking) }}" class="button button-neutral">Back to reservation</a>
    </div>

    <form action="{{ route('bookings.update', $booking) }}" method="POST" class="panel">
        @csrf
        @method('PUT')
        <div class="panel-heading">
            <div><div class="panel-overline">{{ $booking->reference ?: 'Booking #'.$booking->id }}</div><h2 class="panel-title">{{ $booking->guest_name }}</h2></div>
            <x-status-badge :status="$booking->status" />
        </div>
        <div class="form-grid">
            <div class="form-group">
                <label for="booking-status">Reservation status</label>
                <select id="booking-status" name="status" class="select">
                    @foreach(['pending','confirmed','checked-in','checked-out','cancelled','completed'] as $status)
                        <option value="{{ $status }}" @selected(old('status', $booking->status) === $status)>{{ ucfirst(str_replace('-', ' ', $status)) }}</option>
                    @endforeach
                </select>
                <p class="inline-note">Only valid changes in the booking workflow can be saved.</p>
            </div>
            <div class="form-group">
                <label for="booking-notes">Special requests / notes</label>
                <textarea id="booking-notes" name="notes" rows="4" class="textarea">{{ old('notes', $booking->notes) }}</textarea>
            </div>
            <div class="form-group" style="grid-column:1 / -1;">
                <label for="cancellation_reason">Cancellation reason</label>
                <textarea id="cancellation_reason" name="cancellation_reason" rows="3" maxlength="2000" class="textarea" placeholder="Required only when cancelling this reservation">{{ old('cancellation_reason', $booking->cancellation_reason) }}</textarea>
                @error('cancellation_reason')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="form-actions">
            <a href="{{ route('bookings.index') }}" class="button button-danger-soft">Cancel</a>
            <button type="submit" class="button button-success"><x-icon name="check" /> Save changes</button>
        </div>
    </form>
    @if(in_array($booking->status, ['pending', 'confirmed'], true))
        <section class="panel" style="margin-top:22px;">
            <div class="panel-heading"><div><div class="panel-overline">Change of plans</div><h2 class="panel-title">Reschedule reservation</h2></div><x-icon name="calendar" /></div>
            <p class="welcome-subtitle" style="margin-bottom:18px;">Current stay: {{ $booking->check_in->format('M d, Y') }} to {{ $booking->check_out->format('M d, Y') }}. New dates are checked against availability and the booking policy.</p>
            <form method="POST" action="{{ route('bookings.reschedule', $booking) }}">
                @csrf
                <div class="form-grid">
                    <div class="form-group"><label for="new-check-in">New check-in</label><input id="new-check-in" type="date" name="check_in" min="{{ today()->toDateString() }}" value="{{ old('check_in') }}" required class="input"></div>
                    <div class="form-group"><label for="new-check-out">New check-out</label><input id="new-check-out" type="date" name="check_out" min="{{ today()->toDateString() }}" value="{{ old('check_out') }}" required class="input"></div>
                </div>
                <div class="form-actions"><button class="button button-warning" type="submit"><x-icon name="calendar" /> Reschedule booking</button></div>
            </form>
        </section>
    @endif
</div>
@endsection
