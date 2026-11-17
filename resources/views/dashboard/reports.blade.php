@extends('layouts.app')

@section('title', 'Reports')

@section('content')
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">Analytics</div>
            <h1 class="page-title">Resort performance</h1>
            <div class="welcome-subtitle">Summary of bookings and revenue performance.</div>
        </div>
    </div>

    <form method="GET" action="{{ route('reports.index') }}" class="panel report-toolbar">
        <div class="form-group"><label for="report-type">Report type</label><select id="report-type" name="report_type" class="select">@foreach(['summary' => 'Summary', 'availability' => 'Available / booked spaces', 'bookings' => 'Bookings', 'revenue' => 'Revenue'] as $value => $label)<option value="{{ $value }}" @selected($reportType === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="form-group"><label for="report-period">Report period</label><select id="report-period" name="period" class="select">@foreach(['daily', 'weekly', 'monthly'] as $period)<option value="{{ $period }}" @selected(request('period', 'monthly') === $period)>{{ ucfirst($period) }}</option>@endforeach</select></div>
        <div class="form-group"><label for="report-from">From date</label><input id="report-from" type="date" name="from" value="{{ request('from') }}" class="input"></div>
        <div class="form-group"><label for="report-to">To date</label><input id="report-to" type="date" name="to" value="{{ request('to') }}" class="input"></div>
        <button class="button button-dark" type="submit"><x-icon name="search" /> Apply filters</button>
        <a href="{{ route('reports.index', array_merge(request()->only(['period', 'report_type', 'from', 'to']), ['format' => 'csv'])) }}" class="button button-export">Export CSV</a>
        <button class="button button-neutral" type="button" data-print-report>Print report</button>
    </form>

    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-icon green"><x-icon name="booking" /></div>
            <div>
                <div class="stat-label">Bookings</div>
                <div class="stat-value">{{ $totalBookings }}</div>
                <div class="stat-hint">Total records</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon blue"><x-icon name="report" /></div>
            <div>
                <div class="stat-label">Confirmed</div>
                <div class="stat-value">{{ $confirmedBookings }}</div>
                <div class="stat-hint">Approved stays</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon green"><x-icon name="payment" /></div>
            <div>
                <div class="stat-label">Revenue</div>
                <div class="stat-value">₱{{ number_format($totalRevenue, 2) }}</div>
                <div class="stat-hint">Gross revenue</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon yellow"><x-icon name="booking" /></div>
            <div>
                <div class="stat-label">Pending bookings</div>
                <div class="stat-value">{{ $pendingBookings }}</div>
                <div class="stat-hint">Awaiting confirmation</div>
            </div>
        </div>
    </div>

    @if ($reportType === 'availability')
        <section class="panel table-panel"><div class="panel-heading"><h2 class="panel-title">Availability for selected dates</h2></div><table class="data-table"><thead><tr><th>Room / facility</th><th>Type</th><th>Availability</th></tr></thead><tbody>@forelse($availabilityReport as $row)<tr><td>{{ $row['name'] }}</td><td>{{ $row['type'] }}</td><td>{{ $row['availability'] }}</td></tr>@empty<tr><td colspan="3">No active rooms or facilities.</td></tr>@endforelse</tbody></table></section>
    @elseif ($reportType === 'bookings')
        <section class="panel table-panel"><div class="panel-heading"><h2 class="panel-title">{{ ucfirst(request('period', 'monthly')) }} booking report</h2></div><table class="data-table"><thead><tr><th>Period</th><th>Bookings</th></tr></thead><tbody>@forelse($bookingReport as $row)<tr><td>{{ $row->period }}</td><td>{{ $row->total }}</td></tr>@empty<tr><td colspan="2">No bookings for the selected period.</td></tr>@endforelse</tbody></table></section>
    @else
    <div class="panel table-panel">
        <div class="panel-heading">
            <div>
                <div class="panel-overline">Revenue</div>
                <h2 class="panel-title">{{ ucfirst(request('period', 'monthly')) }} revenue report</h2>
            </div>
        </div>

        <table class="data-table">
            <thead>
                <tr>
                    <th>Period</th>
                    <th class="money-cell">Revenue</th>
                </tr>
            </thead>
            <tbody>
                @forelse($monthlyRevenue as $month)
                    <tr>
                        <td>{{ $month->month }}</td>
                        <td class="money-cell">₱{{ number_format($month->revenue, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="2" class="report-empty">No recorded revenue for the selected period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @endif
</div>
@endsection
