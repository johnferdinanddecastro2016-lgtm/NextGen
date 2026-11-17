@extends('layouts.app')
@section('title', 'Notification Delivery')
@section('content')
<div class="page-wrap">
    <div class="welcome-row"><div><div class="eyebrow">Guest communications</div><h1 class="page-title">Email &amp; SMS delivery</h1><div class="welcome-subtitle">Track booking notifications, retry failed attempts and check SMS provider status.</div></div></div>
    <p data-notification-feedback role="alert" class="mt-4 text-sm text-red-700" hidden></p>
    <form method="GET" class="panel mt-5 mb-5">
        <div class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <div class="form-group"><label for="q">Search reference, event or status</label><input id="q" name="q" value="{{ request('q') }}" class="input" maxlength="100"></div>
            <div class="form-group"><label for="channel">Channel</label><select id="channel" name="channel" class="select"><option value="">All channels</option><option value="email" @selected(request('channel') === 'email')>Email</option><option value="sms" @selected(request('channel') === 'sms')>SMS</option></select></div>
            <x-date-range-fields />
            <div class="flex flex-wrap gap-2"><button type="submit" class="button button-dark">Apply filters</button><a href="{{ route('notifications.index') }}" class="button button-secondary">Reset</a></div>
        </div>
    </form>
    <div class="panel table-panel"><table class="data-table"><thead><tr><th>Booking / event</th><th>Channel</th><th>Status</th><th>Attempts</th><th>Recorded at</th><th>Actions</th></tr></thead><tbody>
        @forelse($deliveries as $delivery)
            <tr>
                <td><span class="list-title">{{ $delivery->booking?->reference ?? 'Unavailable booking' }}</span><div class="list-meta">{{ ucfirst(str_replace('_', ' ', $delivery->event)) }}</div></td>
                <td>{{ strtoupper($delivery->channel) }}</td>
                <td><x-status-badge :status="$delivery->status" :label="ucfirst(str_replace('_', ' ', $delivery->status))" />@if($delivery->error)<p class="mt-2 max-w-sm text-xs text-red-700">{{ $delivery->error }}</p>@endif</td>
                <td>{{ $delivery->attempts }}</td><td class="table-date">{{ $delivery->created_at->format('M d, Y H:i') }}</td>
                <td><div class="record-actions">
                    @if(in_array($delivery->status, ['failed', 'not_configured'], true))
                        <form method="POST" action="{{ url('/api/v1/notifications/'.$delivery->id.'/retry') }}" data-notification-action onsubmit="return confirm('Queue another delivery attempt for this booking notification?')">@csrf<button type="submit" class="record-action record-action-warning">Retry notification</button></form>
                    @endif
                    @if($delivery->channel === 'sms' && $delivery->provider_reference && $smsConfigured)
                        <form method="POST" action="{{ url('/api/v1/notifications/'.$delivery->id.'/refresh') }}" data-notification-action>@csrf<button type="submit" class="record-action">Check provider status</button></form>
                    @endif
                    @if($delivery->status === 'outcome_unknown')<span class="text-xs text-slate-500">Provider review required</span>@endif
                </div></td>
            </tr>
        @empty
            <tr><td colspan="6" class="py-8 text-center text-slate-500">No notification records match your filters.</td></tr>
        @endforelse
    </tbody></table></div>
    <div class="mt-5">{{ $deliveries->links() }}</div>
</div>
@endsection
