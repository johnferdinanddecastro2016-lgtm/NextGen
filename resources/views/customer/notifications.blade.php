@extends('layouts.app')

@section('title', 'My Notifications')

@section('content')
<div class="page-wrap customer-notifications">
    <div class="welcome-row"><div><div class="eyebrow">Your booking updates</div><h1 class="page-title">Notifications</h1><p class="welcome-subtitle">Booking confirmations and payment reminders, all in one place.</p></div></div>
    <div class="customer-notification-list">
        @forelse ($notifications as $notification)
            @php
                $booking = $notification->booking;
                $balance = $booking ? max(0, round((float) $booking->total_amount - (float) $booking->paid_amount, 2)) : 0;
                $paidInFull = $booking && (float) $booking->paid_amount > 0 && $balance <= 0;
                $customerStatus = $booking?->customerStatus();
                $notificationTitle = $paidInFull ? 'Payment verified — Paid' : ($customerStatus === 'to-pay' ? 'Booking approved — To Pay' : $notification->title);
                $notificationMessage = $paidInFull
                    ? 'Your payment has been verified. Your reservation is fully paid. No further payment is required.'
                    : ($customerStatus === 'to-pay' ? 'The resort approved your booking. Please pay using your selected payment method. Your status becomes Confirmed after payment verification.' : $notification->message);
                $statusLabel = $paidInFull ? 'Paid' : ($customerStatus === 'to-pay' ? 'To Pay' : ucfirst($customerStatus ?? ''));
                $canPay = $booking && in_array($booking->status, ['pending', 'confirmed', 'checked-in'], true) && in_array($booking->payment_method, ['gcash', 'bank_transfer'], true) && $balance > 0 && (float) $booking->pending_amount <= 0;
            @endphp
            <article class="panel customer-notification-card {{ $notification->is_read ? '' : 'is-unread' }}">
                <span class="customer-notification-icon"><x-icon name="bell" /></span>
                <div class="customer-notification-content"><div class="customer-notification-heading"><h2>{{ $notificationTitle }}</h2>@unless($notification->is_read)<span class="badge">New</span>@endunless</div><p>{{ $notificationMessage }}</p><time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->format('M d, Y · h:i A') }}</time>
                    @if ($booking)
                        <div class="customer-notification-booking"><strong>{{ $booking->reference }}</strong><span>{{ $statusLabel }} · Balance: &#8369;{{ number_format($balance, 2) }}</span></div>
                        @if (!$paidInFull && (float) $booking->pending_amount > 0)<p class="customer-payment-waiting">Payment is awaiting verification. Your balance updates after confirmation.</p>@endif
                    @endif
                    <form action="{{ route('customer.notifications.read', $notification) }}" method="POST" class="customer-notification-action">@csrf @method('PATCH')<button class="button {{ $canPay ? 'button-dark' : 'button-secondary' }}" type="submit">{{ $canPay ? 'Pay now' : ($booking ? 'View booking' : 'Mark as read') }}</button></form>
                </div>
            </article>
        @empty
            <section class="panel empty-state"><div class="empty-icon"><x-icon name="bell" /></div><h2>No notifications yet</h2><p>When your booking is confirmed, your update will appear here.</p><a href="{{ route('my-booking') }}" class="button button-secondary">My bookings</a></section>
        @endforelse
    </div>
    <div class="mt-5">{{ $notifications->links() }}</div>
</div>
@endsection
