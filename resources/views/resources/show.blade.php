@extends('layouts.app')

@section('title', 'Room and Facility Details')

@section('content')
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">{{ $resource->type }}</div>
            <h1 class="page-title break-words">{{ $resource->name }}</h1>
            <div class="welcome-subtitle">Everything you need to know about this space.</div>
        </div>
        <div class="flex flex-wrap gap-3">
            <a href="{{ route('resources.index') }}" class="button button-secondary">Back to rooms</a>
            @can('update', $resource)
                <a href="{{ route('resources.edit', $resource) }}" class="button button-warning"><x-icon name="edit" /> Edit room or facility</a>
            @endcan
            @can('delete', $resource)
                @include('resources.delete-form', ['resource' => $resource])
            @endcan
        </div>
    </div>
    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1.6fr)_minmax(260px,1fr)]">
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <x-resource-carousel :resource="$resource" height="aspect-[16/10] max-h-96" :thumbnails="true" />
            <div class="p-6">
                <h2 class="text-base font-bold text-slate-800">About this space</h2>
                <p class="mt-3 text-sm leading-7 whitespace-pre-line break-words text-slate-500">{{ $resource->description ?: 'No description has been added for this space yet.' }}</p>
            </div>
        </section>
        <div class="flex min-w-0 flex-col gap-6">
            <section class="panel">
                <div class="panel-heading"><h2 class="panel-title">At a glance</h2><x-status-badge :status="$resource->status" :label="ucfirst($resource->status)" /></div>
                <p class="text-3xl font-bold text-slate-800">&#8369;{{ number_format($resource->rate, 2) }}</p>
                <p class="mt-1 text-xs text-slate-500">Room / facility rate</p>
                @if (auth()->user()->isUser() && $resource->is_active && in_array($resource->status, ['available', 'booked'], true))
                    <a href="{{ route('customer.book', ['resource_id' => $resource->id]) }}" class="button button-success">Book now</a>
                @endif
                <dl class="mt-5 flex flex-col gap-4 border-t border-slate-100 pt-4 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Type</dt><dd class="text-right font-semibold">{{ $resource->type }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Capacity</dt><dd class="font-semibold">{{ $resource->capacity === null ? 'No limit' : $resource->capacity.' guests' }}</dd></div>
                    @if ($resource->type === 'Cottage')
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Cottage inventory</dt><dd class="font-semibold">{{ $resource->quantity }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Cottages available</dt><dd class="font-semibold">{{ $resource->availableUnits() }}</dd></div>
                    @endif
                </dl>
            </section>
        </div>
    </div>
</div>
@endsection
