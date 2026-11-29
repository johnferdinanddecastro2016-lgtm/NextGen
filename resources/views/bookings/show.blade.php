@extends('layouts.app')

@section('title', 'Reservation Details')

@section('content')
@php
    $isCustomer = auth()->user()->isUser();
    $paymentLabels = ['cash' => 'Cash', 'gcash' => 'GCash', 'bank_transfer' => 'Bank Transfer', 'card' => 'Card'];
    $activeReservation = in_array($booking->status, ['pending', 'confirmed'], true);
    $paymentEligible = in_array($booking->status, ['confirmed', 'checked-in'], true);
    $recordMethod = in_array($booking->payment_method, ['cash', 'gcash', 'bank_transfer', 'card'], true) ? $booking->payment_method : 'cash';
@endphp
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">Reservation #{{ $booking->id }}</div>
            <h1 class="page-title">Your reservation details</h1>
            <div class="welcome-subtitle">Review your stay, track your balance, and manage payments in one place.</div>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route($isCustomer ? 'my-booking' : 'bookings.index') }}" class="button button-secondary">Back to bookings</a>
            @unless ($isCustomer)<a href="{{ route('bookings.edit', $booking) }}" class="button button-warning"><x-icon name="edit" /> Manage reservation</a>@endunless
            @if (!$isCustomer && $booking->status === 'pending')
                <form action="{{ route('bookings.update', $booking) }}" method="POST">@csrf @method('PUT')<input type="hidden" name="status" value="confirmed"><button class="button button-success">Confirm booking</button></form>
            @endif
        </div>
    </div>
    <section class="panel" role="status">
        <h2 class="panel-title">Booking notifications</h2>
        <p>{{ $booking->guest_email }}</p>
        @if (!$isCustomer && (in_array(config('mail.default'), ['log', 'array'], true) || !filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL) || (config('mail.default') === 'smtp' && (blank(config('mail.mailers.smtp.username')) || blank(config('mail.mailers.smtp.password'))))))
            <p role="alert">Email setup is incomplete. Ask the resort owner to configure the sender email and mail credentials so booking notifications can be delivered.</p>
        @endif
        <p>{{ $booking->status === 'pending' ? 'Awaiting staff confirmation. Payment instructions will be emailed after confirmation.' : 'Booking status notifications are emailed to the customer. For GCash or bank transfer, follow the payment instructions in the confirmation email.' }}</p>
    </section>
    @if ($isCustomer && $paymentEligible && in_array($booking->payment_method, ['gcash', 'bank_transfer'], true) && $balance > 0)
        <section class="customer-payment-reminder" role="status"><div><strong>{{ $pendingAmount > 0 ? 'Payment awaiting verification' : 'Remaining balance due' }}</strong><p>{{ $pendingAmount > 0 ? 'Your payment proof has been received. Please wait for verification.' : 'Please pay using '.$paymentLabels[$booking->payment_method].'. Open the payment section below for instructions.' }}</p></div>@if($pendingAmount <= 0)<a href="#booking-payment" class="button button-dark">Pay now</a>@endif</section>
    @endif
    <div class="grid grid-cols-2 gap-3 pb-5 xl:grid-cols-4">
        @foreach (['Reservation total' => $booking->total_amount, 'Verified payments' => $paidAmount, 'Awaiting verification' => $pendingAmount, 'Remaining balance' => $balance] as $label => $amount)
            <div class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="text-[10px] font-bold tracking-wide text-slate-500 uppercase">{{ $label }}</p>
                <p class="mt-2 text-xl font-bold {{ $label === 'Remaining balance' ? 'text-blue-700' : 'text-slate-800' }}">&#8369;{{ number_format($amount, 2) }}</p>
            </div>
        @endforeach
    </div>
    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1.4fr)_minmax(300px,1fr)]">
        <div class="flex min-w-0 flex-col gap-5">
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="flex flex-col sm:flex-row">
                    @if ($booking->resource->image)
                        <img src="{{ Storage::disk('public')->url($booking->resource->image) }}" alt="{{ $booking->resource->name }}" class="h-44 w-full object-cover sm:h-auto sm:w-40">
                    @endif
                    <div class="flex-1 p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div><p class="text-[10px] font-bold tracking-wide text-blue-600 uppercase">{{ $booking->resource->type }}</p><h2 class="mt-1 text-lg font-bold text-slate-800">{{ $booking->resource->name }}</h2></div>
                            <x-status-badge :status="$isCustomer ? $booking->customerStatus($paidAmount) : $booking->status" :label="$isCustomer && $booking->customerStatus($paidAmount) === 'to-pay' ? 'To Pay' : ucfirst($booking->status)" />
                        </div>
                        <dl class="mt-5 grid grid-cols-2 gap-4 text-xs">
                            <div><dt class="text-slate-500">Check-in</dt><dd class="mt-1 font-bold">{{ $booking->check_in->format('M d, Y') }}</dd></div>
                            <div><dt class="text-slate-500">Check-out</dt><dd class="mt-1 font-bold">{{ $booking->check_out->format('M d, Y') }}</dd></div>
                            <div><dt class="text-slate-500">Guest capacity</dt><dd class="mt-1 font-bold">{{ $booking->resource->capacity === null ? 'No limit' : 'Up to '.$booking->resource->capacity.' guests' }}</dd></div>
                            @if ($booking->resource->type === 'Cottage')
                                <div><dt class="text-slate-500">Cottages reserved</dt><dd class="mt-1 font-bold">{{ $booking->units }}</dd></div>
                            @endif
                            <div><dt class="text-slate-500">Payment preference</dt><dd class="mt-1 font-bold">{{ $paymentLabels[$booking->payment_method] ?? 'Not selected' }}</dd></div>
                        </dl>
                    </div>
                </div>
            </section>
            <section class="panel">
                <div class="panel-heading"><div><div class="panel-overline">Guest information</div><h2 class="panel-title">{{ $booking->guest_name }}</h2></div><x-icon name="user" /></div>
                <dl class="grid gap-4 text-xs sm:grid-cols-2">
                    <div><dt class="text-slate-500">Email address</dt><dd class="mt-1 break-all font-semibold">{{ $booking->guest_email }}</dd></div>
                    <div><dt class="text-slate-500">Contact number</dt><dd class="mt-1 font-semibold">{{ $booking->guest_phone ?: 'Not provided' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-slate-500">Address</dt><dd class="mt-1 font-semibold">{{ $booking->guest_address ?: 'Not provided' }}</dd></div>
                    @if ($booking->notes)<div class="sm:col-span-2"><dt class="text-slate-500">Special requests</dt><dd class="mt-1 whitespace-pre-line text-slate-700">{{ $booking->notes }}</dd></div>@endif
                    @if ($booking->cancellation_reason)<div class="sm:col-span-2"><dt class="text-slate-500">Cancellation reason</dt><dd class="mt-1 whitespace-pre-line text-slate-700">{{ $booking->cancellation_reason }}</dd></div>@endif
                </dl>
            </section>
            <section class="panel">
                <div class="panel-heading"><div><div class="panel-overline">Transactions</div><h2 class="panel-title">Payment history</h2></div><span class="panel-badge">{{ $booking->payments->count() }} records</span></div>
                <div class="flex flex-col divide-y divide-slate-100">
                    @forelse ($booking->payments->sortByDesc('created_at') as $payment)
                        <div class="py-4 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap justify-between gap-3">
                                <div><p class="text-sm font-bold">{{ $paymentLabels[$payment->method] ?? ucfirst($payment->method) }} <span class="font-normal text-slate-500">/ #{{ $payment->id }}</span></p><p class="mt-1 text-[11px] text-slate-500">{{ $payment->created_at->format('M d, Y h:i A') }}</p></div>
                                <div class="text-right"><p class="text-sm font-bold">&#8369;{{ number_format($payment->amount, 2) }}</p><x-status-badge :status="$payment->status" :label="['paid' => 'Verified', 'pending' => 'Awaiting verification', 'failed' => 'Rejected', 'refunded' => 'Refunded'][$payment->status] ?? ucfirst($payment->status)" /></div>
                            </div>
                            @if ($payment->reference)<p class="mt-2 text-xs break-all text-slate-500">Reference: {{ $payment->reference }}</p>@endif
                            @if ($payment->review_notes)<p class="mt-2 rounded-md bg-slate-50 p-2 text-xs text-slate-600">Resort note: {{ $payment->review_notes }}</p>@endif
                            @if ($payment->receipt_path)
                                <div class="payment-proof-preview">
                                    <p>Uploaded payment receipt</p>
                                    @if (in_array(strtolower(pathinfo($payment->receipt_path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true))
                                        <a href="{{ route('payments.receipt', ['payment' => $payment, 'preview' => 1]) }}" target="_blank" rel="noopener" aria-label="Open full-size payment receipt"><img src="{{ route('payments.receipt', ['payment' => $payment, 'preview' => 1]) }}" alt="Uploaded payment receipt for payment #{{ $payment->id }}" loading="lazy"></a>
                                    @else
                                        <p class="text-xs text-slate-500">PDF payment receipt attached.</p>
                                    @endif
                                    <div><a href="{{ route('payments.receipt', ['payment' => $payment, 'preview' => 1]) }}" target="_blank" rel="noopener">Open full receipt</a><a href="{{ route('payments.receipt', $payment) }}">Download receipt</a></div>
                                </div>
                            @endif
                            @if ($isCustomer && $payment->status === 'pending' && $payment->checkout_url)
                                <a href="{{ $payment->checkout_url }}" class="button button-primary mt-3">Continue secure checkout</a>
                                <p class="mt-2 text-[11px] text-slate-500">Payment will show as paid after the provider confirms it to the resort.</p>
                            @elseif (!$isCustomer && $payment->status === 'pending' && !$payment->provider_session_id)
                                <div class="mt-3 flex flex-col gap-3 rounded-lg border border-blue-100 bg-blue-50 p-3">
                                    <form action="{{ route('payments.review', $payment) }}" method="POST" onsubmit="return confirm('Have you verified that the resort received this payment?')">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="status" value="paid">
                                        <button class="button button-success" type="submit"><x-icon name="check" /> Verify payment</button>
                                    </form>
                                    <form action="{{ route('payments.review', $payment) }}" method="POST" class="flex flex-wrap gap-2">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="status" value="failed">
                                        <label class="sr-only" for="review-{{ $payment->id }}">Reason for rejection</label>
                                        <input id="review-{{ $payment->id }}" name="review_notes" required maxlength="2000" class="input min-w-0 flex-1" placeholder="Reason for rejection">
                                        <button class="button button-danger-soft" type="submit"><x-icon name="close" /> Reject</button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="rounded-lg bg-slate-50 p-5 text-center"><p class="text-sm font-semibold text-slate-700">No payments yet</p><p class="mt-1 text-xs text-slate-500">Submitted transfers and verified payments will appear here.</p></div>
                    @endforelse
                </div>
            </section>
            @if ($isCustomer && $activeReservation && $booking->check_in->isFuture())
                <section class="panel">
                    <div class="panel-heading"><div><div class="panel-overline">Plans changed?</div><h2 class="panel-title">Manage your stay</h2></div></div>
                    <form action="{{ route('bookings.reschedule', $booking) }}" method="POST" class="flex flex-col gap-3">
                        @csrf
                        <div class="form-grid">
                            <div class="form-group"><label for="new-check-in">New check-in</label><input id="new-check-in" type="date" name="check_in" required min="{{ today()->toDateString() }}" value="{{ $booking->check_in->toDateString() }}" class="input"></div>
                            <div class="form-group"><label for="new-check-out">New check-out</label><input id="new-check-out" type="date" name="check_out" required min="{{ today()->toDateString() }}" value="{{ $booking->check_out->toDateString() }}" class="input"></div>
                        </div>
                        <button class="button button-warning self-start" type="submit"><x-icon name="calendar" /> Request new dates</button>
                    </form>
                    <form action="{{ route('bookings.cancel', $booking) }}" method="POST" class="mt-4 border-t border-slate-100 pt-4" onsubmit="return confirm('Cancel this reservation? Contact the resort regarding any payments already made.')">@csrf<button type="submit" class="text-xs font-bold text-red-700">Cancel reservation</button></form>
                </section>
            @endif
        </div>
        <aside id="booking-payment" class="panel xl:sticky xl:top-24">
            @if ($isCustomer)
                <div class="panel-heading"><div><div class="panel-overline">Payment details</div><h2 class="panel-title">Pay for your reservation</h2></div><x-icon name="payment" /></div>
                <div class="mb-4 rounded-lg border border-blue-100 bg-blue-50 p-4"><p class="text-xs text-slate-500">Payment method selected during booking</p><p class="mt-1 text-sm font-bold text-blue-800">{{ $paymentLabels[$booking->payment_method] ?? 'Not selected' }}</p></div>
                @if (!$paymentEligible)
                    <p class="rounded-lg bg-slate-50 p-4 text-sm text-slate-600">Payments are closed for this {{ $booking->status }} reservation.</p>
                @elseif ($balance <= 0)
                    <p class="rounded-lg bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">Your reservation is fully paid. Thank you!</p>
                @elseif ($pendingAmount > 0)
                    <p class="rounded-lg bg-amber-50 p-4 text-sm leading-6 text-amber-800">Your payment is awaiting verification. Your balance will update once the resort confirms receipt.</p>
                @elseif ($booking->payment_method === 'cash')
                    <p class="rounded-lg bg-slate-50 p-4 text-sm leading-6 text-slate-600">Please pay cash at the resort front desk. Staff will record your payment after receiving it.</p>
                @elseif ($booking->payment_method === 'card')
                    <p class="rounded-lg bg-slate-50 p-4 text-sm leading-6 text-slate-600">Please pay through the resort card terminal. Staff will verify the terminal transaction and record your payment. Do not send card numbers or CVV through this system.</p>
                @elseif (!in_array($booking->payment_method, ['gcash', 'bank_transfer'], true))
                    <p class="rounded-lg bg-amber-50 p-4 text-sm text-amber-800">No payment method was saved for this reservation. Please contact the resort.</p>
                @else
                    <form action="{{ route('payments.submit', $booking) }}" method="POST" enctype="multipart/form-data" data-customer-payment data-gateway-enabled="{{ $gatewayEnabled ? '1' : '0' }}" class="flex flex-col gap-4">
                        @csrf
                        @php($selectedAccount = $paymentAccounts[$booking->payment_method] ?? [])
                        @php($accountReady = $gatewayEnabled || filled($selectedAccount['number'] ?? null) && filled($selectedAccount['account_name'] ?? null))
                        <input type="hidden" name="method" value="{{ $booking->payment_method }}" data-ready="{{ $accountReady ? '1' : '0' }}">
                        @error('method')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                        @foreach ([$booking->payment_method] as $method)
                            <div data-payment-account="{{ $method }}" class="rounded-lg border border-blue-100 bg-blue-50 p-3 text-xs leading-6">
                                @php($account = $paymentAccounts[$method] ?? [])
                                @if ($gatewayEnabled)
                                    <p class="font-bold text-blue-800">{{ $method === 'gcash' ? 'GCash secure checkout' : 'QR Ph bank checkout' }}</p>
                                    <p class="text-slate-600">{{ $method === 'gcash' ? 'Continue to PayMongo’s secure checkout, select GCash, and authorize payment in the GCash app. The resort never asks for your GCash MPIN or password.' : 'Continue to PayMongo’s secure checkout and scan the QR Ph code with a supported bank or wallet app. Your transfer is verified automatically by the provider.' }}</p>
                                @elseif (filled($account['number'] ?? null) && filled($account['account_name'] ?? null))
                                    <p class="font-bold text-blue-800">Transfer to this resort account</p>
                                    @if ($method === 'bank_transfer')<p>{{ $account['bank_name'] }}</p>@endif
                                    <p class="font-semibold break-all">{{ $account['account_name'] }}</p>
                                    <p class="font-bold tracking-wide">{{ $account['number'] }}</p>
                                    @if (filled($account['qr_path'] ?? null))
                                        <a href="{{ Storage::disk('public')->url($account['qr_path']) }}" target="_blank" rel="noopener" data-payment-preview aria-haspopup="dialog" aria-controls="payment-qr-dialog" class="payment-qr-thumbnail"><img src="{{ Storage::disk('public')->url($account['qr_path']) }}" alt="Resort {{ $paymentLabels[$method] }} QR code — tap to enlarge" class="mt-3 h-52 w-52 rounded-lg border border-blue-200 bg-white object-contain p-2"></a>
                                        <p class="mt-2 text-xs font-semibold text-blue-700">Tap the {{ $paymentLabels[$method] }} QR picture to enlarge.</p>
                                    @endif
                                    <p class="mt-2 text-slate-600">After transferring, submit the reference number and receipt below. The resort will verify your payment.</p>
                                @else
                                    <p class="font-semibold text-amber-800">{{ $paymentLabels[$method] }} details have not been configured yet. Please contact the resort for the verified account details before sending money.</p>
                                @endif
                            </div>
                        @endforeach
                        <div data-transfer-fields class="flex flex-col gap-4">
                            <div class="form-group"><label for="customer-amount">Full payment amount (PHP)</label><input id="customer-amount" data-payment-amount name="amount" type="number" min="{{ number_format($availableToSubmit, 2, '.', '') }}" max="{{ number_format($availableToSubmit, 2, '.', '') }}" step="0.01" value="{{ number_format($availableToSubmit, 2, '.', '') }}" readonly required aria-describedby="full-payment-help" class="input"><p id="full-payment-help" class="text-[11px] text-slate-500">Pay the exact remaining balance of &#8369;{{ number_format($availableToSubmit, 2) }}. GCash and bank transfer require full payment.</p>@error('amount')<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div>
                            @unless ($gatewayEnabled)
                                <div data-manual-payment-fields class="flex flex-col gap-4">
                                    <div class="form-group"><label for="reference">Transfer reference number</label><input id="reference" name="reference" type="text" inputmode="numeric" pattern="[0-9]+" data-digits-only maxlength="120" value="{{ old('reference') }}" class="input" placeholder="Reference from your transfer receipt">@error('reference')<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div>
                                    <div class="form-group"><label for="receipt">Upload receipt</label><input id="receipt" name="receipt" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="input"><p class="text-[11px] text-slate-500">JPG, PNG, WebP, or PDF, up to 5 MB. Visible only to you and authorized resort staff.</p>@error('receipt')<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div>
                                </div>
                            @endunless
                        </div>
                        <button data-payment-submit type="submit" class="button button-dark w-full disabled:cursor-not-allowed disabled:opacity-50">Save payment choice</button>
                        <p class="text-[11px] leading-5 text-slate-500">{{ $gatewayEnabled ? 'Your payment is verified by a signed provider notification. Returning from checkout alone does not mark it paid.' : 'Manual transfer submissions remain pending until the resort verifies the receipt.' }}</p>
                    </form>
                @endif
            @else
                <div class="panel-heading"><div><div class="panel-overline">Resort staff</div><h2 class="panel-title">Record a received payment</h2></div></div>
                @if ($balance > 0 && $paymentEligible && $pendingAmount <= 0)
                    <form action="{{ route('payments.store') }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-4">
                        @csrf<input type="hidden" name="booking_id" value="{{ $booking->id }}">
                        <div class="form-group"><label for="staff-amount">Amount (PHP)</label><input id="staff-amount" type="number" name="amount" min="0.01" max="{{ $balance }}" step="0.01" required value="{{ old('amount', $balance) }}" class="input"></div>
                        <div class="form-group"><label for="staff-method">Payment method received</label><select id="staff-method" name="method" required class="input">@foreach (['cash', 'gcash', 'bank_transfer', 'card'] as $method)<option value="{{ $method }}" @selected(old('method', $recordMethod) === $method)>{{ $paymentLabels[$method] }}</option>@endforeach</select></div>
                        <p class="rounded-lg bg-blue-50 p-3 text-xs text-blue-800">Record only cash already received or transfers verified in the resort account. Advance and balance payments may use different methods.</p>
                        <div class="form-group"><label for="staff-reference">Transaction reference (required for GCash, bank, or card)</label><input id="staff-reference" type="text" name="reference" maxlength="120" value="{{ old('reference') }}" class="input"></div>
                        <div class="form-group"><label for="staff-receipt">Payment receipt (optional)</label><input id="staff-receipt" name="receipt" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="input"><p class="text-xs text-slate-500">Up to 5 MB. For card payments, verify the terminal receipt; never enter card numbers or CVV.</p></div><div class="form-group"><label for="staff-notes">Notes</label><textarea id="staff-notes" name="notes" rows="2" class="textarea">{{ old('notes') }}</textarea></div>
                        <button type="submit" class="button button-success"><x-icon name="check" /> Record payment</button>
                    </form>
                @else<p class="text-sm text-slate-500">{{ $balance <= 0 ? 'This reservation is fully paid.' : ($pendingAmount > 0 ? 'Resolve the submitted transfer before recording cash.' : ($booking->status === 'pending' ? 'Confirm the booking first to send payment instructions.' : 'Payments are closed for this reservation.')) }}</p>@endif
            @endif
        </aside>
    </div>
</div>
@if ($isCustomer && in_array($booking->payment_method, ['gcash', 'bank_transfer'], true) && !$gatewayEnabled && filled($paymentAccounts[$booking->payment_method]['qr_path'] ?? null))
    <dialog id="payment-qr-dialog" class="payment-qr-preview" aria-labelledby="payment-qr-title">
        <div class="payment-qr-preview-heading"><h2 id="payment-qr-title">{{ $paymentLabels[$booking->payment_method] }} payment QR</h2><button type="button" data-payment-preview-close aria-label="Close payment QR preview">&times;</button></div>
        <img src="{{ Storage::disk('public')->url($paymentAccounts[$booking->payment_method]['qr_path']) }}" alt="Resort {{ $paymentLabels[$booking->payment_method] }} payment QR code" class="payment-qr-full-image">
        <p class="payment-qr-account">{{ $paymentAccounts[$booking->payment_method]['account_name'] }}<br><strong>{{ $paymentAccounts[$booking->payment_method]['number'] }}</strong></p>
    </dialog>
@endif
@endsection
