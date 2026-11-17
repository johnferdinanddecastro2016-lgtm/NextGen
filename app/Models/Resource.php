<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ResourceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Resource extends Model
{
    /** @use HasFactory<ResourceFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'type',
        'description',
        'rate',
        'capacity',
        'quantity',
        'amenities',
        'status',
        'image',
        'is_active',
    ];

    protected $casts = [
        'amenities' => 'array',
        'rate' => 'decimal:2',
        'capacity' => 'integer',
        'quantity' => 'integer',
        'is_active' => 'boolean',
    ];

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ResourceImage::class);
    }

    public function availabilityBookings(): HasMany
    {
        return $this->hasMany(Booking::class)->whereIn('status', ['pending', 'confirmed', 'checked-in'])
            ->where(fn (Builder $query) => $query->whereDate('check_out', '>=', today())->orWhere('status', 'checked-in'));
    }

    public function scopeWithAvailability(Builder $query): Builder
    {
        return $query->with('availabilityBookings:id,resource_id,check_in,check_out,units,status');
    }

    public function availableUnits(?string $checkIn = null, ?string $checkOut = null): int
    {
        if (! $this->is_active || in_array($this->status, ['maintenance', 'archived'], true)) {
            return 0;
        }
        $start = CarbonImmutable::parse($checkIn ?? today()->toDateString())->startOfDay();
        $end = $checkOut ? CarbonImmutable::parse($checkOut)->startOfDay() : null;
        if ($end?->equalTo($start)) {
            $end = $end->addDay();
        }
        $changes = [];
        foreach ($this->availabilityBookings as $booking) {
            $bookingStart = CarbonImmutable::parse($booking->check_in->toDateString());
            $bookingEnd = CarbonImmutable::parse($booking->check_out->toDateString());
            if ($bookingEnd->equalTo($bookingStart)) {
                $bookingEnd = $bookingEnd->addDay();
            }
            if ($booking->status === 'checked-in' && $bookingEnd->lessThanOrEqualTo(today())) {
                $bookingEnd = CarbonImmutable::today()->addDay();
            }
            if ($bookingEnd->lessThanOrEqualTo($start) || ($end && $bookingStart->greaterThanOrEqualTo($end))) {
                continue;
            }
            $bookingStart = $bookingStart->max($start)->toDateString();
            $bookingEnd = ($end ? $bookingEnd->min($end) : $bookingEnd)->toDateString();
            $changes[$bookingStart] = ($changes[$bookingStart] ?? 0) + $booking->units;
            $changes[$bookingEnd] = ($changes[$bookingEnd] ?? 0) - $booking->units;
        }
        ksort($changes);
        $reserved = 0;
        $peakReserved = 0;
        foreach ($changes as $change) {
            $reserved += $change;
            $peakReserved = max($peakReserved, $reserved);
        }

        return max(0, $this->quantity - $peakReserved);
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->availableBetween(today()->toDateString(), today()->addDay()->toDateString());
    }

    public function scopeAvailableBetween(Builder $query, string $checkIn, string $checkOut, ?int $exceptBookingId = null, int $requestedUnits = 1): Builder
    {
        $end = $checkOut === $checkIn ? CarbonImmutable::parse($checkOut)->addDay()->toDateString() : $checkOut;
        $arrivalUnits = Booking::query()
            ->selectRaw('COALESCE(SUM(bookings.units), 0)')
            ->whereColumn('bookings.resource_id', 'resources.id')
            ->whereIn('bookings.status', ['pending', 'confirmed', 'checked-in'])
            ->overlapping($checkIn, $checkIn)
            ->when($exceptBookingId !== null, fn (Builder $bookings) => $bookings->whereKeyNot($exceptBookingId));
        $boundaryUnits = Booking::query()->from('bookings as occupied')
            ->selectRaw('COALESCE(SUM(occupied.units), 0)')
            ->whereColumn('occupied.resource_id', 'resources.id')
            ->whereIn('occupied.status', ['pending', 'confirmed', 'checked-in'])
            ->whereColumn('occupied.check_in', '<=', 'starts.check_in')
            ->where(function (Builder $bookings): void {
                $bookings->whereColumn('occupied.check_out', '>', 'starts.check_in')
                    ->orWhere(function (Builder $sameDay): void {
                        $sameDay->whereColumn('occupied.check_out', 'occupied.check_in')
                            ->whereColumn('occupied.check_in', 'starts.check_in');
                    });
            })
            ->when($exceptBookingId !== null, fn (Builder $bookings) => $bookings->where('occupied.id', '!=', $exceptBookingId));
        $conflictingStarts = Booking::query()->from('bookings as starts')->selectRaw('1')
            ->whereColumn('starts.resource_id', 'resources.id')
            ->whereIn('starts.status', ['pending', 'confirmed', 'checked-in'])
            ->whereDate('starts.check_in', '>', $checkIn)
            ->whereDate('starts.check_in', '<', $end)
            ->when($exceptBookingId !== null, fn (Builder $bookings) => $bookings->where('starts.id', '!=', $exceptBookingId))
            ->whereRaw('resources.quantity - ('.$boundaryUnits->toSql().') < ?', [...$boundaryUnits->getBindings(), $requestedUnits]);

        return $query->where('is_active', true)->whereIn('status', ['available', 'booked'])
            ->whereRaw('resources.quantity - ('.$arrivalUnits->toSql().') >= ?', [...$arrivalUnits->getBindings(), $requestedUnits])
            ->whereNotExists($conflictingStarts->toBase());
    }
}
