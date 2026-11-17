@extends('layouts.app')

@section('title', 'Staff Dashboard')

@section('content')
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">Staff dashboard</div>
            <h1 class="page-title">Today at a glance</h1>
            <div class="welcome-subtitle">Keep upcoming arrivals and daily service tasks organized.</div>
        </div>
        <div class="flex flex-wrap gap-3">
            <a href="{{ route('resources.create') }}" class="button button-secondary"><x-icon name="plus" /> Add rooms</a>
            <a href="{{ route('resources.index') }}" class="button button-secondary"><x-icon name="resource" /> Browse rooms</a>
        </div>
    </div>

    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-icon blue"><x-icon name="booking" /></div>
            <div>
                <div class="stat-label">Today</div>
                <div class="stat-value">{{ $todayBookings }}</div>
                <div class="stat-hint">Bookings today</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon green"><x-icon name="resource" /></div>
            <div>
                <div class="stat-label">Available</div>
                <div class="stat-value">{{ $availableRooms }}</div>
                <div class="stat-hint">Open rooms</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon yellow"><x-icon name="payment" /></div>
            <div>
                <div class="stat-label">Pending</div>
                <div class="stat-value">{{ $pendingBookings }}</div>
                <div class="stat-hint">Payment checks</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon green"><x-icon name="report" /></div>
            <div>
                <div class="stat-label">Confirmed</div>
                <div class="stat-value">{{ $confirmedBookings }}</div>
                <div class="stat-hint">Approved records</div>
            </div>
        </div>
    </div>

    <div class="panel table-panel">
        <div class="panel-heading">
            <div>
                <div class="panel-overline">Reservations</div>
                <h2 class="panel-title">Recent guest bookings</h2>
            </div>
        </div>
        @foreach($recentBookings as $booking)
            <div class="dashboard-list-item">
                <div>
                    <div class="list-title">{{ $booking->guest_name }}</div>
                    <div class="list-meta">{{ $booking->resource->name ?? 'Resource' }} · {{ $booking->check_in->format('M d') }} to {{ $booking->check_out->format('M d') }}</div>
                </div>
                <x-status-badge :status="$booking->status" />
            </div>
        @endforeach
    </div>
</div>
@endsection
