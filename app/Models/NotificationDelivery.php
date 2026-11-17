<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationDelivery extends Model
{
    protected $fillable = ['booking_id', 'event', 'channel', 'status', 'attempts', 'error', 'provider_reference'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
