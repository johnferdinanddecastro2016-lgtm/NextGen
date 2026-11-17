@props(['status', 'label' => null])

@php
    $tone = match (strtolower($status)) {
        'confirmed', 'completed', 'checked-in', 'paid', 'available', 'active' => 'success',
        'pending', 'to-pay', 'booked', 'maintenance' => 'warning',
        'cancelled', 'failed', 'inactive', 'archived', 'rejected' => 'danger',
        'refunded' => 'purple',
        'checked-out' => 'neutral',
        default => '',
    };
@endphp

<span {{ $attributes->merge(['class' => 'status-pill '.$tone]) }} data-status="{{ $status }}">{{ $label ?? ($status === 'to-pay' ? 'To Pay' : $status) }}</span>
