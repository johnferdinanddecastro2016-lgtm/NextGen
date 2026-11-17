@extends('layouts.app')

@section('title', $isCustomer ? 'My Booking' : 'Bookings')

@section('content')
@php
    $paymentLabels = ['cash' => 'Cash', 'gcash' => 'GCash', 'bank_transfer' => 'Bank Transfer', 'card' => 'Card'];
@endphp
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">{{ $isCustomer ? 'Your reservations' : 'Reservation management' }}</div>
            <h1 class="page-title">{{ $isCustomer ? 'My Booking' : 'Bookings' }}</h1>
            <div class="welcome-subtitle">{{ $isCustomer ? 'View the status and details of your reservations.' : 'Review guest reservations and booking status.' }}</div>
        </div>
        @if(!$isCustomer)
            <a href="{{ route('bookings.create') }}" class="button button-dark"><x-icon name="plus" /> New reservation</a>
        @endif
    </div>

    <form method="GET" class="panel filter-panel" style="margin-bottom:20px;">
        <div class="form-grid">
            <div class="form-group">
                <label for="q">Search</label>
                <input id="q" type="text" name="q" value="{{ request('q') }}" class="input" placeholder="Search guest name or email">
            </div>
            <div class="form-group">
                <label for="status">Status</label>
                <select id="status" name="status" class="select">
                    <option value="">All statuses</option>
                    @foreach($isCustomer ? ['pending', 'to-pay', 'confirmed', 'checked-in', 'checked-out', 'completed', 'cancelled'] : ['pending', 'confirmed', 'checked-in', 'checked-out', 'completed', 'cancelled'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status === 'to-pay' ? 'To Pay' : ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" style="justify-content:flex-end;">
                <button type="submit" class="button button-secondary" style="margin-top:17px;">Filter</button>
            </div>
        </div>
    </form>

    <div class="panel table-panel">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Guest</th>
                    <th>Resource</th>
                    <th>Dates</th>
                    <th>Status</th>
                    <th class="money-cell">Amount</th>
                    <th>Payment</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($bookings as $booking)
                    <tr>
                        <td>
                            <div class="list-title">{{ $booking->guest_name }}</div>
                            <div class="list-meta">{{ $booking->guest_email }}</div>
                        </td>
                        <td>{{ $booking->resource->name ?? 'Unknown' }}
                            @if ($booking->resource?->type === 'Cottage')
                                <div class="list-meta">{{ $booking->units }} {{ $booking->units === 1 ? 'cottage' : 'cottages' }}</div>
                            @endif
                        </td>
                        <td class="table-date">{{ $booking->check_in->format('M d, Y') }} – {{ $booking->check_out->format('M d, Y') }}</td>
                        <td>
                            <x-status-badge :status="$isCustomer ? $booking->customerStatus() : $booking->status" />
                        </td>
                        <td class="money-cell">₱{{ number_format($booking->total_amount, 2) }}</td>
                        <td>
                            {{ $paymentLabels[$booking->payment_method ?? $booking->latestPayment?->method ?? ''] ?? 'Not selected' }}
                            @if ((float) $booking->pending_payment_amount > 0)
                                <div class="list-meta">Awaiting verification</div>
                            @elseif ((float) $booking->total_amount > 0 && (float) $booking->paid_amount >= (float) $booking->total_amount)
                                <div class="list-meta">Paid</div>
                            @elseif ((float) $booking->paid_amount > 0)
                                <div class="list-meta">Partially paid</div>
                            @else
                                <div class="list-meta">Unpaid</div>
                            @endif
                        </td>
                        <td>
                            <div class="record-actions">
                                @if($isCustomer)
                                    <a href="{{ route('bookings.show', $booking) }}" class="record-action">View</a>
                                @else
                                    <a href="{{ route('bookings.show', $booking) }}" class="record-action">View details</a>
                                    @if($booking->status === 'pending')
                                        <form action="{{ route('bookings.update', $booking) }}" method="POST">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="status" value="confirmed">
                                            <button type="submit" class="record-action record-action-success"><x-icon name="check" /> Confirm</button>
                                        </form>
                                    @endif
                                    @if(in_array($booking->status, ['confirmed', 'checked-in'], true) && (float) $booking->paid_amount < (float) $booking->total_amount && (float) $booking->pending_payment_amount <= 0)
                                        @php
                                            $recordMethod = in_array($booking->payment_method, ['gcash', 'bank_transfer'], true) ? $booking->payment_method : 'cash';
                                        @endphp
                                        <details class="action-disclosure">
                                            <summary class="record-action record-action-success">Record {{ ['cash' => 'cash', 'gcash' => 'GCash', 'bank_transfer' => 'bank transfer'][$recordMethod] }}</summary>
                                            <form action="{{ route('payments.store') }}" method="POST" class="cancellation-panel">
                                                @csrf
                                                <input type="hidden" name="booking_id" value="{{ $booking->id }}">
                                                <input type="hidden" name="method" value="{{ $recordMethod }}">
                                                <label for="payment-amount-{{ $booking->id }}" class="list-meta">Amount received (PHP)</label>
                                                <input id="payment-amount-{{ $booking->id }}" type="number" name="amount" min="0.01" max="{{ max(0, (float) $booking->total_amount - (float) $booking->paid_amount) }}" step="0.01" value="{{ number_format(max(0, (float) $booking->total_amount - (float) $booking->paid_amount), 2, '.', '') }}" required class="input">
                                                @if ($recordMethod !== 'cash')
                                                    <label for="payment-reference-{{ $booking->id }}" class="list-meta">Verified transfer reference</label>
                                                    <input id="payment-reference-{{ $booking->id }}" type="text" name="reference" maxlength="120" required class="input">
                                                @endif
                                                <button type="submit" class="record-action record-action-success"><x-icon name="check" /> Record verified {{ ['cash' => 'cash', 'gcash' => 'GCash', 'bank_transfer' => 'bank transfer'][$recordMethod] }}</button>
                                            </form>
                                        </details>
                                    @endif
                                    @if(in_array($booking->status, ['pending', 'confirmed'], true))
                                        <details class="action-disclosure">
                                            <summary class="record-action record-action-danger"><x-icon name="close" /> Cancel</summary>
                                            <form action="{{ route('bookings.cancel', $booking) }}" method="POST" class="cancellation-panel">
                                                @csrf
                                                <label for="cancellation_reason_{{ $booking->id }}" class="list-meta">Reason for cancellation</label>
                                                <textarea id="cancellation_reason_{{ $booking->id }}" name="cancellation_reason" rows="2" maxlength="2000" required class="input" placeholder="Enter the reason"></textarea>
                                                @error('cancellation_reason')
                                                    <div class="list-meta" style="color:#b42318;">{{ $message }}</div>
                                                @enderror
                                                <button type="submit" class="record-action record-action-danger"><x-icon name="close" /> Confirm cancellation</button>
                                            </form>
                                        </details>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align:center;padding:22px;color:#77847a;">No bookings found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="margin-top:16px;">{{ $bookings->withQueryString()->links() }}</div>
</div>
@endsection
