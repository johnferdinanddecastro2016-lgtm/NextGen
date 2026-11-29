<?php

namespace App\Http\Controllers;

use App\BookingWorkflow;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\ResortSetting;
use App\Models\Resource;
use App\Models\User;
use App\Services\PayMongoCheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $query = Booking::with(['resource', 'creator', 'latestPayment:id,booking_id,method,status'])
            ->withSum(['payments as paid_amount' => fn ($payments) => $payments->where('status', 'paid')], 'amount')
            ->withSum(['payments as pending_payment_amount' => fn ($payments) => $payments->where('status', 'pending')], 'amount');

        if ($request->user()->isUser()) {
            $query->forCustomer($request->user());
        }

        if ($request->filled('status')) {
            if ($request->user()->isUser() && in_array($request->status, ['to-pay', 'confirmed'], true)) {
                $query->where('status', 'confirmed');
                $verified = fn ($payments) => $payments->where('status', 'paid')->where('amount', '>', 0);
                if ($request->status === 'to-pay') {
                    $query->where(fn ($bookings) => $bookings->whereNull('payment_method')->orWhere('payment_method', '!=', 'cash'))
                        ->whereDoesntHave('payments', $verified);
                } else {
                    $query->where(fn ($bookings) => $bookings->where('payment_method', 'cash')->orWhereHas('payments', $verified));
                }
            } else {
                $query->where('status', $request->status);
            }
        }

        if ($request->filled('q')) {
            $query->where(function ($q) use ($request) {
                $q->where('guest_name', 'like', '%'.$request->q.'%')
                    ->orWhere('guest_email', 'like', '%'.$request->q.'%');
            });
        }

        $bookings = $query->latest()->paginate(10)->withQueryString();
        $isCustomer = $request->user()->isUser();

        return view('bookings.index', compact('bookings', 'isCustomer'));
    }

    public function create(Request $request): View
    {
        $request->validate([
            'resource_id' => ['nullable', 'integer', Rule::exists('resources', 'id')->where('is_active', true)],
            'units' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        $selectedResourceId = $request->integer('resource_id');
        $request->validate(['check_in' => ['nullable', 'required_with:check_out', 'date_format:Y-m-d'], 'check_out' => ['nullable', 'required_with:check_in', 'date_format:Y-m-d', 'after_or_equal:check_in']]);
        $resources = $request->filled('check_in')
            ? Resource::availableBetween($request->check_in, $request->check_out, null, $request->integer('units', 1))->orderBy('name')->get()
            : Resource::where('is_active', true)->where('status', 'available')->orderBy('name')->get();

        $guest = $request->filled('guest_id') ? Customer::findOrFail($request->integer('guest_id')) : null;

        return view('bookings.create', ['resources' => $resources, 'selectedResourceId' => $selectedResourceId, 'policies' => ResortSetting::values(), 'guest' => $guest, 'customerAccounts' => User::where('role', 'user')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email'])]);
    }

    public function store(Request $request, BookingWorkflow $workflow): RedirectResponse
    {
        $validated = $request->validate([
            'resource_id' => ['required', 'integer', 'exists:resources,id'],
            'units' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'guest_name' => ['required', 'string', 'max:255'],
            'guest_email' => ['required', 'email', 'max:255'],
            'guest_phone' => ['required', 'string', 'max:11', 'regex:/^[0-9]+$/'],
            'guest_address' => ['required', 'string', 'max:2000'],
            'payment_method' => ['required', 'in:cash,gcash,bank_transfer,card'],
            'guests' => ['required', 'integer', 'min:1', 'max:10000'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'user')->where('is_active', true)],
            'privacy_consent' => ['accepted'],
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after_or_equal:check_in'],
            'source' => ['nullable', 'in:walkin,online,phone'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $validated['source'] = $request->user()->isUser() ? 'online' : ($validated['source'] ?? 'walkin');
        $booking = $workflow->create($validated, $request->user());

        return redirect()->route('bookings.show', $booking)->with('status', 'Pending booking created. Confirm the booking to send the customer their payment instructions.');
    }

    public function show(Booking $booking, PayMongoCheckoutService $checkout): View
    {
        abort_if(Auth::user()->isUser() && ! $booking->belongsToCustomer(Auth::user()), 404);

        $booking->load('resource', 'payments', 'creator');

        $paidAmount = (float) $booking->payments->where('status', 'paid')->sum('amount');
        $pendingAmount = (float) $booking->payments->where('status', 'pending')->sum('amount');
        $balance = max(0, round((float) $booking->total_amount - $paidAmount, 2));
        $availableToSubmit = max(0, round($balance - $pendingAmount, 2));

        $paymentAccounts = [
            'gcash' => ResortSetting::paymentAccount('gcash'),
            'bank_transfer' => ResortSetting::paymentAccount('bank_transfer'),
        ];

        $gatewayEnabled = $checkout->isConfigured();

        return view('bookings.show', compact('booking', 'paidAmount', 'pendingAmount', 'balance', 'availableToSubmit', 'paymentAccounts', 'gatewayEnabled'));
    }

    public function edit(Booking $booking): View
    {
        $resources = Resource::where('is_active', true)->get();

        return view('bookings.edit', compact('booking', 'resources'));
    }

    public function update(Request $request, Booking $booking, BookingWorkflow $workflow): RedirectResponse
    {
        abort_if($request->user()->isUser() && ! $booking->belongsToCustomer($request->user()), 404);
        $validated = $request->validate([
            'status' => ['sometimes', 'required', 'in:pending,confirmed,checked-in,checked-out,cancelled,completed'],
            'units' => ['sometimes', 'required', 'integer', 'min:1', 'max:10000'],
            'check_in' => ['required_with:check_out', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required_with:check_in', 'date_format:Y-m-d', 'after_or_equal:check_in'],
            'guest_name' => ['sometimes', 'required', 'string', 'max:255'],
            'guest_email' => ['sometimes', 'required', 'email', 'max:255'],
            'guest_phone' => ['sometimes', 'nullable', 'string', 'max:11', 'regex:/^[0-9]+$/'],
            'guest_address' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'cancellation_reason' => $request->user()->isUser()
                ? ['nullable', 'string', 'max:2000']
                : ['required_if:status,cancelled', 'nullable', 'string', 'max:2000'],
        ]);
        $workflow->update($booking, $validated, $request->user());

        return redirect()->route('bookings.index')->with('status', 'Booking updated successfully.');
    }

    public function cancel(Request $request, Booking $booking, BookingWorkflow $workflow): RedirectResponse
    {
        abort_if($request->user()->isUser() && ! $booking->belongsToCustomer($request->user()), 404);
        $validated = $request->validate([
            'cancellation_reason' => $request->user()->isUser()
                ? ['nullable', 'string', 'max:2000']
                : ['required', 'string', 'max:2000'],
        ]);
        $workflow->update($booking, ['status' => 'cancelled'] + $validated, $request->user());

        return back()->with('status', 'Booking cancelled successfully.');
    }

    public function reschedule(Request $request, Booking $booking, BookingWorkflow $workflow): RedirectResponse
    {
        abort_if($request->user()->isUser() && ! $booking->belongsToCustomer($request->user()), 404);
        $validated = $request->validate([
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after_or_equal:check_in'],
        ]);
        $workflow->update($booking, $validated, $request->user());

        return back()->with('status', 'Booking rescheduled successfully.');
    }

    public function destroy(Request $request, Booking $booking, BookingWorkflow $workflow): RedirectResponse
    {
        abort_if($request->user()->isUser() && ! $booking->belongsToCustomer($request->user()), 404);
        $validated = $request->validate([
            'cancellation_reason' => $request->user()->isUser()
                ? ['nullable', 'string', 'max:2000']
                : ['required', 'string', 'max:2000'],
        ]);
        $workflow->update($booking, ['status' => 'cancelled'] + $validated, $request->user());

        return redirect()->route('bookings.index')->with('status', 'Booking cancelled; payment and audit records were retained.');
    }
}
