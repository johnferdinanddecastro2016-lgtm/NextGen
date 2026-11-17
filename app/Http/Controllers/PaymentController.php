<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\ResortSetting;
use App\Services\PayMongoCheckoutService;
use App\Services\RecordPaymentRefund;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PaymentController extends Controller
{
    public function refund(Request $request, Payment $payment, RecordPaymentRefund $refund): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'refund_reference' => ['required', 'string', 'max:120', 'regex:/^[a-zA-Z0-9\- ]+$/'],
            'review_notes' => ['required', 'string', 'max:2000'],
        ]);
        $refund->record($payment, $request->user(), $data['refund_reference'], $data['review_notes']);

        return back()->with('status', 'Full refund recorded. This records funds already returned; it does not send money.');
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['count' => $request->user()->unreadPaymentsCount()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): View
    {
        $lastPaymentId = (int) Payment::max('id');
        $payments = Payment::with('booking.resource')->where('id', '<=', $lastPaymentId)->latest()->paginate(10)->withQueryString();
        $request->user()->markPaymentsViewed($lastPaymentId);

        return view('payments.index', compact('payments'));
    }

    public function myPayments(Request $request): View
    {
        $payments = Payment::with('booking.resource')
            ->whereHas('booking', fn ($query) => $query->forCustomer($request->user()))
            ->latest()
            ->paginate(10)->withQueryString();

        return view('payments.index', ['payments' => $payments, 'isCustomer' => true]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (is_string($request->input('reference'))) {
            $request->merge(['reference' => strtoupper(preg_replace('/[\s-]+/', '', trim($request->input('reference'))))]);
        }
        $validated = $request->validate([
            'booking_id' => ['required', 'exists:bookings,id'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'method' => ['required', 'in:cash,gcash,bank_transfer,card'],
            'reference' => ['required_if:method,gcash,bank_transfer,card', 'nullable', 'string', 'max:120', 'regex:/^[A-Z0-9\- ]+$/', Rule::unique('payments')->where('method', is_string($request->input('method')) ? $request->input('method') : '')],
            'notes' => ['nullable', 'string', 'max:2000'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        $receiptPath = null;
        try {
            DB::transaction(function () use ($validated, $request, &$receiptPath): void {
                Booking::whereKey($validated['booking_id'])->update(['updated_at' => now()]);
                $booking = Booking::lockForUpdate()->findOrFail($validated['booking_id']);
                if (! in_array($booking->status, ['pending', 'confirmed', 'checked-in'], true)) {
                    throw ValidationException::withMessages(['booking_id' => 'Payments can only be recorded for pending or active bookings.']);
                }
                $reserved = (float) $booking->payments()->whereIn('status', ['paid', 'pending'])->sum('amount');
                if ($booking->payments()->where('status', 'pending')->exists()) {
                    throw ValidationException::withMessages(['booking_id' => 'Resolve the submitted transfer before recording a cash payment.']);
                }
                if (round($reserved + (float) $validated['amount'], 2) > (float) $booking->total_amount) {
                    throw ValidationException::withMessages(['amount' => 'Payment exceeds the outstanding balance.']);
                }
                if (! $booking->payment_method) {
                    $booking->update(['payment_method' => $validated['method']]);
                }
                $data = $validated;
                unset($data['receipt']);
                if ($request->hasFile('receipt')) {
                    $receiptPath = $request->file('receipt')->store('payment-receipts', 'local');
                    if (! $receiptPath) {
                        throw ValidationException::withMessages(['receipt' => 'Receipt could not be saved. Please try again.']);
                    }
                }
                $payment = Payment::create($data + ['status' => $validated['method'] === 'cash' ? 'paid' : 'pending', 'paid_at' => $validated['method'] === 'cash' ? today() : null, 'receipt_path' => $receiptPath, 'submitted_by' => Auth::id()]);
                Activity::create([
                    'user_id' => Auth::id(), 'type' => 'payment_recorded',
                    'description' => 'Recorded payment #'.$payment->id.' for booking #'.$booking->id,
                    'subject_type' => Payment::class, 'subject_id' => $payment->id,
                ]);
            }, 3);
        } catch (Throwable $exception) {
            if ($receiptPath) {
                Storage::disk('local')->delete($receiptPath);
            }
            if ($exception instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['reference' => 'This payment reference has already been recorded.']);
            }
            throw $exception;
        }

        return back()->with('status', $validated['method'] === 'cash' ? 'Cash payment recorded.' : 'Transfer recorded as pending. Verify the received funds before marking the payment as paid.');
    }

    public function submit(Request $request, Booking $booking, PayMongoCheckoutService $checkout): RedirectResponse
    {
        abort_unless($booking->belongsToCustomer($request->user()), 404);
        $onlineCheckout = $checkout->isConfigured();
        if (is_string($request->input('reference'))) {
            $request->merge(['reference' => strtoupper(preg_replace('/[\s-]+/', '', trim($request->input('reference'))))]);
        }
        $data = $request->validate([
            'method' => ['bail', 'required', 'string', 'in:cash,gcash,bank_transfer', Rule::in([$booking->payment_method])],
            'amount' => ['exclude_if:method,cash', 'required', 'numeric', 'gt:0', 'decimal:0,2'],
            'reference' => ['bail', 'exclude_if:method,cash', Rule::requiredIf(fn (): bool => ! $onlineCheckout), 'nullable', 'string', 'max:120', 'regex:/^[A-Z0-9\- ]+$/', Rule::unique('payments')->where('method', is_string($request->input('method')) ? $request->input('method') : '')],
            'receipt' => ['exclude_if:method,cash', Rule::requiredIf(fn (): bool => ! $onlineCheckout), 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);
        $receiptPath = null;
        $payment = null;
        try {
            DB::transaction(function () use ($request, $booking, $data, $onlineCheckout, &$receiptPath, &$payment): void {
                Booking::whereKey($booking->id)->update(['updated_at' => now()]);
                $booking->refreshForUpdate();
                if ($data['method'] !== $booking->payment_method) {
                    throw ValidationException::withMessages(['method' => 'Use the payment method selected when this reservation was made.']);
                }
                if (! in_array($booking->status, ['confirmed', 'checked-in'], true)) {
                    throw ValidationException::withMessages(['method' => 'Wait for staff to confirm your booking before paying.']);
                }
                $paid = (float) $booking->payments()->where('status', 'paid')->sum('amount');
                if ($paid >= (float) $booking->total_amount) {
                    throw ValidationException::withMessages(['method' => 'This reservation is already fully paid.']);
                }
                if ($data['method'] !== 'cash') {
                    if (! $onlineCheckout) {
                        $account = ResortSetting::paymentAccount($data['method']);
                        if (blank($account['number']) || blank($account['account_name'])) {
                            throw ValidationException::withMessages(['method' => 'Please contact the resort for its verified payment account details before transferring funds.']);
                        }
                    }
                    $pending = (float) $booking->payments()->where('status', 'pending')->sum('amount');
                    if ($pending > 0) {
                        throw ValidationException::withMessages(['amount' => 'Wait for the submitted payment to be reviewed before submitting another payment.']);
                    }
                    if (round($paid + $pending + (float) $data['amount'], 2) > (float) $booking->total_amount) {
                        throw ValidationException::withMessages(['amount' => 'Amount exceeds the remaining balance, including payments awaiting verification.']);
                    }
                    $balanceCentavos = (int) round(((float) $booking->total_amount - $paid) * 100);
                    if ((int) round((float) $data['amount'] * 100) !== $balanceCentavos) {
                        throw ValidationException::withMessages(['amount' => 'GCash and bank transfer require full payment of the exact remaining balance: PHP '.number_format($balanceCentavos / 100, 2).'.']);
                    }
                    if (! $onlineCheckout && Payment::where('method', $data['method'])->where('reference', $data['reference'])->exists()) {
                        throw ValidationException::withMessages(['reference' => 'This payment reference has already been submitted.']);
                    }
                    if (! $onlineCheckout) {
                        $receiptPath = $request->file('receipt')->store('payment-receipts', 'local');
                        if (! $receiptPath) {
                            throw ValidationException::withMessages(['receipt' => 'Receipt could not be uploaded. Please try again.']);
                        }
                    }
                    $payment = Payment::create([
                        'booking_id' => $booking->id, 'amount' => $data['amount'], 'method' => $data['method'],
                        'reference' => $onlineCheckout ? null : $data['reference'], 'receipt_path' => $receiptPath,
                        'submitted_by' => $request->user()->id, 'status' => 'pending',
                    ]);
                    Activity::create(['user_id' => $request->user()->id, 'type' => $onlineCheckout ? 'payment_checkout_started' : 'payment_submitted', 'description' => ($onlineCheckout ? 'Started provider checkout for payment #' : 'Submitted payment #').$payment->id.' for booking #'.$booking->id, 'subject_type' => Payment::class, 'subject_id' => $payment->id]);
                }
                Activity::create(['user_id' => $request->user()->id, 'type' => 'payment_method_used', 'description' => 'Used saved payment method '.$data['method'].' for booking #'.$booking->id, 'subject_type' => Booking::class, 'subject_id' => $booking->id]);
            });
        } catch (Throwable $exception) {
            if ($receiptPath) {
                Storage::disk('local')->delete($receiptPath);
            }
            if ($exception instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['reference' => 'This payment reference has already been submitted.']);
            }
            throw $exception;
        }

        if ($onlineCheckout && $payment instanceof Payment) {
            try {
                $session = $checkout->createSession($payment, $booking);
            } catch (RuntimeException $exception) {
                $payment->update(['status' => 'failed', 'review_notes' => 'Online checkout could not be started. Please try again.']);
                report($exception);
                throw ValidationException::withMessages(['method' => 'Online checkout is temporarily unavailable. Please try again or contact the resort.']);
            }

            return redirect()->away($session['checkout_url']);
        }

        return redirect()->route('bookings.show', $booking)->with('status', $data['method'] === 'cash' ? 'Cash selected. Please pay at the resort.' : 'Payment proof submitted. The resort will verify your transfer.');
    }

    public function receipt(Request $request, Payment $payment): StreamedResponse
    {
        abort_unless($request->user()->isOwner() || $request->user()->isManager() || $request->user()->isStaff() || $payment->booking->belongsToCustomer($request->user()), 404);
        abort_unless($payment->receipt_path && Storage::disk('local')->exists($payment->receipt_path), 404);

        if ($request->boolean('preview')) {
            $mime = Storage::disk('local')->mimeType($payment->receipt_path);
            abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true), 415);

            return Storage::disk('local')->response($payment->receipt_path, 'payment-'.$payment->id.'.'.pathinfo($payment->receipt_path, PATHINFO_EXTENSION), ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
        }

        return Storage::disk('local')->download($payment->receipt_path, 'payment-'.$payment->id.'.'.pathinfo($payment->receipt_path, PATHINFO_EXTENSION), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function review(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:paid,failed'], 'review_notes' => ['required_if:status,failed', 'nullable', 'string', 'max:2000']]);
        DB::transaction(function () use ($request, $payment, $data): void {
            Booking::whereKey($payment->booking_id)->update(['updated_at' => now()]);
            $booking = Booking::lockForUpdate()->findOrFail($payment->booking_id);
            $payment->refreshForUpdate();
            if ($payment->provider_session_id) {
                throw ValidationException::withMessages(['status' => 'Provider payments can only be verified by the payment provider webhook.']);
            }
            if ($payment->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'This payment has already been reviewed.']);
            }
            if ($data['status'] === 'paid') {
                if (! in_array($booking->status, ['pending', 'confirmed', 'checked-in'], true)) {
                    throw ValidationException::withMessages(['status' => 'A transfer can only be verified for a pending or active booking.']);
                }
                $paid = (float) $booking->payments()->where('status', 'paid')->sum('amount');
                if (round($paid + (float) $payment->amount, 2) > (float) $booking->total_amount) {
                    throw ValidationException::withMessages(['status' => 'This payment would exceed the reservation total.']);
                }
            }
            $payment->update($data + ['reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'paid_at' => $data['status'] === 'paid' ? today() : null]);
            Activity::create(['user_id' => $request->user()->id, 'type' => 'payment_reviewed', 'description' => 'Marked payment #'.$payment->id.' '.$data['status'], 'subject_type' => Payment::class, 'subject_id' => $payment->id]);
        }, 3);

        return back()->with('status', $data['status'] === 'paid' ? 'Payment verified and recorded.' : 'Payment rejected. The user can review the reason and submit a new proof.');
    }
}
