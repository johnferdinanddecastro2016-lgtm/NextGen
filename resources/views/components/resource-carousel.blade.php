@props(['resource', 'height' => 'aspect-[16/9]', 'href' => null, 'thumbnails' => false])
@php
    $photos = collect([$resource->image])->merge($resource->images->pluck('path'))->filter()->unique()->values();
@endphp
<div {{ $attributes->merge(['class' => 'block']) }} data-resource-carousel="{{ $resource->id }}" role="region" aria-roledescription="carousel" aria-label="Photos of {{ $resource->name }}">
    <div class="relative overflow-hidden bg-slate-100 {{ $height }}">
        @if($href)<a href="{{ $href }}" class="absolute inset-0" aria-label="View {{ $resource->name }}">@endif
        @forelse($photos as $photo)
            <img src="{{ Storage::disk('public')->url($photo) }}" alt="{{ $resource->name }} — photo {{ $loop->iteration }} of {{ $photos->count() }}" class="absolute inset-0 h-full w-full object-cover" loading="lazy" data-carousel-slide @if(!$loop->first) hidden @endif>
        @empty
            <div class="absolute inset-0 flex items-center justify-center gap-2 text-slate-400"><x-icon name="resource" /><span>No photo added yet</span></div>
        @endforelse
        @if($href)</a>@endif
        @if($photos->count() > 1)
            <button type="button" data-carousel-previous aria-label="Previous photo" class="absolute top-1/2 left-2 z-10 flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full bg-black/50 text-xl text-white hover:bg-black/70 focus-visible:outline-2 focus-visible:outline-blue-500">‹</button>
            <button type="button" data-carousel-next aria-label="Next photo" class="absolute top-1/2 right-2 z-10 flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full bg-black/50 text-xl text-white hover:bg-black/70 focus-visible:outline-2 focus-visible:outline-blue-500">›</button>
            <button type="button" data-carousel-toggle aria-pressed="false" class="absolute top-2 right-2 z-10 rounded-md bg-black/60 px-2 py-1 text-xs font-semibold text-white">Pause</button>
            <div class="absolute bottom-2 left-1/2 z-10 flex max-w-[60%] -translate-x-1/2 overflow-x-auto rounded-full bg-black/40 px-1">
                @foreach($photos as $photo)
                    <button type="button" data-carousel-go="{{ $loop->index }}" aria-label="Show photo {{ $loop->iteration }}" aria-current="{{ $loop->first ? 'true' : 'false' }}" class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full focus-visible:outline-2 focus-visible:outline-blue-500"><span class="h-2 w-2 rounded-full bg-white"></span></button>
                @endforeach
            </div>
            <span data-carousel-count class="absolute right-2 bottom-2 z-10 rounded-md bg-black/60 px-2 py-1 text-xs text-white">1 / {{ $photos->count() }}</span>
        @endif
    </div>
    @if($thumbnails && $photos->count() > 1)
        <div class="flex gap-2 overflow-x-auto bg-white p-3">
            @foreach($photos as $photo)
                <button type="button" data-carousel-go="{{ $loop->index }}" aria-label="Show photo {{ $loop->iteration }}" aria-current="{{ $loop->first ? 'true' : 'false' }}" class="h-16 w-20 shrink-0 overflow-hidden rounded-lg border-2 border-blue-200 focus-visible:outline-2 focus-visible:outline-blue-600"><img src="{{ Storage::disk('public')->url($photo) }}" alt="{{ $resource->name }} thumbnail {{ $loop->iteration }}" class="h-full w-full object-cover" loading="lazy"></button>
            @endforeach
        </div>
    @endif
</div>
