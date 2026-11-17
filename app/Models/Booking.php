<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    use HasFactory;

    protected $fillable = [
        'resource_id',
        'guest_name',
        'guest_email',
        'guest_phone',
        'guest_address',
        'check_in',
        'check_out',
        'status',
        'cancellation_reason',
        'total_amount',
        'deposit_amount',
        'notes',
        'source',
        'created_by',
        'payment_method',
        'customer_id', 'reference', 'lookup_hash', 'guests', 'units',
        'customer_user_id', 'privacy_consented_at',
    ];

    protected $hidden = ['lookup_hash'];

    protected static function booted(): void
    {
        static::creating(function (Booking $booking): void {
            $booking->reference ??= 'NPR-'.strtoupper(bin2hex(random_bytes(8)));
        });
        static::updating(function (Booking $booking): void {
            if ($booking->isDirty('guest_email')) {
                $booking->guest_email_verified_at = null;
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    protected $casts = [
        'check_in' => 'date:Y-m-d',
        'check_out' => 'date:Y-m-d',
        'total_amount' => 'decimal:2',
        'deposit_amount' => 'decimal:2',
        'units' => 'integer',
        'privacy_consented_at' => 'datetime',
        'guest_email_verified_at' => 'datetime',
        'customer_user_id' => 'integer',
    ];

    public function scopeOverlapping(Builder $query, string $checkIn, string $checkOut): Builder
    {
        $end = $checkOut === $checkIn ? CarbonImmutable::parse($checkOut)->addDay()->toDateString() : $checkOut;
        $comparison = $query->getConnection()->getDriverName() === 'sqlite' ? 'whereDate' : 'where';

        return $query->{$comparison}('check_in', '<', $end)
            ->where(function (Builder $query) use ($checkIn, $comparison): void {
                $query->{$comparison}('check_out', '>', $checkIn)
                    ->orWhere(function (Builder $query) use ($checkIn, $comparison): void {
                        $query->whereColumn('check_out', 'check_in')->{$comparison}('check_in', '>=', $checkIn);
                    });
            });
    }

    public function scopeForCustomer(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $query) => $query->where('customer_user_id', $user->id)
            ->orWhere(fn (Builder $query) => $query->whereNull('customer_user_id')->where('created_by', $user->id)));
    }

    public function belongsToCustomer(User $user): bool
    {
        return $user->isUser() && ($this->customer_user_id === $user->id || ($this->customer_user_id === null && $this->created_by === $user->id));
    }

    public function customerStatus(?float $paidAmount = null): string
    {
        if ($this->status !== 'confirmed' || $this->payment_method === 'cash') {
            return $this->status;
        }
        if ($paidAmount === null) {
            $paidAmount = array_key_exists('paid_amount', $this->getAttributes())
                ? (float) $this->paid_amount
                : (float) ($this->relationLoaded('payments')
                    ? $this->payments->where('status', 'paid')->sum('amount')
                    : $this->payments()->where('status', 'paid')->sum('amount'));
        }

        return $paidAmount > 0 ? 'confirmed' : 'to-pay';
    }

    public function customerAccount(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function notificationCustomer(): ?User
    {
        return $this->customerAccount ?? ($this->creator?->isUser() ? $this->creator : null);
    }

    public function resource()
    {
        return $this->belongsTo(Resource::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }
}
