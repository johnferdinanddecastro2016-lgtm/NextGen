<?php

namespace App\Http\Controllers;

use App\BookingWorkflow;
use App\Models\Booking;
use App\Models\ResortSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PublicBookingController extends Controller
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(bool $requirePaymentMethod = false): array
    {
        return [
            'resource_id' => ['required', 'integer', 'exists:resources,id'],
            'guest_name' => ['required', 'string', 'max:255'], 'guest_email' => ['required', 'email', 'max:255'],
            'guest_phone' => ['required', 'string', 'max:11', 'regex:/^[0-9]+$/'], 'guest_address' => ['required', 'string', 'max:2000'],
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after_or_equal:check_in'],
            'guests' => ['required', 'integer', 'between:1,10000'], 'units' => ['sometimes', 'integer', 'between:1,10000'], 'notes' => ['nullable', 'string', 'max:5000'],
            'payment_method' => ['required', 'in:cash,gcash,bank_transfer,card'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'user')->where('is_active', true)],
            'privacy_consent' => ['accepted'],
        ];
    }

    public function lookup(Request $request): JsonResponse
    {
        $booking = $this->authenticate($request);

        return $this->summary($booking);
    }

    public function change(Request $request, BookingWorkflow $workflow): JsonResponse
    {
        $booking = $this->authenticate($request);
        $data = $request->validate([
            'action' => ['required', 'in:cancel,reschedule'], 'check_in' => ['required_if:action,reschedule', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required_if:action,reschedule', 'date_format:Y-m-d', 'after_or_equal:check_in'],
        ]);
        $changes = $data['action'] === 'cancel' ? ['status' => 'cancelled'] : ['check_in' => $data['check_in'], 'check_out' => $data['check_out']];
        $workflow->update($booking, $changes, null);

        return $this->summary($booking);
    }

    private function authenticate(Request $request): Booking
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:40'], 'secret' => ['required_without:phone', 'nullable', 'string', 'max:100'], 'phone' => ['required_without:secret', 'nullable', 'string', 'max:40']]);
        $booking = Booking::where('reference', $data['reference'])->first();
        $validSecret = $booking && filled($data['secret'] ?? null) && $booking->lookup_hash && hash_equals($booking->lookup_hash, hash('sha256', $data['secret']));
        $normalize = static function (string $phone): string {
            $digits = preg_replace('/\D/', '', $phone);

            return strlen($digits) === 12 && str_starts_with($digits, '63') ? '0'.substr($digits, 2) : $digits;
        };
        $validPhone = $booking && filled($booking->guest_phone) && filled($data['phone'] ?? null) && hash_equals($normalize($booking->guest_phone), $normalize($data['phone']));
        abort_unless($validSecret || $validPhone, 404, 'Booking credentials were not found.');

        return $booking;
    }

    /** @param array{checkout_url: string, checkout_session_id: string}|null $checkoutDetails */
    private function summary(Booking $booking, ?array $checkoutDetails = null): JsonResponse
    {
        $paid = $booking->payments()->where('status', 'paid')->sum('amount');
        $refunded = $booking->payments()->where('status', 'refunded')->sum('amount');
        $pending = $booking->payments()->where('status', 'pending')->sum('amount');

        return response()->json(['reference' => $booking->reference, 'status' => $booking->customerStatus((float) $paid),
            'resource' => $booking->resource->name, 'check_in' => $booking->check_in->toDateString(),
            'check_out' => $booking->check_out->toDateString(), 'total_amount' => $booking->total_amount, 'payment_method' => $booking->payment_method,
            'paid_amount' => $paid, 'balance' => max(0, round($booking->total_amount - $paid, 2)),
            'pending_amount' => $pending,
            'deposit_amount' => $booking->deposit_amount,
            'deposit_due' => max(0, round((float) $booking->deposit_amount - $paid, 2)),
            'payment_accounts' => ['gcash' => ResortSetting::paymentAccount('gcash'), 'bank_transfer' => ResortSetting::paymentAccount('bank_transfer')],
            'payments' => $booking->payments()->latest('id')->get(['id', 'amount', 'method', 'status', 'reference', 'review_notes', 'paid_at']),
            'payment_status' => $paid >= $booking->total_amount ? 'Paid' : ($pending > 0 ? 'Awaiting payment confirmation' : ($paid > 0 ? 'Partially Paid' : ($refunded > 0 ? 'Refunded' : 'Unpaid'))),
            ...($checkoutDetails ?? []),
        ])->header('Cache-Control', 'private, no-store');
    }
}
