<?php

namespace App\Http\Controllers;

use App\BookingWorkflow;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\ResortSetting;
use App\Models\Resource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ResourceController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate([
            'check_in' => ['nullable', 'required_with:check_out', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['nullable', 'required_with:check_in', 'date_format:Y-m-d', 'after_or_equal:check_in'],
        ]);
        $query = Resource::query()->with('images')->withAvailability()->where('is_active', true);

        if ($request->filled('check_in')) {
            $query->availableBetween($request->check_in, $request->check_out);
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('q')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%'.$request->q.'%')
                    ->orWhere('description', 'like', '%'.$request->q.'%');
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $resources = $query->orderBy('name')->paginate(10)->withQueryString();

        return view('resources.index', compact('resources'));
    }

    public function create(): View
    {
        Gate::authorize('create', Resource::class);

        return view('resources.create');
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Resource::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:Room,Cottage,Function Hall,Pool'],
            'description' => ['nullable', 'string'],
            'rate' => ['required', 'numeric', 'min:0'],
            'capacity_unlimited' => ['sometimes', 'boolean'],
            'capacity' => ['required_unless:capacity_unlimited,1', 'nullable', 'integer', 'min:1'],
            'quantity' => ['sometimes', 'required_if:type,Cottage', 'integer', 'min:1', 'max:10000'],
            'status' => ['required', 'in:available,maintenance,archived'],
            'image' => ['nullable', 'image', 'max:2048'],
            'gallery' => ['nullable', 'array'],
            'gallery.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $validated['capacity'] = $request->boolean('capacity_unlimited') ? null : $validated['capacity'];
        unset($validated['capacity_unlimited'], $validated['gallery']);
        $validated['quantity'] = $validated['type'] === 'Cottage' ? (int) ($validated['quantity'] ?? 1) : 1;

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('uploads/resources', 'public');
        }

        $validated['is_active'] = $validated['status'] !== 'archived';

        $resource = Resource::create($validated);
        $this->saveGallery($request, $resource);

        Activity::create([
            'user_id' => Auth::id(),
            'type' => 'resource_created',
            'description' => 'Added resource '.$resource->name,
            'subject_type' => Resource::class,
            'subject_id' => $resource->id,
        ]);

        return redirect()->route('resources.index')->with('status', 'Resource added successfully.');
    }

    public function show(Resource $resource): View
    {
        abort_if(auth()->user()->isUser() && ! $resource->is_active, 404);
        $resource->load(['images', 'availabilityBookings']);

        return view('resources.show', ['resource' => $resource, 'policies' => ResortSetting::values()]);
    }

    public function edit(Resource $resource): View
    {
        Gate::authorize('update', $resource);
        $resource->load('images');

        return view('resources.edit', compact('resource'));
    }

    public function update(Request $request, Resource $resource, BookingWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('update', $resource);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:Room,Cottage,Function Hall,Pool'],
            'description' => ['nullable', 'string'],
            'rate' => ['required', 'numeric', 'min:0'],
            'capacity_unlimited' => ['sometimes', 'boolean'],
            'capacity' => ['required_unless:capacity_unlimited,1', 'nullable', 'integer', 'min:1'],
            'quantity' => ['sometimes', 'required_if:type,Cottage', 'integer', 'min:1', 'max:10000'],
            'status' => ['required', 'in:available,maintenance,archived'],
            'image' => ['nullable', 'image', 'max:2048'],
            'gallery' => ['nullable', 'array'],
            'gallery.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $validated['capacity'] = $request->boolean('capacity_unlimited') ? null : $validated['capacity'];
        unset($validated['capacity_unlimited'], $validated['gallery']);
        $validated['quantity'] = $validated['type'] === 'Cottage' ? (int) ($validated['quantity'] ?? 1) : 1;

        if ($request->hasFile('image')) {
            if ($resource->image && Storage::disk('public')->exists($resource->image)) {
                Storage::disk('public')->delete($resource->image);
            }
            $validated['image'] = $request->file('image')->store('uploads/resources', 'public');
        }

        $validated['is_active'] = $validated['status'] !== 'archived';

        $resource->update($validated);
        $this->saveGallery($request, $resource);
        $workflow->syncAvailability($resource->refresh());

        Activity::create([
            'user_id' => Auth::id(),
            'type' => 'resource_updated',
            'description' => 'Updated resource '.$resource->name,
            'subject_type' => Resource::class,
            'subject_id' => $resource->id,
        ]);

        return redirect()->route('resources.index')->with('status', 'Resource updated successfully.');
    }

    private function saveGallery(Request $request, Resource $resource): void
    {
        if (! $request->hasFile('gallery')) {
            return;
        }
        $paths = [];
        try {
            foreach ($request->file('gallery', []) as $image) {
                $path = $image->store('uploads/resources', 'public');
                if (! $path) {
                    throw ValidationException::withMessages(['gallery' => 'Gallery photos could not be saved. Please try again.']);
                }
                $paths[] = $path;
            }
            DB::transaction(function () use ($resource, $paths): void {
                Resource::whereKey($resource->id)->lockForUpdate()->firstOrFail();
                foreach ($paths as $path) {
                    $resource->images()->create(['path' => $path]);
                }
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($paths);
            throw $exception;
        }
    }

    public function destroy(Resource $resource): RedirectResponse
    {
        Gate::authorize('delete', $resource);

        return DB::transaction(function () use ($resource): RedirectResponse {
            $resource->refreshForUpdate();
            if ($resource->bookings()->whereIn('status', ['pending', 'confirmed', 'checked-in'])->whereDate('check_out', '>=', today())->exists()) {
                throw ValidationException::withMessages(['resource' => 'Cannot remove this space: upcoming bookings exist. Cancel or complete them first.']);
            }
            if (Booking::where('resource_id', $resource->id)->exists()) {
                $resource->update(['status' => 'archived', 'is_active' => false]);

                Activity::create([
                    'user_id' => Auth::id(),
                    'type' => 'resource_archived',
                    'description' => 'Archived resource '.$resource->name.' because it has bookings',
                    'subject_type' => Resource::class,
                    'subject_id' => $resource->id,
                ]);

                return back()->with('status', 'Resource has bookings and was archived instead of deleted.');
            }

            $resourceName = $resource->name;
            $resourceId = $resource->id;

            if ($resource->image && Storage::disk('public')->exists($resource->image)) {
                Storage::disk('public')->delete($resource->image);
            }

            $resource->delete();

            Activity::create([
                'user_id' => Auth::id(),
                'type' => 'resource_deleted',
                'description' => 'Removed resource '.$resourceName,
                'subject_type' => Resource::class,
                'subject_id' => $resourceId,
            ]);

            return redirect()->route('resources.index')->with('status', 'Resource removed successfully.');
        }, 3);
    }
}
