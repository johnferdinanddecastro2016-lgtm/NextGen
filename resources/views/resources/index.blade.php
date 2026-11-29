@extends('layouts.app')

@section('title', 'Rooms and Facilities')

@section('content')
@php($canManageResources = auth()->user()->can('create', App\Models\Resource::class))
@php($canAddResources = $canManageResources)
<div class="page-wrap">
    @if(auth()->user()->isUser())
        <section class="guest-welcome">
            <div class="max-w-2xl">
                <p class="text-xs font-semibold tracking-[0.2em] text-blue-200 uppercase">A little escape, a lasting memory</p>
                <h1 class="mt-4 text-3xl leading-tight font-semibold tracking-tight sm:text-4xl">Find your space to unwind.</h1>
                <p class="mt-4 max-w-lg text-sm leading-7 text-blue-50/85">Welcome, {{ auth()->user()->name }}. Explore our rooms, cottages, and facilities, choose your dates, and make time for the people who matter.</p>
                <a href="#explore-spaces" class="guest-hero-action">Explore rooms and facilities <x-icon name="arrow-right" /></a>
            </div>
            <div class="guest-welcome-note"><x-icon name="booking" /><span><strong class="text-base text-white">Plan your perfect stay</strong><br>Find a space, pick your dates, and book your getaway.</span></div>
        </section>
    @endif
    <div class="welcome-row" id="explore-spaces">
        <div>
            <div class="eyebrow">The resort collection</div>
            <h1 class="page-title">Rooms and facilities</h1>
            <div class="welcome-subtitle">{{ $canManageResources ? 'Manage your spaces, rates, and availability in one place.' : 'Discover your favorite spot. Choose your dates to see what is available.' }}</div>
        </div>
        @if ($canAddResources)
            <a href="{{ route('resources.create') }}" class="button button-dark"><x-icon name="plus" /> Add rooms</a>
        @endif
    </div>
    <form method="GET" action="{{ route('resources.index') }}" class="panel guest-search-panel mb-6">
        <div class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <div class="form-group">
                <label for="q">Find a space</label>
                <input id="q" type="search" name="q" value="{{ request('q') }}" class="input" placeholder="Search name or description">
            </div>
            <div class="form-group">
                <label for="type">Type</label>
                <select id="type" name="type" class="select">
                    <option value="">All types</option>
                    @foreach(['Room','Cottage','Function Hall','Pool'] as $type)
                        <option value="{{ $type }}" @selected(request('type') === $type)>{{ $type }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="status">Availability</label>
                <select id="status" name="status" class="select">
                    <option value="">All statuses</option>
                    @foreach(['available','booked','maintenance'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="check_in">Check-in date</label>
                <input id="check_in" name="check_in" type="date" value="{{ request('check_in') }}" min="{{ today()->toDateString() }}" class="input">
            </div>
            <div class="form-group">
                <label for="check_out">Check-out date</label>
                <input id="check_out" name="check_out" type="date" value="{{ request('check_out') }}" min="{{ request('check_in', today()->toDateString()) }}" class="input">
            </div>
            <div class="flex items-center gap-3">
                <button type="submit" class="button button-dark"><x-icon name="search" /> {{ auth()->user()->isUser() ? 'Find my stay' : 'Filter' }}</button>
                @unless(auth()->user()->isOwner())
                    <a href="{{ route('resources.index') }}" class="text-xs font-semibold text-slate-500">Reset</a>
                @endunless
            </div>
        </div>
    </form>
    <div class="mb-4 flex items-center justify-between gap-3">
        <h2 class="text-sm font-bold text-slate-700">{{ auth()->user()->isUser() ? 'Discover your next stay' : 'Your spaces' }}</h2>
        <span class="text-xs text-slate-500">{{ $resources->total() }} {{ $resources->total() === 1 ? 'space' : 'spaces' }} found</span>
    </div>
    <div data-availability-list class="grid gap-5 md:grid-cols-2 2xl:grid-cols-3">
        @forelse ($resources as $resource)
            <article class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="relative block">
                    <x-resource-carousel :resource="$resource" :href="route('resources.show', $resource)" />
                    <span class="absolute top-3 left-3"><x-status-badge :status="$resource->status" :label="ucfirst($resource->status)" /></span>
                </div>
                <div class="flex flex-1 flex-col gap-4 p-5">
                    <div>
                        <p class="mb-1 text-[10px] font-bold tracking-wide text-blue-600 uppercase">{{ $resource->type }}</p>
                        <h3 class="text-base font-bold break-words text-slate-800">{{ $resource->name }}</h3>
                        <p class="mt-2 line-clamp-2 text-xs leading-5 text-slate-500">{{ $resource->description ?: 'View this space for room details and inclusions.' }}</p>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-y border-slate-100 py-3">
                        <span class="text-lg font-bold text-slate-800">&#8369;{{ number_format($resource->rate, 2) }}</span>
                        <span class="flex items-center gap-1 text-xs text-slate-500"><x-icon name="users" /> {{ $resource->capacity === null ? 'No guest limit' : 'Up to '.$resource->capacity.' guests' }}</span>
                    </div>
                    @if ($resource->type === 'Cottage')
                        @php($availableUnits = $resource->availableUnits(request('check_in'), request('check_out')))
                        <p class="text-xs text-slate-500">{{ $availableUnits }} {{ $availableUnits === 1 ? 'cottage' : 'cottages' }} available · {{ $resource->quantity }} total</p>
                    @endif
                    <div class="mt-auto flex flex-wrap gap-2">
                        @if (auth()->user()->isUser() && $resource->is_active && $resource->status === 'available')
                            <a href="{{ route('customer.book', ['resource_id' => $resource->id]) }}" class="button button-dark">Book now</a>
                        @endif
                        <a href="{{ route('resources.show', $resource) }}" class="button button-secondary">View details <x-icon name="arrow-right" /></a>
                        @if ($canManageResources)
                            <a href="{{ route('resources.edit', $resource) }}" class="button button-warning"><x-icon name="edit" /> Edit room</a>
                        @endif
                        @can('delete', $resource)
                            @include('resources.delete-form', ['resource' => $resource])
                        @endcan
                    </div>
                </div>
            </article>
        @empty
            <div class="panel flex flex-col items-center gap-3 py-12 text-center md:col-span-2 2xl:col-span-3">
                <span class="rounded-xl bg-blue-50 p-4 text-blue-500"><x-icon name="resource" /></span>
                <h3 class="text-base font-bold text-slate-800">No rooms or facilities found</h3>
                <p class="max-w-sm text-sm text-slate-500">Try a different search or clear your filters. New spaces will appear here once they are added.</p>
                <a href="{{ route('resources.index') }}" class="button button-secondary">Clear filters</a>
                @if ($canAddResources)
                    <a href="{{ route('resources.create') }}" class="button button-dark">Add rooms</a>
                @endif
            </div>
        @endforelse
    </div>
    <div class="mt-6">{{ $resources->withQueryString()->links() }}</div>
</div>
@endsection
