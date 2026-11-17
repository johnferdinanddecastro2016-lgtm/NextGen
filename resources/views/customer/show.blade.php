@extends('layouts.app')

@section('title', $resource->name)

@section('content')
<div class="page-wrap">
    <div class="welcome-row"><div><div class="eyebrow">The resort collection</div><h1 class="page-title">Room & facility details</h1><div class="welcome-subtitle">Find the right setting for your next visit.</div></div><a href="{{ route('customer.search') }}" class="button button-neutral">Back to search</a></div>
    <div class="overflow-hidden rounded-3xl bg-white shadow-sm">
        <x-resource-carousel :resource="$resource" height="h-80" :thumbnails="true" />

        <div class="space-y-6 p-6">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <p class="text-sm uppercase tracking-[0.25em] text-slate-500">{{ $resource->type }}</p>
                    <h1 class="text-3xl font-bold">{{ $resource->name }}</h1>
                </div>
                <div class="rounded-full bg-sky-100 px-4 py-2 font-semibold text-sky-700">₱{{ number_format($resource->rate, 2) }}</div>
            </div>

            <p class="whitespace-pre-line text-slate-600">{{ $resource->description }}</p>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="rounded-xl bg-slate-50 p-4"><strong>Capacity:</strong> {{ $resource->capacity === null ? 'No limit' : $resource->capacity }}</div>
                @if ($resource->type === 'Cottage')
                    <div class="rounded-xl bg-slate-50 p-4"><strong>Cottages available:</strong> {{ $resource->availableUnits() }} of {{ $resource->quantity }}</div>
                @endif
                <div class="rounded-xl bg-slate-50 p-4"><strong>Status:</strong> <x-status-badge :status="$resource->status" /></div>
            </div>


            @if(auth()->user()?->isUser())
                <a href="{{ route('customer.book', ['resource_id' => $resource->id]) }}" class="button button-success">Book now</a>
            @elseif(!auth()->check())
                <a href="{{ route('customer.book', ['resource_id' => $resource->id]) }}" class="button button-success">Sign in to book</a>
            @endif
            <p class="text-sm">{{ $policies['contact_phone'] ?: 'Contact the resort front desk for assistance.' }} {{ $policies['contact_email'] }}</p>
            <a href="{{ route('customer.search') }}" class="button button-secondary">Browse other spaces <x-icon name="arrow-right" /></a>
        </div>
    </div>
</div>
@endsection
