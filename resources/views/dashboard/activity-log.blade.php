@extends('layouts.app')

@section('title', 'Activity Log')

@section('content')
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">Audit trail</div>
            <h1 class="page-title">System activity</h1>
            <div class="welcome-subtitle">Review actions recorded across the resort portal.</div>
        </div>
    </div>

    <form method="GET" action="{{ route('activity-log') }}" class="panel mb-5">
        <div class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <x-date-range-fields />
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="button button-dark">Apply filters</button>
                <a href="{{ route('activity-log') }}" class="button button-secondary">Reset</a>
            </div>
        </div>
    </form>
    <p class="mb-4 text-sm text-slate-500" role="status">Showing {{ $activities->firstItem() ?? 0 }}–{{ $activities->lastItem() ?? 0 }} of {{ $activities->total() }} records</p>
    <div class="panel table-panel">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Activity</th>
                    <th>Details</th>
                    <th>Performed by</th>
                    <th>Date and time</th>
                </tr>
            </thead>
            <tbody>
                @forelse($activities as $activity)
                    <tr>
                        <td><span class="status-pill">{{ ucwords(str_replace('_', ' ', $activity->type)) }}</span></td>
                        <td>{{ $activity->description }}</td>
                        <td>{{ $activity->user->name ?? 'System' }}</td>
                        <td>
                            <div>{{ $activity->created_at->format('M d, Y g:i A') }}</div>
                            <div class="list-meta">{{ $activity->created_at->diffForHumans() }}</div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" style="text-align:center;padding:22px;color:#77847a;">No activity found for the selected filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="margin-top:16px;">{{ $activities->links() }}</div>
</div>
@endsection
