@props(['policies'])
<section class="panel mt-6" aria-label="Booking policies and privacy notice">
    <div class="panel-heading"><h2 class="panel-title">Booking policies & privacy</h2></div>
    <p class="mb-4 text-sm text-slate-500">Please review these terms before requesting a reservation. Any setting labelled DEFAULT is awaiting owner review.</p>
    <dl class="grid gap-4 text-sm sm:grid-cols-2">
        <div><dt class="font-bold">Check-in time</dt><dd>{{ $policies['check_in_time'] }}</dd></div>
        <div><dt class="font-bold">Check-out time</dt><dd>{{ $policies['check_out_time'] }}</dd></div>
    </dl>
    @foreach (['booking_terms' => 'Booking terms', 'cancellation_policy' => 'Cancellation policy', 'rescheduling_policy' => 'Rescheduling policy', 'privacy_notice' => 'Privacy notice'] as $key => $label)
        <details class="mt-4 rounded-lg border border-slate-200 p-3" @if($key === 'privacy_notice') open @endif>
            <summary class="cursor-pointer text-sm font-bold">{{ $label }}</summary>
            <p class="mt-3 whitespace-pre-line text-sm leading-6 text-slate-600">{{ $policies[$key] }}</p>
        </details>
    @endforeach
</section>
