<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'booking_id',
        'amount',
        'method',
        'status',
        'paid_at',
        'notes',
        'reference',
        'receipt_path',
        'submitted_by',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'provider_session_id',
        'provider_payment_id',
        'checkout_url',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_at' => 'date:Y-m-d',
        'reviewed_at' => 'datetime',
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }
}
