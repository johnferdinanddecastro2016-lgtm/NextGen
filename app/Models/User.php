<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'username', 'email', 'phone', 'password', 'role', 'is_active', 'address'])]
#[Hidden(['password', 'remember_token', 'profile_photo_path', 'payments_last_seen_id'])]
class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $attributes = ['is_active' => true];

    protected $fillable = [
        'name',
        'username',
        'email',
        'phone',
        'password',
        'role',
        'is_active',
        'address',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'profile_photo_path',
        'payments_last_seen_id',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'payments_last_seen_id' => 'integer',
        ];
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'created_by');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    public function unreadPaymentsCount(): int
    {
        return Payment::where('id', '>', $this->payments_last_seen_id ?? 0)->count();
    }

    public function markPaymentsViewed(int $lastPaymentId): void
    {
        static::whereKey($this->id)->where('payments_last_seen_id', '<', $lastPaymentId)
            ->update(['payments_last_seen_id' => $lastPaymentId]);
        $this->refresh();
    }

    public function isManager(): bool
    {
        return $this->role === 'manager';
    }

    public function isUser(): bool
    {
        return $this->role === 'user';
    }

    public function isStaff(): bool
    {
        return $this->role === 'staff';
    }
}
