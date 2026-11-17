<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordPaymentRefund
{
    public function record(Payment $payment, User $actor, string $reference, string $notes): Payment
    {
        abort_unless($actor->isOwner(), 403);

        return DB::transaction(function () use ($payment, $actor, $reference, $notes): Payment {
            Booking::lockForUpdate()->findOrFail($payment->booking_id);
            $payment->refreshForUpdate();
            if ($payment->status !== 'paid' || $payment->provider_session_id) {
                throw ValidationException::withMessages(['status' => 'Only verified manual payments can have a refund recorded here. Provider refunds must be reconciled through the payment provider.']);
            }
            $description = 'Full refund of PHP '.$payment->amount.' recorded by owner #'.$actor->id.' at '.now()->toIso8601String().'. Refund reference: '.$reference.'. '.$notes;
            $payment->update(['status' => 'refunded', 'review_notes' => trim(($payment->review_notes ? $payment->review_notes."\n" : '').$description)]);
            Activity::create(['user_id' => $actor->id, 'type' => 'payment_refunded', 'description' => $description, 'subject_type' => Payment::class, 'subject_id' => $payment->id]);

            return $payment;
        }, 3);
    }
}
