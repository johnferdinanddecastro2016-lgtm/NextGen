@extends('layouts.app')
@section('title', 'Find your reservation')
@section('content')
<div class="page-wrap" style="max-width:900px;margin:auto;">
    <div class="welcome-row"><div><div class="eyebrow">Guest reservation access</div><h1 class="page-title">Find your reservation</h1><p class="welcome-subtitle">Use the booking reference and contact number registered by resort staff.</p></div></div>
    @if(isset($notice))<p class="flash-message success" role="status">{{ $notice }}</p>@endif
    @if($errors->any())<div class="flash-message error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <form action="{{ route('customer.reservation.lookup') }}" method="POST" class="panel form-grid mb-6">@csrf<div class="form-group"><label for="reference">Booking reference</label><input id="reference" name="reference" value="{{ old('reference', request('reference')) }}" required maxlength="40" class="input" autocomplete="off"></div><div class="form-group"><label for="phone">Registered contact number</label><input id="phone" name="phone" type="tel" value="{{ old('phone', request('phone')) }}" required maxlength="40" class="input" autocomplete="off"></div><button class="button button-dark">Find booking</button></form>
    @if($booking)
        <section class="panel"><div class="panel-heading"><div><h2 class="panel-title">{{ $booking->reference }}</h2><p class="list-meta">{{ $booking->resource->name }}</p></div><x-status-badge :status="$booking->customerStatus()" /></div><p>Stay: {{ $booking->check_in->format('M d, Y') }} to {{ $booking->check_out->format('M d, Y') }}</p><p class="mt-3">Total: &#8369;{{ number_format($booking->total_amount, 2) }}</p>
            @if(in_array($booking->status, ['pending', 'confirmed'], true))
                <form action="{{ route('customer.reservation.change') }}" method="POST" class="mt-6 border-t border-slate-200 pt-5">@csrf<input type="hidden" name="reference" value="{{ $booking->reference }}"><input type="hidden" name="phone" value="{{ $booking->guest_phone }}"><input type="hidden" name="action" value="reschedule"><h3 class="panel-title">Reschedule booking</h3><div class="form-grid mt-4"><div class="form-group"><label for="new-in">New check-in</label><input id="new-in" type="date" name="check_in" required min="{{ today()->toDateString() }}" class="input"></div><div class="form-group"><label for="new-out">New check-out</label><input id="new-out" type="date" name="check_out" required min="{{ today()->toDateString() }}" class="input"></div></div><button class="button button-secondary mt-4">Request new dates</button><p class="mt-3 text-xs text-slate-500">Changes are subject to the resort notice period, availability, and revised rate.</p></form>
                <form action="{{ route('customer.reservation.change') }}" method="POST" class="mt-5" onsubmit="return confirm('Cancel this reservation? Contact the resort about any payments already made.');">@csrf<input type="hidden" name="reference" value="{{ $booking->reference }}"><input type="hidden" name="phone" value="{{ $booking->guest_phone }}"><input type="hidden" name="action" value="cancel"><button class="button button-danger-soft">Cancel booking</button></form>
            @endif
        </section>
    @endif
</div>
@endsection
