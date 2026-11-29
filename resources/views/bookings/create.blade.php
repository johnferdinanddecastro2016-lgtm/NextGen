@extends('layouts.app')

@section('title', ($selfBooking ?? false) ? 'Book now' : 'Create Booking')

@section('content')
@php($selectedRoom = $resources->firstWhere('id', (int) old('resource_id', $selectedResourceId)))
@php($selfBooking = $selfBooking ?? false)
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">Your next getaway</div>
            <h1 class="page-title">Create a booking</h1>
            <div class="welcome-subtitle">Choose your space, set your dates, and let us take care of the rest.</div>
        </div>
        <a href="{{ route($selfBooking ? 'home' : 'resources.index') }}" class="button button-secondary">Back to rooms</a>
    </div>
    <form action="{{ route($selfBooking ? 'customer.book.store' : 'bookings.store') }}" method="POST" data-booking-form data-deposit-percentage="{{ config('resort.deposit_percentage') }}">
        @csrf
        @if(!$selfBooking && $guest)<input type="hidden" name="customer_id" value="{{ $guest->id }}">@endif
        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1.55fr)_minmax(280px,1fr)]">
            <div class="flex min-w-0 flex-col gap-5">
                <section class="panel">
                    <div class="panel-heading">
                        <div><div class="panel-overline">01 / Your stay</div><h2 class="panel-title">Room and dates</h2></div>
                        <span class="panel-badge">Required fields *</span>
                    </div>
                    <div class="form-group">
                        <label for="resource_id">Room or facility *</label>
                        <select id="resource_id" name="resource_id" required class="select">
                            <option value="">Choose a room or facility</option>
                            @foreach ($resources as $resource)
                                <option value="{{ $resource->id }}" data-name="{{ $resource->name }}" data-rate="{{ $resource->rate }}" data-type="{{ $resource->type }}" data-capacity="{{ $resource->capacity ?? 'unlimited' }}" data-quantity="{{ $resource->quantity }}" data-image="{{ $resource->image ? Storage::disk('public')->url($resource->image) : '' }}" @selected((string) old('resource_id', $selectedResourceId) === (string) $resource->id)>{{ $resource->name }} (&#8369;{{ number_format($resource->rate, 2) }})</option>
                            @endforeach
                        </select>
                        @error('resource_id') <p class="text-xs text-red-700" role="alert">{{ $message }}</p> @enderror
                        @if ($resources->isEmpty()) <p class="text-xs text-amber-700">No spaces are available. Please return to rooms and try other dates.</p> @endif
                    </div>
                    <div class="form-grid mt-5">
                        <div class="form-group">
                            <label for="check_in">Check-in date *</label>
                            <input id="check_in" type="date" name="check_in" value="{{ old('check_in', request('check_in')) }}" min="{{ today()->toDateString() }}" required class="input">
                            @error('check_in') <p class="text-xs text-red-700" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="form-group">
                            <label for="check_out">Check-out date *</label>
                            <input id="check_out" type="date" name="check_out" value="{{ old('check_out', request('check_out')) }}" min="{{ old('check_in', today()->toDateString()) }}" required class="input">
                            @error('check_out') <p class="text-xs text-red-700" role="alert">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="form-group mt-5" data-cottage-units @if($selectedRoom?->type !== 'Cottage') hidden @endif>
                        <label for="units">Number of cottages *</label>
                        <input id="units" type="number" name="units" min="1" max="{{ $selectedRoom?->quantity ?? 10000 }}" value="{{ old('units', 1) }}" @required($selectedRoom?->type === 'Cottage') @disabled($selectedRoom?->type !== 'Cottage') class="input">
                        @error('units') <p class="text-xs text-red-700" role="alert">{{ $message }}</p> @enderror
                        <p class="mt-1 text-xs text-slate-500">Choose how many cottages to reserve. Availability is checked for your stay dates.</p>
                    </div>
                    <div class="form-group mt-5"><label for="payment_method">Payment method *</label><select id="payment_method" name="payment_method" required class="select"><option value="">Select a payment method</option>@foreach (['cash' => 'Cash', 'gcash' => 'GCash', 'bank_transfer' => 'Bank Transfer', 'card' => 'Card / terminal payment'] as $value => $label)<option value="{{ $value }}" @selected(old('payment_method') === $value)>{{ $label }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">Payment instructions will be emailed after staff confirms your booking.</p>@error('payment_method')<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div>
                    <div class="form-group mt-5"><label for="guests">Number of guests *</label><input id="guests" name="guests" type="number" min="1" max="10000" value="{{ old('guests', 1) }}" required class="input"></div>
                    <p class="mt-3 text-xs leading-5 text-slate-500">Availability is checked again when you submit your booking.</p>
                </section>
                <section class="panel">
                    <div class="panel-heading"><div><div class="panel-overline">02 / Guest details</div><h2 class="panel-title">Who will be staying?</h2></div></div>
                    @unless($selfBooking)
                    <div class="form-group mb-5"><label for="customer_user_id">Link to customer account (optional)</label><select id="customer_user_id" name="customer_user_id" class="select"><option value="">Guest without an account</option>@foreach($customerAccounts as $customerAccount)<option value="{{ $customerAccount->id }}" @selected((string)old('customer_user_id') === (string)$customerAccount->id)>{{ $customerAccount->name }} — {{ $customerAccount->email }}</option>@endforeach</select></div>
                    @endunless
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="guest_name">Full name *</label>
                            <input id="guest_name" name="guest_name" type="text" value="{{ old('guest_name', $guest?->name ?? '') }}" autocomplete="name" maxlength="255" required class="input" placeholder="Guest's full name">
                            @error('guest_name') <p class="text-xs text-red-700" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="form-group">
                            <label for="guest_email">Email address *</label>
                            <input id="guest_email" name="guest_email" type="email" @readonly($selfBooking && auth()->user()?->isUser()) value="{{ old('guest_email', $guest?->email ?? '') }}" autocomplete="email" maxlength="255" required class="input" placeholder="you@example.com">
                            @error('guest_email') <p class="text-xs text-red-700" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="form-group">
                            <label for="guest_phone">Contact number</label>
                            <input id="guest_phone" name="guest_phone" type="tel" required value="{{ old('guest_phone', $guest?->phone ?? '') }}" autocomplete="tel" maxlength="11" inputmode="numeric" pattern="[0-9]{1,11}" class="input" placeholder="09XX XXX XXXX">
                            @error('guest_phone') <p class="text-xs text-red-700" role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div class="form-group">
                            <label for="guest_address">Address</label>
                            <input id="guest_address" name="guest_address" type="text" required value="{{ old('guest_address', $guest?->address ?? '') }}" autocomplete="street-address" maxlength="2000" class="input" placeholder="City / municipality, province">
                            @error('guest_address') <p class="text-xs text-red-700" role="alert">{{ $message }}</p> @enderror
                        </div>
                        @unless ($selfBooking || auth()->user()?->isUser())
                            <div class="form-group">
                                <label for="source">Booking source</label>
                                <select id="source" name="source" class="select">
                                    @foreach (['walkin' => 'Walk-in', 'online' => 'Online', 'phone' => 'Phone'] as $value => $label)
                                        <option value="{{ $value }}" @selected(old('source', 'walkin') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('source') <p class="text-xs text-red-700" role="alert">{{ $message }}</p> @enderror
                            </div>
                        @endunless
                    </div>
                    <div class="form-group mt-5">
                        <label for="notes">Special requests <span class="font-normal text-slate-400">/ Optional</span></label>
                        <textarea id="notes" name="notes" rows="3" maxlength="5000" class="textarea" placeholder="Anything we should know before your arrival?">{{ old('notes') }}</textarea>
                        @error('notes') <p class="text-xs text-red-700" role="alert">{{ $message }}</p> @enderror
                    </div>
                </section>
            </div>
            <aside class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm xl:sticky xl:top-24" aria-label="Booking summary">
                <img data-booking-image @if ($selectedRoom?->image) src="{{ Storage::disk('public')->url($selectedRoom->image) }}" @endif alt="{{ $selectedRoom?->name ?? 'Selected room' }}" class="h-44 w-full object-cover" @if (!$selectedRoom?->image) hidden @endif>
                <div data-booking-placeholder class="flex h-44 items-center justify-center bg-linear-to-br from-blue-50 to-slate-100 text-blue-400" @if ($selectedRoom?->image) hidden @endif><x-icon name="resource" /></div>
                <div class="flex flex-col gap-5 p-5">
                    <div>
                        <p data-booking-type class="text-[10px] font-bold tracking-wider text-blue-600 uppercase">{{ $selectedRoom?->type ?? 'Your selected space' }}</p>
                        <h2 data-booking-name class="mt-1 text-lg font-bold break-words text-slate-800">{{ $selectedRoom?->name ?? 'Choose your room' }}</h2>
                        <p data-booking-capacity class="mt-2 text-xs text-slate-500">{{ $selectedRoom ? ($selectedRoom->capacity === null ? 'No guest limit' : 'Up to '.$selectedRoom->capacity.' guests') : 'Room details will appear here.' }}</p>
                    </div>
                    <div class="rounded-lg bg-blue-50 px-4 py-3 text-xs leading-5 text-blue-800">Your booking will be pending until confirmed by the resort. No payment is collected on this page.</div>
                    <dl class="flex flex-col gap-3 text-xs" aria-live="polite" aria-atomic="true">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Rate per day / night</dt><dd data-booking-rate class="font-semibold">{{ $selectedRoom ? 'PHP '.number_format($selectedRoom->rate, 2) : '--' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Duration</dt><dd data-booking-duration class="font-semibold">Select your dates</dd></div>
                        <div class="flex items-center justify-between gap-3 border-t border-slate-200 pt-4"><dt class="font-bold text-slate-700">Estimated total</dt><dd data-booking-total class="text-xl font-bold text-blue-700">--</dd></div>
                        <div class="flex justify-between gap-3"><dt data-booking-payment-label class="text-slate-500">Deposit ({{ config('resort.deposit_percentage') }}%)</dt><dd data-booking-deposit class="font-semibold">--</dd></div>
                    </dl>
                    <div class="flex flex-col gap-2 border-t border-slate-100 pt-4">
                        <button type="submit" class="button button-success w-full" @disabled($resources->isEmpty())><x-icon name="check" /> {{ $selfBooking ? 'Submit booking request' : 'Save booking' }}</button>
                        <a href="{{ route($selfBooking ? 'home' : 'resources.index') }}" class="button button-danger-soft w-full">Cancel</a>
                    </div>
                </div>
            </aside>
        </div>
        <x-booking-policies :policies="$policies" />
        <label class="mt-5 flex items-start gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm"><input name="privacy_consent" type="checkbox" value="1" required @checked(old('privacy_consent'))><span>{{ $selfBooking ? 'I agree to the booking terms and privacy notice and consent to using my details for this reservation.' : "I explained the booking terms and privacy notice and recorded the guest's consent to use these details for this reservation." }}</span></label>
        @error('privacy_consent')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
    </form>
</div>
@endsection
