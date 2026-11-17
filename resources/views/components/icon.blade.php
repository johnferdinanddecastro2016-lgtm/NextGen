@props(['name', 'class' => ''])

@php
    $className = 'icon ' . $class;
@endphp

@switch($name)
    @case('menu')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        @break
    @case('check')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="m5 12 4 4L19 6"/></svg>
        @break
    @case('close')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="m6 6 12 12M18 6 6 18"/></svg>
        @break
    @case('edit')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="m16 3 5 5-12 12-6 1 1-6Z"/><path d="m14 5 5 5"/></svg>
        @break
    @case('trash')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
        @break
    @case('dashboard')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="M3 11.5 12 3l9 8.5"/><path d="M5 10.5V20h14v-9.5"/><path d="M9 20v-7h6v7"/></svg>
        @break
    @case('resource')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="M3 8.5 12 3l9 5.5v7L12 21l-9-5.5z"/><path d="M12 3v18"/><path d="M3 8.5l9 5.5 9-5.5"/></svg>
        @break
    @case('booking')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4M16 2v4M3 10h18"/></svg>
        @break
    @case('payment')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="M4 7.5A2.5 2.5 0 0 1 6.5 5h11A2.5 2.5 0 0 1 20 7.5v9A2.5 2.5 0 0 1 17.5 19h-11A2.5 2.5 0 0 1 4 16.5z"/><path d="M4 10h16"/><path d="M8 15h4"/></svg>
        @break
    @case('report')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="M5 20V9"/><path d="M12 20V4"/><path d="M19 20v-7"/></svg>
        @break
    @case('activity')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="M4 12h3l2-6 5 12 2-6h4"/></svg>
        @break
    @case('users')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="M16 19v-1a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v1"/><circle cx="10" cy="7" r="3"/><path d="M20 19v-1a4 4 0 0 0-3-3.87"/><path d="M16 4.13a4 4 0 0 1 0 7.75"/></svg>
        @break
    @case('logout')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
        @break
    @case('calendar')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4M16 2v4M3 10h18"/></svg>
        @break
    @case('bell')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2a2 2 0 0 1-.6 1.4L4 17h5"/><path d="M10 21a2 2 0 0 0 4 0"/></svg>
        @break
    @case('user')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><circle cx="12" cy="8" r="4"/><path d="M4 20c1.7-3.3 5-5 8-5s6.3 1.7 8 5"/></svg>
        @break
    @case('search')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><circle cx="11" cy="11" r="6"/><path d="m16 16 5 5"/></svg>
        @break
    @case('plus')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="M12 5v14M5 12h14"/></svg>
        @break
    @case('arrow-right')
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><path d="M5 12h14"/><path d="m13 5 7 7-7 7"/></svg>
        @break
    @default
        <svg viewBox="0 0 24 24" aria-hidden="true" class="{{ $className }}"><circle cx="12" cy="12" r="9"/></svg>
@endswitch
