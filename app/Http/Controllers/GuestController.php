<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GuestController extends Controller
{
    public function index(Request $request): View
    {
        return $this->listing($request);
    }

    public function edit(Request $request, Customer $customer): View
    {
        return $this->listing($request, $customer);
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = Customer::create($this->validated($request));
        $this->record($request, $customer, 'guest_created');

        return to_route('guests.index')->with('status', 'Guest information saved. You may create a booking for this guest.');
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $customer->update($this->validated($request));
        $this->record($request, $customer, 'guest_updated');

        return to_route('guests.index')->with('status', 'Guest information updated.');
    }

    private function listing(Request $request, ?Customer $customer = null): View
    {
        $request->validate(['q' => ['nullable', 'string', 'max:255']]);
        $guests = Customer::query()->withCount('bookings')->when($request->filled('q'), fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', '%'.$request->input('q').'%')->orWhere('email', 'like', '%'.$request->input('q').'%')->orWhere('phone', 'like', '%'.$request->input('q').'%')))->orderBy('name')->paginate(10)->withQueryString();

        return view('guests.index', ['guests' => $guests, 'editingGuest' => $customer]);
    }

    /** @return array<string, string> */
    private function validated(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255'], 'phone' => ['required', 'string', 'max:11', 'regex:/^[0-9]+$/'], 'address' => ['required', 'string', 'max:2000']]);
    }

    private function record(Request $request, Customer $customer, string $event): void
    {
        Activity::create(['user_id' => $request->user()->id, 'type' => $event, 'description' => 'Saved guest #'.$customer->id, 'subject_type' => Customer::class, 'subject_id' => $customer->id]);
    }
}
