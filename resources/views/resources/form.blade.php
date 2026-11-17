<div class="grid gap-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:grid-cols-[minmax(0,1.5fr)_minmax(260px,1fr)] lg:p-6">
    <div class="min-w-0">
        <section>
            <div class="panel-heading">
                <div>
                    <div class="panel-overline">The essentials</div>
                    <h2 class="panel-title">Room information</h2>
                </div>
                <span class="panel-badge">Required fields *</span>
            </div>
            <div class="form-grid">
                <div class="form-group">
                    <label for="name">Room or facility name *</label>
                    <input id="name" type="text" name="name" value="{{ old('name', $resource?->name) }}" required maxlength="255" class="input" placeholder="e.g. Deluxe Room 101" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    @error('name') <p id="name-error" class="text-xs text-red-700">{{ $message }}</p> @enderror
                </div>
                <div class="form-group">
                    <label for="type">Room or facility type *</label>
                    <select id="type" name="type" required class="select" data-resource-type @error('type') aria-invalid="true" aria-describedby="type-error" @enderror>
                        <option value="">Select a type</option>
                        @foreach(['Room','Cottage','Function Hall','Pool'] as $type)
                            <option value="{{ $type }}" @selected(old('type', $resource?->type) === $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                    @error('type') <p id="type-error" class="text-xs text-red-700">{{ $message }}</p> @enderror
                </div>
                <div class="form-group">
                    <label for="rate">Rate (PHP) *</label>
                    <input id="rate" type="number" name="rate" step="0.01" min="0" value="{{ old('rate', $resource?->rate) }}" required class="input" placeholder="0.00" @error('rate') aria-invalid="true" aria-describedby="rate-error" @enderror>
                    @error('rate') <p id="rate-error" class="text-xs text-red-700">{{ $message }}</p> @enderror
                </div>
                <div class="form-group">
                    <label for="capacity">Guest capacity</label>
                    <input id="capacity" type="number" name="capacity" min="1" step="1" value="{{ old('capacity', $resource?->capacity) }}" class="input" placeholder="e.g. 4" @error('capacity') aria-invalid="true" aria-describedby="capacity-error" @enderror>
                    @error('capacity') <p id="capacity-error" class="text-xs text-red-700">{{ $message }}</p> @enderror
                    <label for="capacity_unlimited" class="mt-2 flex items-center gap-2 text-xs font-semibold text-slate-600">
                        <input id="capacity_unlimited" type="checkbox" name="capacity_unlimited" value="1" @checked((bool) old('capacity_unlimited', $resource?->capacity === null))>
                        No limit
                    </label>
                    <p class="text-xs leading-5 text-slate-500">Check No limit to allow any guest count.</p>
                </div>
                <div class="form-group" data-cottage-quantity @if(old('type', $resource?->type) !== 'Cottage') hidden @endif>
                    <label for="quantity">Cottage quantity *</label>
                    <input id="quantity" type="number" name="quantity" min="1" max="10000" step="1" value="{{ old('quantity', $resource?->quantity ?? 1) }}" @required(old('type', $resource?->type) === 'Cottage') @disabled(old('type', $resource?->type) !== 'Cottage') class="input" placeholder="e.g. 5" @error('quantity') aria-invalid="true" aria-describedby="quantity-error" @enderror>
                    @error('quantity') <p id="quantity-error" class="text-xs text-red-700">{{ $message }}</p> @enderror
                    <p class="text-xs leading-5 text-slate-500">Enter the total number of identical cottages. Each reservation reduces date-specific availability.</p>
                </div>
            </div>
            <div class="form-group mt-5">
                <label for="status">Availability *</label>
                <select id="status" name="status" required class="select">
                    @foreach(['available','maintenance','archived'] as $status)
                        <option value="{{ $status }}" @selected(old('status', $resource?->status ?? 'available') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-slate-500">Booked status is updated automatically from reservations and cottage inventory.</p>
                <p class="text-xs leading-5 text-slate-500">Only available spaces appear in new bookings.</p>
                @error('status') <p class="text-xs text-red-700">{{ $message }}</p> @enderror
            </div>
            <div class="form-group mt-5">
                <label for="description">Description</label>
                <textarea id="description" name="description" rows="5" class="textarea" placeholder="Describe the room, bed setup, and inclusions such as Wi-Fi or air conditioning.">{{ old('description', $resource?->description) }}</textarea>
                @error('description') <p class="text-xs text-red-700">{{ $message }}</p> @enderror
            </div>
        </section>
    </div>
    <div class="min-w-0">
        <section class="rounded-xl border border-blue-100 bg-slate-50 p-4" data-room-photo>
            <div class="panel-heading">
                <div>
                    <div class="panel-overline">First impressions</div>
                    <h2 class="panel-title">Room photo</h2>
                </div>
            </div>
            <div class="mb-4 overflow-hidden rounded-xl border border-slate-200 bg-white">
                <img data-photo-preview @if ($resource?->image) src="{{ Storage::disk('public')->url($resource->image) }}" @endif alt="Room photo preview" class="h-52 w-full object-cover" @if (!$resource?->image) hidden @endif>
                <div data-photo-placeholder class="flex h-52 flex-col items-center justify-center gap-3 text-blue-600" @if ($resource?->image) hidden @endif>
                    <x-icon name="resource" />
                    <span class="text-xs font-semibold">Give guests a look inside</span>
                </div>
            </div>
            <div class="form-group">
                <label for="image">{{ $resource?->image ? 'Replace photo' : 'Upload a photo' }}</label>
                <input id="image" type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif,image/bmp" class="input file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:font-semibold file:text-blue-700" aria-describedby="image-help image-feedback">
                <p id="image-help" class="text-xs leading-5 text-slate-500">Image files up to 2 MB. {{ $resource?->image ? 'Keep empty to retain this photo.' : 'Optional. You can add a photo later.' }}</p>
                <p id="image-feedback" data-photo-feedback role="status" class="text-xs text-red-700"></p>
                @error('image') <p class="text-xs text-red-700">{{ $message }}</p> @enderror
            </div>
            <div class="form-group mt-5">
                <label for="gallery">Additional photos</label>
                <input id="gallery" name="gallery[]" type="file" multiple accept="image/jpeg,image/png,image/webp" class="input">
                <p class="text-xs leading-5 text-slate-500">Add JPG, PNG or WebP photos, up to 2 MB each. All photos join the slideshow and change every 2 seconds. New uploads add to your existing gallery; you can upload more in another batch.</p>
                @error('gallery')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                @error('gallery.*')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                @if($resource && $resource->images->isNotEmpty())
                    <div class="mt-3 grid max-h-80 grid-cols-3 gap-2 overflow-y-auto">
                        @foreach($resource->images as $galleryImage)
                            <img src="{{ Storage::disk('public')->url($galleryImage->path) }}" alt="{{ $resource->name }} gallery photo {{ $loop->iteration }}" class="aspect-square w-full rounded-lg object-cover" loading="lazy">
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

    </div>
</div>
<div class="mt-4 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white px-5 py-4">
    <p class="text-xs text-slate-500">All set? Save your room details below.</p>
    <div class="flex gap-3">
        <a href="{{ route('resources.index') }}" class="button button-danger-soft">Cancel</a>
        <button type="submit" class="button button-success"><x-icon name="check" /> {{ $resource ? 'Save changes' : 'Save room or facility' }}</button>
    </div>
</div>
