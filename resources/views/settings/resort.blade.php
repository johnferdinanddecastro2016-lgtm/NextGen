@extends('layouts.app')
@section('title', 'Resort settings')
@section('content')
<div class="page-wrap"><div class="welcome-row"><div><div class="eyebrow">Owner configuration</div><h1 class="page-title">Resort details &amp; policies</h1><p class="welcome-subtitle">Set the contact details and booking rules shown to guests.</p></div></div>
<section class="panel mb-6" aria-labelledby="operations-heading">
    <h2 id="operations-heading" class="panel-title">Business operations checks</h2>
    <p class="mt-2 text-sm text-slate-600">These checks report the current server state. Complete live payment, notification, and staff acceptance tests before launch.</p>
    <div class="mt-5 grid gap-4 sm:grid-cols-2">
        @foreach ($productionChecks as $check)
            <div class="rounded-xl border border-slate-200 p-4">
                <h3 class="text-sm font-bold text-slate-800">{{ $check['name'] }}</h3>
                <p class="mt-2 text-xs font-semibold {{ $check['ready'] ? 'text-green-700' : 'text-amber-700' }}">{{ $check['ready'] ? 'Check passed' : 'Action required' }}</p>
                <p class="mt-2 text-xs leading-5 text-slate-600">{{ $check['detail'] }}</p>
            </div>
        @endforeach
    </div>
</section>
<section class="panel mb-6" aria-labelledby="integration-heading">
    <h2 id="integration-heading" class="panel-title">Payment &amp; notification setup</h2>
    <p class="mt-2 text-sm text-slate-600">These checks show configuration only. Confirm actual delivery and transactions before using live services. Keep service credentials in the server environment.</p>
    <div class="mt-5 grid gap-4 sm:grid-cols-2">
        @foreach ($integrationChecks as $check)
            <div class="rounded-xl border border-slate-200 p-4">
                <h3 class="text-sm font-bold text-slate-800">{{ $check['name'] }}</h3>
                <p class="mt-2 text-xs font-semibold {{ $check['configured'] ? 'text-blue-700' : 'text-amber-700' }}">{{ $check['configured'] ? 'Configuration present' : 'Setup required' }}</p>
                <p class="mt-2 text-xs leading-5 text-slate-600">{{ $check['detail'] }}</p>
            </div>
        @endforeach
    </div>
</section>
<form method="POST" action="{{ route('settings.resort.update') }}" class="panel">@csrf @method('PUT')
<div class="form-grid">
@foreach(['resort_name'=>'Resort name','introduction'=>'Introduction','contact_phone'=>'Contact number','contact_email'=>'Contact email','address'=>'Address','check_in_time'=>'Check-in time','check_out_time'=>'Check-out time','cancellation_notice_hours'=>'Cancellation notice (hours)','reschedule_notice_hours'=>'Reschedule notice (hours)','booking_terms'=>'Booking terms','cancellation_policy'=>'Cancellation policy','rescheduling_policy'=>'Rescheduling policy','privacy_notice'=>'Privacy notice'] as $field=>$label)
<div class="form-group {{ in_array($field, ['introduction','address','booking_terms','cancellation_policy','rescheduling_policy','privacy_notice'], true) ? 'sm:col-span-2' : '' }}"><label for="setting-{{ $field }}">{{ $label }} *</label>
@if(in_array($field, ['introduction','address','booking_terms','cancellation_policy','rescheduling_policy','privacy_notice'], true))
<textarea id="setting-{{ $field }}" name="{{ $field }}" rows="3" required class="textarea">{{ old($field, $settings[$field]) }}</textarea>
@else
<input id="setting-{{ $field }}" name="{{ $field }}" @if($field === 'contact_phone') maxlength="11" inputmode="numeric" pattern="[0-9]{1,11}" @endif type="{{ str_contains($field, 'hours') ? 'number' : (str_contains($field, 'time') ? 'time' : ($field === 'contact_email' ? 'email' : 'text')) }}" value="{{ old($field, $settings[$field]) }}" @if(str_contains($field, 'hours')) min="0" max="8760" @endif required class="input">
@endif
@error($field)<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div>
@endforeach
</div><div class="form-actions"><button class="button button-dark">Save resort settings</button></div>
</form></div>
@endsection
