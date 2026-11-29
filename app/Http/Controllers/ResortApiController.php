<?php

namespace App\Http\Controllers;

use App\BookingWorkflow;
use App\Jobs\DeliverBookingNotification;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\NotificationDelivery;
use App\Models\Payment;
use App\Models\ResortSetting;
use App\Models\Resource;
use App\Models\ResourceImage;
use App\Models\User;
use App\Services\LoginOtp;
use App\Services\RecordPaymentRefund;
use App\SmsGateway;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResortApiController extends Controller
{
    public function session(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user(), 'policies' => ResortSetting::values(), 'csrf' => csrf_token()]);
    }

    public function login(Request $request, LoginOtp $otp): JsonResponse|RedirectResponse
    {
        return app(AuthController::class)->login($request, $otp);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['csrf' => csrf_token()]);
    }

    public function resources(Request $request): JsonResponse
    {
        $data = $request->validate([
            'check_in' => ['nullable', 'required_with:check_out', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['nullable', 'required_with:check_in', 'date_format:Y-m-d', 'after_or_equal:check_in'],
            'guests' => ['nullable', 'integer', 'min:1'], 'min_price' => ['nullable', 'numeric', 'min:0'],
            'units' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'max_price' => ['nullable', 'numeric', 'min:0'], 'type' => ['nullable', 'in:Room,Cottage,Function Hall,Pool'],
            'q' => ['nullable', 'string', 'max:255'],
        ]);
        $query = Resource::with('images')->where('status', '!=', 'archived');
        if (! $request->user() || $request->user()->isUser() || ! $request->boolean('all')) {
            $query->where('is_active', true)->whereNotIn('status', ['maintenance', 'archived']);
        }
        if (! empty($data['check_in'])) {
            $query->availableBetween($data['check_in'], $data['check_out'], null, (int) ($data['units'] ?? 1));
        }
        if (! empty($data['guests'])) {
            $query->where(fn ($query) => $query->whereNull('capacity')->orWhere('capacity', '>=', $data['guests']));
        }
        foreach (['min_price' => '>=', 'max_price' => '<='] as $key => $operator) {
            if (isset($data[$key])) {
                $query->where('rate', $operator, $data[$key]);
            }
        }
        if (! empty($data['type'])) {
            $query->where('type', $data['type']);
        }
        if (! empty($data['q'])) {
            $query->where('name', 'like', '%'.$data['q'].'%');
        }

        return response()->json($query->orderBy('name')->paginate(10)->withQueryString());
    }

    public function saveResource(Request $request, BookingWorkflow $workflow, ?Resource $resource = null): JsonResponse
    {
        Gate::authorize($resource ? 'update' : 'create', $resource ?? Resource::class);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'type' => ['required', 'in:Room,Cottage,Function Hall,Pool'],
            'description' => ['required', 'string', 'max:10000'], 'capacity' => ['present', 'nullable', 'integer', 'between:1,10000'],
            'quantity' => ['sometimes', 'required_if:type,Cottage', 'integer', 'min:1', 'max:10000'],
            'rate' => ['required', 'numeric', 'between:0,9999999.99', 'decimal:0,2'],
            'amenities' => ['nullable', 'array', 'max:50'], 'amenities.*' => ['string', 'max:150'],
            'status' => ['required', 'in:available,maintenance'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'gallery' => ['nullable', 'array'],
            'gallery.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('uploads/resources', 'public');
        }
        $data['is_active'] = true;
        $data['quantity'] = $data['type'] === 'Cottage' ? (int) ($data['quantity'] ?? 1) : 1;
        unset($data['gallery']);
        $resource = DB::transaction(function () use ($resource, $data, $request): Resource {
            if ($resource) {
                Resource::whereKey($resource->id)->lockForUpdate()->firstOrFail();
                $resource->update($data);
            } else {
                $resource = Resource::create($data);
            }
            foreach ($request->file('gallery', []) as $image) {
                $resource->images()->create(['path' => $image->store('uploads/resources', 'public')]);
            }
            $this->audit($request, 'resource_saved', $resource);

            return $resource;
        });
        $workflow->syncAvailability($resource->refresh());

        return response()->json($resource->load('images'));
    }

    public function deleteResource(Request $request, Resource $resource): JsonResponse
    {
        Gate::authorize('delete', $resource);
        DB::transaction(function () use ($request, $resource): void {
            Resource::whereKey($resource->id)->lockForUpdate()->firstOrFail();
            if ($resource->bookings()->whereIn('status', ['pending', 'confirmed', 'checked-in'])->whereDate('check_out', '>=', today())->exists()) {
                throw ValidationException::withMessages(['resource' => 'Cannot remove this space: upcoming bookings exist. Cancel or complete them first.']);
            }
            if ($resource->bookings()->exists()) {
                throw ValidationException::withMessages(['resource' => 'Cannot delete this space because it has booking history.']);
            }
            $this->audit($request, 'resource_removed', $resource);
            $resource->delete();
        });

        return response()->json(['message' => 'Listing deleted successfully.']);
    }

    public function deleteImage(Resource $resource, ResourceImage $image): JsonResponse
    {
        Gate::authorize('update', $resource);
        abort_unless($image->resource_id === $resource->id, 404);
        Storage::disk('public')->delete($image->path);
        $image->delete();

        return response()->json(['message' => 'Gallery image removed.']);
    }

    public function customers(Request $request): JsonResponse
    {
        return response()->json(Customer::withCount('bookings')
            ->when($request->filled('q'), fn ($query) => $query->where(function ($query) use ($request): void {
                $query->where('name', 'like', '%'.$request->string('q').'%')->orWhere('email', 'like', '%'.$request->string('q').'%');
            }))->orderBy('name')->paginate(10)->withQueryString());
    }

    public function saveCustomer(Request $request, ?Customer $customer = null): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:11', 'regex:/^[0-9]+$/'], 'address' => ['nullable', 'string', 'max:2000']]);
        $customer ? $customer->update($data) : $customer = Customer::create($data);
        $this->audit($request, 'customer_saved', $customer);

        return response()->json($customer);
    }

    public function bookings(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'in:pending,confirmed,checked-in,checked-out,cancelled,completed'],
            'customer_id' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:255']]);
        $query = Booking::with(['resource:id,name,type', 'latestPayment:id,booking_id,method,status'])
            ->withSum(['payments as paid_amount' => fn ($query) => $query->where('status', 'paid')], 'amount')
            ->withSum(['payments as pending_payment_amount' => fn ($query) => $query->where('status', 'pending')], 'amount');
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->integer('customer_id'));
        }
        if ($request->filled('q')) {
            $query->where(function ($query) use ($request): void {
                $query->where('guest_name', 'like', '%'.$request->q.'%')->orWhere('reference', 'like', '%'.$request->q.'%');
            });
        }

        return response()->json($query->latest('id')->paginate(10)->withQueryString());
    }

    public function booking(Booking $booking): JsonResponse
    {
        return response()->json($booking->load('resource', 'payments', 'customer'));
    }

    public function storeBooking(Request $request, BookingWorkflow $workflow): JsonResponse
    {
        $data = $request->validate(PublicBookingController::rules());
        $booking = $workflow->create($data + ['source' => 'walkin'], $request->user());

        return response()->json($booking->load('resource'), 201);
    }

    public function updateBooking(Request $request, Booking $booking, BookingWorkflow $workflow): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'required', 'in:pending,confirmed,checked-in,checked-out,cancelled,completed'],
            'check_in' => ['required_with:check_out', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required_with:check_in', 'date_format:Y-m-d', 'after_or_equal:check_in'],
            'guests' => ['sometimes', 'required', 'integer', 'min:1'],
            'units' => ['sometimes', 'required', 'integer', 'min:1', 'max:10000'],
            'guest_name' => ['sometimes', 'required', 'string', 'max:255'],
            'guest_email' => ['sometimes', 'required', 'email', 'max:255'],
            'guest_phone' => ['sometimes', 'required', 'string', 'max:11', 'regex:/^[0-9]+$/'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'cancellation_reason' => ['required_if:status,cancelled', 'nullable', 'string', 'max:2000'],
        ]);

        return response()->json($workflow->update($booking, $data, $request->user()));
    }

    public function payments(Request $request): JsonResponse
    {
        return response()->json(Payment::with('booking:id,reference,guest_name,total_amount')
            ->when($request->filled('q'), fn ($query) => $query->where(function ($query) use ($request): void {
                $query->where('reference', 'like', '%'.$request->string('q').'%')->orWhereHas('booking', fn ($booking) => $booking->where('reference', 'like', '%'.$request->string('q').'%')->orWhere('guest_name', 'like', '%'.$request->string('q').'%'));
            }))
            ->when($request->filled('booking_id'), fn ($query) => $query->where('booking_id', $request->integer('booking_id')))
            ->latest('id')->paginate(10)->withQueryString()->through(fn (Payment $payment): array => $payment->toArray() + ['receipt_url' => $payment->receipt_path ? route('payments.receipt', $payment) : null]));
    }

    public function storePayment(Request $request): JsonResponse
    {
        if (is_string($request->input('reference'))) {
            $request->merge(['reference' => strtoupper(preg_replace('/[\s-]+/', '', trim($request->input('reference'))))]);
        }
        $data = $request->validate([
            'booking_id' => ['required', 'integer', 'exists:bookings,id'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999.99'],
            'method' => ['required', 'in:cash,gcash,bank_transfer,card'],
            'reference' => ['required_if:method,gcash,bank_transfer,card', 'nullable', 'string', 'max:120', 'regex:/^[A-Z0-9\- ]+$/', Rule::unique('payments')->where('method', is_string($request->input('method')) ? $request->input('method') : '')],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        $payment = DB::transaction(function () use ($data, $request): Payment {
            $booking = Booking::lockForUpdate()->findOrFail($data['booking_id']);
            if (! in_array($booking->status, ['pending', 'confirmed', 'checked-in'], true)) {
                throw ValidationException::withMessages(['booking_id' => 'Payments can only be recorded for pending or active bookings.']);
            }
            if ($booking->payments()->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['booking_id' => 'Resolve the submitted transfer before recording a cash payment.']);
            }
            $reserved = $booking->payments()->whereIn('status', ['paid', 'pending'])->sum('amount');
            if ((int) round($reserved * 100) + (int) round($data['amount'] * 100) > (int) round($booking->total_amount * 100)) {
                throw ValidationException::withMessages(['amount' => 'Amount exceeds balance, including unverified payments.']);
            }
            if (! $booking->payment_method) {
                $booking->update(['payment_method' => $data['method']]);
            }
            $payment = Payment::create(array_replace($data, ['status' => $data['method'] === 'cash' ? 'paid' : 'pending', 'paid_at' => $data['method'] === 'cash' ? $data['paid_at'] : null, 'submitted_by' => $request->user()->id]));
            $this->audit($request, 'payment_recorded', $payment);
            $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => 'payment recorded']);
            DeliverBookingNotification::dispatch($delivery->id)->afterCommit();

            return $payment;
        }, 3);

        return response()->json($payment, 201);
    }

    public function reviewPayment(Request $request, Payment $payment, RecordPaymentRefund $refund): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:paid,failed,refunded'], 'review_notes' => ['required', 'string', 'max:2000']]);
        abort_if($data['status'] === 'refunded' && ! $request->user()->isOwner(), 403);
        if ($data['status'] === 'refunded') {
            $refundData = $request->validate(['current_password' => ['required', 'current_password'], 'refund_reference' => ['required', 'string', 'max:120', 'regex:/^[a-zA-Z0-9\- ]+$/']]);

            return response()->json($refund->record($payment, $request->user(), $refundData['refund_reference'], $data['review_notes']));
        }
        DB::transaction(function () use ($request, $payment, $data): void {
            $booking = Booking::lockForUpdate()->findOrFail($payment->booking_id);
            $payment->refreshForUpdate();
            if ($payment->provider_session_id) {
                throw ValidationException::withMessages(['status' => 'Provider payments must be verified by the payment provider.']);
            }
            if (($data['status'] === 'refunded' && $payment->status !== 'paid') || ($data['status'] !== 'refunded' && $payment->status !== 'pending')) {
                throw ValidationException::withMessages(['status' => 'This payment cannot be changed to that status.']);
            }
            if ($data['status'] === 'paid' && (! in_array($booking->status, ['pending', 'confirmed', 'checked-in'], true) || $booking->payments()->where('status', 'paid')->sum('amount') + $payment->amount > $booking->total_amount)) {
                throw ValidationException::withMessages(['status' => 'Verify the received transfer for a pending or active booking before marking it paid.']);
            }
            $payment->update($data + ['reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'paid_at' => $data['status'] === 'paid' ? today() : $payment->paid_at]);
            $this->audit($request, 'payment_'.$data['status'], $payment);
        }, 3);

        return response()->json($payment);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $rooms = Resource::where('type', 'Room')->where('is_active', true)->count();
        $available = Resource::where('type', 'Room')->available()->count();
        $counts = Booking::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $metrics = ['Total Rooms' => $rooms, 'Available Rooms' => $available, 'Booked Rooms' => Resource::where('type', 'Room')->whereHas('bookings', fn ($query) => $query->whereIn('status', ['pending', 'confirmed', 'checked-in'])->overlapping(today()->toDateString(), today()->addDay()->toDateString()))->count(),
            'Total Reservations' => $counts->sum(), 'Pending Bookings' => $counts['pending'] ?? 0,
            'Confirmed Bookings' => $counts['confirmed'] ?? 0, 'Cancelled Bookings' => $counts['cancelled'] ?? 0,
            "Today's Check-ins" => Booking::whereDate('check_in', today())->whereIn('status', ['pending', 'confirmed', 'checked-in'])->count(),
            "Today's Check-outs" => Booking::whereDate('check_out', today())->whereIn('status', ['confirmed', 'checked-in', 'checked-out'])->count()];
        if (! $request->user()->isStaff()) {
            $metrics['Recorded Revenue'] = Payment::where('status', 'paid')->sum('amount');
        }
        $activity = Booking::where('created_at', '>=', today()->subDays(13))->selectRaw('DATE(created_at) as date, COUNT(*) as total')->groupByRaw('DATE(created_at)')->orderBy('date')->get();

        return response()->json(['metrics' => $metrics, 'activity' => $activity,
            'revenue' => $request->user()->isStaff() ? [] : Payment::where('status', 'paid')->where('paid_at', '>=', today()->subDays(13))->selectRaw('paid_at as date, SUM(amount) as total')->groupBy('paid_at')->orderBy('paid_at')->get(),
            'recent' => Booking::with('resource')->latest('id')->limit(6)->get(),
            'upcoming' => Booking::with('resource')->where('check_in', '>=', today())->whereIn('status', ['pending', 'confirmed'])->orderBy('check_in')->limit(6)->get()]);
    }

    public function reports(Request $request): JsonResponse|StreamedResponse
    {
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'type' => ['required', 'in:daily,weekly,monthly,available,booked,cancelled,payments,revenue,occupancy'], 'q' => ['nullable', 'string', 'max:255']]);
        $start = CarbonImmutable::parse($data['from']);
        $end = CarbonImmutable::parse($data['to']);
        if ($start->diffInDays($end) > 366) {
            throw ValidationException::withMessages(['to' => 'Choose a report period of no more than 366 days.']);
        }
        $query = Booking::with('resource')->whereDate('check_in', '>=', $data['from'])->whereDate('check_in', '<=', $data['to']);
        if ($request->filled('q')) {
            $query->where('guest_name', 'like', '%'.$data['q'].'%');
        }
        $rows = match ($data['type']) {
            'available' => Resource::availableBetween($data['from'], $data['to'])->get(),
            'booked' => Booking::with('resource')->whereIn('status', ['pending', 'confirmed', 'checked-in'])->overlapping($data['from'], $data['to'])->get(),
            'occupancy' => Booking::with('resource')->whereHas('resource', fn ($query) => $query->where('type', 'Room')->where('is_active', true))->whereIn('status', ['confirmed', 'checked-in', 'checked-out', 'completed'])->overlapping($data['from'], $data['to'])->get(),
            'cancelled' => $query->where('status', 'cancelled')->get(),
            'payments', 'revenue' => Payment::with('booking:id,reference,guest_name')->whereBetween('paid_at', [$data['from'], $data['to']])->when($data['type'] === 'revenue', fn ($query) => $query->where('status', 'paid'))->get(),
            default => $query->orderBy('check_in')->get(),
        };
        if ($request->filled('q')) {
            $term = mb_strtolower($data['q']);
            $rows = $rows->filter(fn ($row): bool => str_contains(mb_strtolower(implode(' ', [$row->name ?? '', $row->reference ?? '', $row->guest_name ?? '', $row instanceof Payment ? $row->booking?->guest_name : ''])), $term))->values();
        }
        $revenue = Payment::where('status', 'paid')->whereBetween('paid_at', [$data['from'], $data['to']])->sum('amount');
        if ($data['type'] === 'revenue') {
            $revenue = $rows->sum('amount');
        }
        $occupancy = null;
        if ($data['type'] === 'occupancy') {
            $resourceIds = Resource::where('type', 'Room')->where('is_active', true)->pluck('id');
            $stays = Booking::whereIn('resource_id', $resourceIds)->whereIn('status', ['confirmed', 'checked-in', 'checked-out', 'completed'])
                ->overlapping($data['from'], $data['to'])->get();
            $nights = max(1, (int) $start->diffInDays($end));
            $occupied = 0;
            for ($day = 0; $day < $nights; $day++) {
                $date = $start->addDays($day)->toDateString();
                $occupied += $stays->filter(fn ($stay): bool => $stay->check_in->toDateString() <= $date && ($stay->check_out->toDateString() > $date || ($stay->check_in->toDateString() === $date && $stay->check_in->toDateString() === $stay->check_out->toDateString())))->unique('resource_id')->count();
            }
            $capacity = $resourceIds->count() * $nights;
            $occupancy = ['room_nights' => $capacity, 'occupied_nights' => $occupied, 'percent' => $capacity ? round($occupied / $capacity * 100, 2) : 0];
        }
        $groups = $rows->groupBy(function ($row) use ($data): string {
            $date = $row->check_in ?? $row->paid_at ?? $row->created_at;

            return match ($data['type']) {
                'weekly' => $date->format('o-\\WW'), 'monthly' => $date->format('Y-m'), default => $date?->format('Y-m-d') ?? 'Unknown',
            };
        })->map(fn ($group) => $group->count());
        if ($request->input('format') === 'csv') {
            return response()->streamDownload(function () use ($rows): void {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['ID', 'Reference / Name', 'Status', 'Amount / Rate', 'Check-in / Payment date', 'Check-out']);
                foreach ($rows as $row) {
                    $cells = [$row->id, $row->reference ?? $row->name ?? '', $row->status ?? '', $row->amount ?? $row->total_amount ?? $row->rate ?? '', (string) ($row->check_in ?? $row->paid_at ?? ''), (string) ($row->check_out ?? '')];
                    fputcsv($handle, array_map(fn ($cell) => is_string($cell) && preg_match('/^[=+@\-\t\r]/', $cell) ? "'".$cell : $cell, $cells));
                }
                fclose($handle);
            }, 'resort-'.$data['type'].'.csv');
        }

        return response()->json(['rows' => $rows, 'revenue' => number_format((float) $revenue, 2, '.', ''), 'groups' => $groups, 'occupancy' => $occupancy]);
    }

    public function users(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        return response()->json(User::when($request->user()->isManager(), fn ($query) => $query->whereIn('role', ['staff', 'user']))->when($request->filled('q'), fn ($query) => $query->where(function ($query) use ($request): void {
            $query->where('name', 'like', '%'.$request->string('q').'%')->orWhere('email', 'like', '%'.$request->string('q').'%')->orWhere('username', 'like', '%'.$request->string('q').'%');
        }))->orderBy('name')->paginate(10)->withQueryString());
    }

    public function saveUser(Request $request, ?User $user = null): JsonResponse
    {
        Gate::authorize($user ? 'update' : 'create', $user ?? User::class);
        abort_if($request->user()->isManager() && ! in_array($request->input('role'), ['staff', 'user'], true), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'username' => ['required', 'alpha_dash:ascii', 'max:255', Rule::unique('users')->ignore($user)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'role' => ['required', 'in:owner,manager,staff,user'], 'is_active' => ['required', 'boolean'],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:12', 'confirmed'],
        ]);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user = DB::transaction(function () use ($request, $user, $data): User {
            $owners = User::where('role', 'owner')->where('is_active', true)->lockForUpdate()->get();
            if ($user && $owners->contains('id', $user->id) && $owners->count() <= 1 && ($data['role'] !== 'owner' || ! $data['is_active'])) {
                throw ValidationException::withMessages(['role' => 'The last active owner must remain active with the owner role.']);
            }
            if ($user) {
                $user->update($data);
                DB::table('sessions')->where('user_id', $user->id)->delete();
                $user->forceFill(['remember_token' => Str::random(60)])->save();
            } else {
                $user = User::create($data);
            }
            $this->audit($request, 'user_saved', $user);

            return $user;
        });

        return response()->json($user);
    }

    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'resort_name' => ['required', 'string', 'max:255'], 'introduction' => ['required', 'string', 'max:5000'],
            'contact_email' => ['nullable', 'email', 'max:255'], 'contact_phone' => ['nullable', 'string', 'max:11', 'regex:/^[0-9]+$/'],
            'address' => ['nullable', 'string', 'max:2000'],
            'check_in_time' => ['required', 'date_format:H:i'], 'check_out_time' => ['required', 'date_format:H:i'],
            'cancellation_notice_hours' => ['required', 'integer', 'between:0,8760'], 'reschedule_notice_hours' => ['required', 'integer', 'between:0,8760'],
            'booking_terms' => ['required', 'string', 'max:10000'], 'cancellation_policy' => ['required', 'string', 'max:10000'],
            'rescheduling_policy' => ['required', 'string', 'max:10000'], 'privacy_notice' => ['required', 'string', 'max:10000'],
            'gcash_account_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'gcash_number' => ['sometimes', 'nullable', 'regex:/^09[0-9]{9}$/'],
            'bank_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'bank_account_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'bank_account_number' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
        DB::transaction(function () use ($data, $request): void {
            foreach ($data as $key => $value) {
                ResortSetting::updateOrCreate(['key' => $key], ['value' => $value]);
            }
            $this->audit($request, 'policies_updated', $request->user());
        });

        return response()->json(ResortSetting::values());
    }

    public function activity(Request $request): JsonResponse
    {
        return response()->json(Activity::with('user:id,name')->when($request->filled('q'), fn ($query) => $query->where(function ($query) use ($request): void {
            $query->where('type', 'like', '%'.$request->string('q').'%')->orWhere('description', 'like', '%'.$request->string('q').'%');
        }))->latest('id')->paginate(10)->withQueryString());
    }

    public function notifications(Request $request): JsonResponse
    {
        return response()->json(NotificationDelivery::with('booking:id,reference')->when($request->filled('q'), fn ($query) => $query->where(function ($query) use ($request): void {
            $query->where('event', 'like', '%'.$request->string('q').'%')->orWhere('status', 'like', '%'.$request->string('q').'%')->orWhereHas('booking', fn ($booking) => $booking->where('reference', 'like', '%'.$request->string('q').'%'));
        }))->latest('id')->paginate(10)->withQueryString());
    }

    public function retryNotification(Request $request, NotificationDelivery $delivery): JsonResponse
    {
        DB::transaction(function () use ($request, $delivery): void {
            $delivery->refreshForUpdate();
            if (! in_array($delivery->status, ['failed', 'not_configured'], true)) {
                throw ValidationException::withMessages(['status' => 'Only failed or unconfigured notifications may be retried.']);
            }
            $delivery->update(['status' => 'queued', 'error' => null]);
            DeliverBookingNotification::dispatch($delivery->id)->afterCommit();
            $this->audit($request, 'notification_retried', $delivery);
        });

        return response()->json($delivery);
    }

    public function refreshNotification(NotificationDelivery $delivery, SmsGateway $gateway): JsonResponse
    {
        abort_unless($delivery->channel === 'sms', 422, 'Only SMS provider status can be refreshed.');
        $gateway->refresh($delivery);

        return response()->json($delivery);
    }

    private function audit(Request $request, string $action, Model $model): void
    {
        $changes = array_intersect_key($model->wasRecentlyCreated ? $model->getAttributes() : $model->getChanges(), array_flip(['status', 'rate', 'capacity', 'type', 'is_active', 'role', 'check_in', 'check_out', 'guests']));
        Activity::create(['user_id' => $request->user()?->id, 'type' => $action, 'description' => $action.' #'.$model->id.' '.json_encode($changes),
            'subject_type' => $model::class, 'subject_id' => $model->id]);
    }
}
