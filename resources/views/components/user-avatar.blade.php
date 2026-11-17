@props(['user'])
@if ($user->profile_photo_path && $user->isUser())
    <img src="{{ route('profile.photo') }}" alt="{{ $user->name }} profile picture" {{ $attributes->class(['avatar-photo']) }}>
@else
    <span {{ $attributes }} aria-hidden="true">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
@endif
