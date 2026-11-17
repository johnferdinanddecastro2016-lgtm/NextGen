<?php

namespace App;

use App\Jobs\DeliverBookingNotification;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\NotificationDelivery;
use App\Models\ResortSetting;
use App\Models\Resource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingWorkflow
{
    /** @param array<string, mixed> $data */
    public function create(array $data, ?User $actor): Booking
    {
        abort_unless($actor && in_array($actor->role, ['staff', 'owner', 'manager'], true), 403, 'Please contact resort staff to create a booking.');

        return $this->createBooking($data, $actor);
    }

    /** @param array<string, mixed> $data */
    public function createForCustomer(array $data, ?User $actor): Booking
    {
        abort_unless($actor?->isUser(), 403, 'Only customer accounts may use Book now.');
        if ($actor->isUser() && ! $actor->email_verified_at) {
            throw ValidationException::withMessages(['guest_email' => 'Complete email OTP verification before booking. Sign out and sign in again.']);
        }
        $data = array_intersect_key($data, array_flip([
            'resource_id', 'guest_name', 'guest_email', 'guest_phone', 'guest_address',
            'check_in', 'check_out', 'guests', 'units', 'payment_method', 'notes', 'privacy_consent',
        ]));
        $data['source'] = 'online';
        $data['customer_user_id'] = $actor?->isUser() ? $actor->id : null;
        if ($actor->isUser()) {
            $data['guest_email'] = $actor->email;
        }

        return $this->createBooking($data, $actor);
    }

    /** @param array<string, mixed> $data */
    private function createBooking(array $data, ?User $actor): Booking
    {
        if (empty($data['privacy_consent'])) {
            throw ValidationException::withMessages(['privacy_consent' => 'Record the guest consent before creating the booking.']);
        }
        unset($data['privacy_consent']);
        $data['privacy_consented_at'] = now();

        return DB::transaction(function () use ($data, $actor): Booking {
            $resource = $this->lockResource((int) $data['resource_id']);
            if ($resource->capacity !== null && ($data['guests'] ?? 1) > $resource->capacity) {
                throw ValidationException::withMessages(['guests' => 'Guest count exceeds the capacity of this space.']);
            }
            $units = (int) ($data['units'] ?? 1);
            $this->assertAvailable($resource, $data['check_in'], $data['check_out'], null, $units);
            $customer = isset($data['customer_id']) ? Customer::findOrFail($data['customer_id']) : Customer::create([
                'name' => $data['guest_name'], 'email' => $data['guest_email'],
                'phone' => $data['guest_phone'] ?? null, 'address' => $data['guest_address'] ?? null,
            ]);
            $data['customer_id'] = $customer->id;
            $data['units'] = $units;
            $total = $this->total($resource, $data['check_in'], $data['check_out'], $units);
            $booking = Booking::create($data + [
                'status' => 'pending', 'total_amount' => $total,
                'deposit_amount' => round($total * config('resort.deposit_percentage') / 100, 2),
                'created_by' => $actor?->id,
            ]);
            $this->syncAvailability($resource);
            $this->record($booking, $actor, 'booking_created', 'Created booking');
            $this->notify($booking, 'pending');

            return $booking;
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function update(Booking $booking, array $data, ?User $actor): Booking
    {
        return DB::transaction(function () use ($booking, $data, $actor): Booking {
            $resource = $this->lockResource($booking->resource_id);
            $booking->refreshForUpdate();
            $status = $data['status'] ?? $booking->status;
            $statusChanged = $status !== $booking->status;
            $newlyConfirmed = $status === 'confirmed' && $booking->status !== 'confirmed';
            $checkIn = $data['check_in'] ?? $booking->check_in->toDateString();
            $checkOut = $data['check_out'] ?? $booking->check_out->toDateString();
            $rescheduling = $checkIn !== $booking->check_in->toDateString() || $checkOut !== $booking->check_out->toDateString();
            $units = (int) ($data['units'] ?? $booking->units);
            $quantityChanging = $units !== $booking->units;
            if ($status === 'cancelled' && $actor && ! $actor->isUser() && blank($data['cancellation_reason'] ?? null)) {
                throw ValidationException::withMessages(['cancellation_reason' => 'Please provide a reason for cancelling this booking.']);
            }
            if ($status !== 'cancelled') {
                unset($data['cancellation_reason']);
            }
            if (in_array($booking->status, ['cancelled', 'completed'], true) && ($status !== $booking->status || $rescheduling || $quantityChanging)) {
                throw ValidationException::withMessages(['status' => 'Cancelled or completed bookings cannot be changed.']);
            }
            $transitions = [
                'pending' => ['confirmed', 'cancelled'],
                'confirmed' => ['checked-in', 'cancelled', 'completed'],
                'checked-in' => ['checked-out'], 'checked-out' => ['completed'],
                'cancelled' => [], 'completed' => [],
            ];
            if ($status !== $booking->status && ! in_array($status, $transitions[$booking->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => 'This booking status transition is not allowed.']);
            }
            if ($resource->capacity !== null && ($data['guests'] ?? $booking->guests) > $resource->capacity) {
                throw ValidationException::withMessages(['guests' => 'Guest count exceeds the capacity of this space.']);
            }
            if ($rescheduling && in_array($booking->status, ['checked-in', 'checked-out'], true)) {
                throw ValidationException::withMessages(['check_in' => 'An arrived or departed stay cannot be rescheduled.']);
            }
            $isCustomer = ! $actor || $actor->isUser();
            if ($isCustomer) {
                if ($status !== $booking->status && $status !== 'cancelled') {
                    abort(403);
                }
                unset($data['guest_name'], $data['guest_email'], $data['guest_phone'], $data['guest_address']);
            }
            $ownerOverride = false;
            if ($rescheduling || $status === 'cancelled') {
                $settings = ResortSetting::values();
                $policyKey = ($status === 'cancelled' ? 'cancellation' : 'reschedule').'_notice_hours';
                $storedNotice = ResortSetting::where('key', $policyKey)->value('value');
                $notice = $storedNotice ?? config('resort.'.$policyKey) ?? $settings[$policyKey];
                $checkInTime = ResortSetting::where('key', 'check_in_time')->value('value') ?? config('resort.check_in_time') ?: $settings['check_in_time'];
                $deadline = CarbonImmutable::parse($booking->check_in->toDateString().' '.$checkInTime);
                $outsidePolicy = $deadline->isPast() || ($notice !== null && now()->diffInHours($deadline, false) < (int) $notice);
                $enforcePolicy = $isCustomer || (! $actor->isOwner() && ($storedNotice !== null || config('resort.'.$policyKey) !== null));
                $ownerOverride = $outsidePolicy && $actor?->isOwner();
                if ($enforcePolicy && $outsidePolicy) {
                    throw ValidationException::withMessages(['check_in' => 'This booking is outside the allowed change period. Please contact the resort.']);
                }
            }
            if ($status !== 'cancelled' && ($rescheduling || $quantityChanging || $status === 'confirmed')) {
                $this->assertAvailable($resource, $checkIn, $checkOut, $booking->id, $units);
            }
            if ($rescheduling || $quantityChanging) {
                $data['total_amount'] = $this->total($resource, $checkIn, $checkOut, $units);
                $paid = $booking->payments()->whereIn('status', ['paid', 'pending'])->sum('amount');
                if ($paid > $data['total_amount']) {
                    throw ValidationException::withMessages(['check_out' => 'The revised rate is below payments already recorded or awaiting verification. Contact the resort to arrange the adjustment.']);
                }
                $data['deposit_amount'] = round($data['total_amount'] * config('resort.deposit_percentage') / 100, 2);
            }
            if ($status !== $booking->status && in_array($status, ['checked-in', 'checked-out', 'completed'], true)) {
                $paid = (float) $booking->payments()->where('status', 'paid')->sum('amount');
                $total = (float) ($data['total_amount'] ?? $booking->total_amount);
                if (round($paid, 2) < $total || $booking->payments()->where('status', 'pending')->exists()) {
                    throw ValidationException::withMessages(['status' => 'Verify all payments and settle the full balance before check-in, check-out, or completion.']);
                }
            }
            $booking->update($data);
            $customerAccount = $booking->notificationCustomer();
            if ($newlyConfirmed && $customerAccount) {
                $method = match ($booking->payment_method) {
                    'gcash' => 'GCash', 'bank_transfer' => 'Bank Transfer', 'card' => 'Card', default => 'Cash',
                };
                $paid = (float) $booking->payments()->where('status', 'paid')->sum('amount');
                $message = 'Your booking '.$booking->reference.' has been confirmed.';
                if ($paid < (float) $booking->total_amount) {
                    $message .= in_array($booking->payment_method, ['gcash', 'bank_transfer'], true)
                        ? ' Please pay using '.$method.'. Open your booking to view payment instructions and submit your payment proof.'
                        : ($booking->payment_method === 'card' ? ' Settle the remaining balance through the resort card terminal before check-in.' : ' Please pay cash at the resort front desk before check-in.');
                }
                $customerAccount->notifications()->firstOrCreate(
                    ['booking_id' => $booking->id, 'title' => 'Booking confirmed'],
                    ['message' => $message, 'is_read' => false],
                );
            }
            $this->syncAvailability($resource);
            $description = $rescheduling
                ? 'Rescheduled booking'
                : ($status === 'cancelled'
                    ? 'Cancelled booking'
                    : 'Changed booking to '.$status);
            $this->record($booking, $actor, $rescheduling ? 'booking_rescheduled' : 'booking_updated', $description.($ownerOverride ? ' (owner policy override)' : ''));
            if ($rescheduling || $statusChanged) {
                $this->notify($booking, $rescheduling ? 'rescheduled' : $status);
            }

            return $booking;
        }, 3);
    }

    public function lockResource(int $id): Resource
    {
        Resource::whereKey($id)->update(['updated_at' => now()]);

        return Resource::lockForUpdate()->findOrFail($id);
    }

    public function syncAvailability(Resource $resource): void
    {
        if (! $resource->is_active || in_array($resource->status, ['maintenance', 'archived'], true)) {
            return;
        }
        $today = CarbonImmutable::today();
        $bookings = $resource->bookings()->whereIn('status', ['confirmed', 'checked-in'])
            ->where(function ($query) use ($today): void {
                $query->where('status', 'checked-in')
                    ->orWhereDate('check_out', '>', $today->toDateString())
                    ->orWhere(function ($sameDay) use ($today): void {
                        $sameDay->whereColumn('check_in', 'check_out')->whereDate('check_in', '>=', $today->toDateString());
                    });
            })->get(['check_in', 'check_out', 'units', 'status']);
        $changes = [];
        foreach ($bookings as $booking) {
            $start = CarbonImmutable::parse($booking->check_in->toDateString());
            $end = CarbonImmutable::parse($booking->check_out->toDateString());
            if ($end->equalTo($start)) {
                $end = $end->addDay();
            }
            if ($booking->status === 'checked-in' && $end->lessThanOrEqualTo($today)) {
                $end = $today->addDay();
            }
            $start = $start->max($today)->toDateString();
            $end = $end->toDateString();
            $changes[$start] = ($changes[$start] ?? 0) + $booking->units;
            $changes[$end] = ($changes[$end] ?? 0) - $booking->units;
        }
        ksort($changes);
        $reservedUnits = 0;
        $maximumReservedUnits = 0;
        foreach ($changes as $change) {
            $reservedUnits += $change;
            $maximumReservedUnits = max($maximumReservedUnits, $reservedUnits);
        }

        $resource->update(['status' => $maximumReservedUnits >= $resource->quantity ? 'booked' : 'available']);
    }

    private function assertAvailable(Resource $resource, string $checkIn, string $checkOut, ?int $except = null, int $units = 1): void
    {
        if (! Resource::whereKey($resource->id)->availableBetween($checkIn, $checkOut, $except, $units)->exists()) {
            $attribute = $resource->type === 'Cottage' ? 'units' : 'resource_id';
            throw ValidationException::withMessages([$attribute => 'There are not enough units available for the selected dates.']);
        }
    }

    private function total(Resource $resource, string $checkIn, string $checkOut, int $units = 1): float
    {
        $days = max(1, CarbonImmutable::parse($checkIn)->diffInDays(CarbonImmutable::parse($checkOut)));

        return round((float) $resource->rate * $days * $units, 2);
    }

    private function record(Booking $booking, ?User $actor, string $type, string $description): void
    {
        Activity::create(['user_id' => $actor?->id, 'type' => $type, 'description' => $description.' #'.$booking->id.' '.json_encode(['status' => $booking->status, 'check_in' => $booking->check_in->toDateString(), 'check_out' => $booking->check_out->toDateString(), 'guests' => $booking->guests, 'units' => $booking->units]),
            'subject_type' => Booking::class, 'subject_id' => $booking->id]);
    }

    private function notify(Booking $booking, string $status): void
    {
        if (config('sms.enabled')) {
            $sms = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => $status, 'channel' => 'sms']);
            DeliverBookingNotification::dispatch($sms->id)->afterCommit();
        }
        $delivery = NotificationDelivery::create(['booking_id' => $booking->id, 'event' => $status]);
        DeliverBookingNotification::dispatch($delivery->id)->afterCommit();
    }
}
