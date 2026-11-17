@extends('layouts.app')

@section('title', ($isCustomer ?? false) ? 'My Payments' : 'Payments')

@section('content')
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">{{ ($isCustomer ?? false) ? 'Your transactions' : 'Financial records' }}</div>
            <h1 class="page-title">{{ ($isCustomer ?? false) ? 'My Payments' : 'Payments' }}</h1>
            <div class="welcome-subtitle">{{ ($isCustomer ?? false) ? 'View payments recorded for your reservations.' : 'Track payment records and their booking details.' }}</div>
        </div>
    </div>

    <div class="panel table-panel">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Guest / Booking</th>
                    <th>Resource</th>
                    <th>Method</th>
                    <th class="money-cell">Amount</th>
                    <th>Status</th>
                    <th>Date</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                @forelse($payments as $payment)
                    <tr>
                        <td>
                            <div class="list-title">{{ $payment->booking->guest_name ?? 'N/A' }}</div>
                            @if($payment->booking)
                                <div class="list-meta">Booking #{{ $payment->booking->id }}</div>
                            @endif
                        </td>
                        <td>{{ $payment->booking->resource->name ?? 'N/A' }}</td>
                        <td>{{ ['cash' => 'Cash', 'gcash' => 'GCash', 'bank_transfer' => 'Bank Transfer', 'card' => 'Card'][$payment->method] ?? ucfirst($payment->method) }}
                            @if ($payment->reference)<div class="list-meta">Ref: {{ $payment->reference }}</div>@endif
                        </td>
                        <td class="money-cell">₱{{ number_format($payment->amount, 2) }}</td>
                        <td>
                            <x-status-badge :status="$payment->status" :label="['paid' => 'Verified', 'pending' => 'Awaiting verification', 'failed' => 'Rejected', 'refunded' => 'Refunded'][$payment->status] ?? ucfirst($payment->status)" />
                            @if ($payment->review_notes)<div class="list-meta">{{ $payment->review_notes }}</div>@endif
                        </td>
                        <td class="table-date">{{ $payment->created_at->format('M d, Y') }}</td>
                        <td><div class="flex flex-col gap-2">
                            @if ($payment->booking)<a class="record-action" href="{{ route('bookings.show', $payment->booking) }}">{{ !($isCustomer ?? false) && $payment->status === 'pending' ? 'Review payment' : 'View reservation' }}</a>@endif
                            @if ($payment->receipt_path)<a class="record-action record-action-neutral" href="{{ route('payments.receipt', ['payment' => $payment, 'preview' => 1]) }}" target="_blank" rel="noopener">View payment receipt</a><a class="record-action record-action-neutral" href="{{ route('payments.receipt', $payment) }}">Download receipt</a>@endif
                            @if (auth()->user()->isOwner() && $payment->status === 'paid' && !$payment->provider_session_id)
                                <details class="mt-2"><summary class="cursor-pointer text-xs font-semibold text-red-700">Record full refund</summary>
                                    <form method="POST" action="{{ route('payments.refund', $payment) }}" class="mt-3 grid gap-3">@csrf
                                        <p class="text-xs text-slate-600">Use only after returning the full payment amount. This records the refund; it does not send money.</p>
                                        <label class="text-xs">Refund reference<input name="refund_reference" required maxlength="120" class="input"></label>
                                        <label class="text-xs">Reason / confirmation<textarea name="review_notes" required maxlength="2000" class="textarea"></textarea></label>
                                        <label class="text-xs">Your password<input name="current_password" type="password" required autocomplete="current-password" class="input"></label>
                                        <button class="button button-danger-soft">Record completed refund</button>
                                    </form>
                                </details>
                            @endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align:center;padding:22px;color:#77847a;">No payment records found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="margin-top:16px;">{{ $payments->withQueryString()->links() }}</div>
</div>
@endsection
