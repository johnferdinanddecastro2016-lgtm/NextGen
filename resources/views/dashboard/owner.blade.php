@extends('layouts.app')

@section('title', auth()->user()->isManager() ? 'Management Dashboard' : 'Owner Dashboard')

@section('content')
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">{{ auth()->user()->isManager() ? 'Management dashboard' : 'Owner dashboard' }}</div>
            <h1 class="page-title">Operations overview</h1>
            <div class="welcome-subtitle">Track availability, bookings, and revenue in real time.</div>
        </div>
    </div>

    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-icon green"><x-icon name="resource" /></div>
            <div>
                <div class="stat-label">Total rooms</div>
                <div class="stat-value">{{ $totalRooms }}</div>
                <div class="stat-hint">Across all categories</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon blue"><x-icon name="dashboard" /></div>
            <div>
                <div class="stat-label">Available</div>
                <div class="stat-value">{{ $availableRooms }}</div>
                <div class="stat-hint">Ready to book</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon yellow"><x-icon name="booking" /></div>
            <div>
                <div class="stat-label">Booked</div>
                <div class="stat-value">{{ $bookedRooms }}</div>
                <div class="stat-hint">Currently occupied</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon green"><x-icon name="payment" /></div>
            <div>
                <div class="stat-label">Revenue</div>
                <div class="stat-value">₱{{ number_format($totalRevenue, 2) }}</div>
                <div class="stat-hint">Total paid</div>
            </div>
        </div>
    </div>

    <div class="dashboard-grid" style="margin-bottom:20px;">
        <div class="panel">
            <div class="panel-heading">
                <div>
                    <div class="panel-overline">Bookings</div>
                    <h2 class="panel-title">Status distribution</h2>
                </div>
            </div>
            <div class="panel-grid">
                @foreach($statusCounts as $status)
                    <div>
                        <div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:6px;">
                            <span style="text-transform:uppercase;color:#64748b;font-weight:700;">{{ $status->status }}</span>
                            <strong>{{ $status->total }}</strong>
                        </div>
                        <div class="status-track">
                            <div class="status-meter" data-status="{{ $status->status }}" style="width:{{ min(($status->total / max($totalBookings,1)) * 100, 100) }}%;"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="panel">
            <div class="panel-heading">
                <div>
                    <div class="panel-overline">Revenue</div>
                    <h2 class="panel-title">Monthly summary</h2>
                </div>
            </div>
            <div class="panel-grid">
                @foreach($monthlyRevenue as $month)
                    <div style="display:flex;justify-content:space-between;padding:10px 12px;border-radius:8px;background:#f8fafc;border:1px solid #e2e8f0;font-size:11px;">
                        <span>{{ $month->month }}</span>
                        <strong>₱{{ number_format($month->revenue, 2) }}</strong>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="dashboard-grid">
        <div class="panel table-panel">
            <div class="panel-heading">
                <div>
                    <div class="panel-overline">Guests</div>
                    <h2 class="panel-title">Recent bookings</h2>
                </div>
                <a href="{{ route('bookings.index') }}" class="panel-link">View all <x-icon name="arrow-right" /></a>
            </div>
            <div>
                @foreach($recentBookings as $booking)
                    <div class="dashboard-list-item">
                        <div>
                            <div class="list-title">{{ $booking->guest_name }}</div>
                            <div class="list-meta">{{ $booking->resource->name ?? 'Unknown resource' }}</div>
                        </div>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <x-status-badge :status="$booking->status" />
                            <a href="{{ route('bookings.show', $booking) }}" class="record-action">Details <x-icon name="arrow-right" /></a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="panel table-panel">
            <div class="panel-heading">
                <div>
                    <div class="panel-overline">Payments</div>
                    <h2 class="panel-title">Recent transactions</h2>
                </div>
            </div>
            <div>
                @foreach($recentTransactions as $payment)
                    <div class="dashboard-list-item">
                        <div>
                            <div class="list-title">{{ $payment->booking->guest_name ?? 'Booking' }}</div>
                            <div class="list-meta">{{ $payment->method }}</div>
                        </div>
                        <div style="text-align:right;">
                            <div class="list-title" style="color:#2563eb;">₱{{ number_format($payment->amount, 2) }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection
