<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CustomerPaymentTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_saved_cash_method_does_not_create_a_paid_transaction(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $user->id, 'payment_method' => 'cash', 'status' => 'confirmed']);

        $this->actingAs($user)->get(route('bookings.show', $booking))->assertOk()->assertSee('Please pay cash at the resort front desk')->assertDontSee('name="method"', false);
        $this->post(route('payments.submit', $booking), ['method' => 'cash', 'status' => 'paid'])->assertRedirectToRoute('bookings.show', $booking);

        $this->assertSame('cash', $booking->fresh()->payment_method);
        $this->assertDatabaseCount('payments', 0);
    }

    #[TestWith(['gcash'])]
    #[TestWith(['bank_transfer'])]
    public function test_user_submits_private_proof_pending_staff_verification(string $method): void
    {
        $this->configureAccounts();
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $user->id, 'payment_method' => $method, 'status' => 'confirmed']);

        $this->actingAs($user)->post(route('payments.submit', $booking), array_replace($this->transferData($method), ['amount' => 5000]) + ['status' => 'paid', 'reviewed_by' => $user->id])->assertRedirectToRoute('bookings.show', $booking);

        $payment = Payment::sole();
        $this->assertSame('pending', $payment->status);
        $this->assertNull($payment->paid_at);
        $this->assertNull($payment->reviewed_by);
        $this->assertSame('1234567890123', $payment->reference);
        $this->assertSame($user->id, $payment->submitted_by);
        Storage::disk('local')->assertExists($payment->receipt_path);
        $this->get(route('payments.receipt', $payment))->assertOk()->assertDownload();
        $this->get(route('bookings.show', $booking))->assertOk()->assertSee('Awaiting verification');
    }

    public function test_user_cannot_pay_or_view_receipts_for_another_booking(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('payment-receipts/proof.pdf', 'test');
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create();
        $payment = Payment::create(['booking_id' => $booking->id, 'amount' => 500, 'method' => 'gcash', 'status' => 'pending', 'receipt_path' => 'payment-receipts/proof.pdf']);

        $this->actingAs($user)->post(route('payments.submit', $booking), ['method' => 'cash'])->assertNotFound();
        $this->get(route('payments.receipt', $payment))->assertNotFound();
        $this->patch(route('payments.review', $payment), ['status' => 'paid'])->assertForbidden();

        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_staff_can_verify_a_payment_once_and_balance_updates(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['total_amount' => 1000]);
        $payment = Payment::create(['booking_id' => $booking->id, 'amount' => 1000, 'method' => 'gcash', 'status' => 'pending']);

        $this->actingAs($staff)->patch(route('payments.review', $payment), ['status' => 'paid'])->assertSessionHasNoErrors();
        $this->get(route('bookings.show', $booking))->assertOk()->assertViewHas('balance', 0);
        $this->patch(route('payments.review', $payment), ['status' => 'paid'])->assertSessionHasErrors('status');

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame($staff->id, $payment->fresh()->reviewed_by);
        $this->assertNotNull($payment->fresh()->paid_at);
        $this->assertDatabaseHas('activities', ['type' => 'payment_reviewed', 'subject_id' => $payment->id]);
    }

    public function test_staff_can_reject_proof_with_a_reason_and_release_the_pending_amount(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create();
        $payment = Payment::create(['booking_id' => $booking->id, 'amount' => 1000, 'method' => 'bank_transfer', 'status' => 'pending']);

        $this->actingAs($staff)->patch(route('payments.review', $payment), ['status' => 'failed', 'review_notes' => 'Transfer was not received.'])->assertSessionHasNoErrors();

        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertSame('Transfer was not received.', $payment->fresh()->review_notes);
        $this->get(route('bookings.show', $booking))->assertOk()->assertViewHas('pendingAmount', 0.0);
    }

    public function test_duplicate_references_and_overpayment_are_rejected_without_extra_files(): void
    {
        $this->configureAccounts();
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $user->id, 'payment_method' => 'gcash', 'total_amount' => 1000, 'status' => 'confirmed']);
        $data = array_replace($this->transferData('gcash'), ['amount' => 1000]);

        $this->actingAs($user)->post(route('payments.submit', $booking), $data)->assertRedirectToRoute('bookings.show', $booking);
        $this->post(route('payments.submit', $booking), $this->transferData('gcash'))->assertSessionHasErrors('reference');
        $this->post(route('payments.submit', $booking), array_replace($this->transferData('gcash'), ['reference' => '9876543210123', 'amount' => 501]))->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('payments', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles('payment-receipts'));
    }

    public function test_transfers_require_configured_receiver_details_and_valid_receipts(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $user->id, 'status' => 'confirmed', 'payment_method' => 'gcash']);
        config(['payments.gcash.number' => null]);

        $this->actingAs($user)->post(route('payments.submit', $booking), $this->transferData('gcash'))->assertSessionHasErrors('method');
        $this->configureAccounts();
        $this->post(route('payments.submit', $booking), array_replace($this->transferData('gcash'), ['receipt' => UploadedFile::fake()->create('unsafe.html', 1, 'text/html')]))->assertSessionHasErrors('receipt');

        $this->assertDatabaseCount('payments', 0);
        Storage::disk('local')->assertDirectoryEmpty('payment-receipts');
    }

    public function test_cancelled_reservations_cannot_be_paid_or_verified(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['created_by' => $user->id, 'status' => 'cancelled']);
        $payment = Payment::create(['booking_id' => $booking->id, 'amount' => 500, 'method' => 'gcash', 'status' => 'pending']);

        $this->actingAs($user)->post(route('payments.submit', $booking), ['method' => 'cash'])->assertSessionHasErrors('method');
        $this->actingAs($staff)->patch(route('payments.review', $payment), ['status' => 'paid'])->assertSessionHasErrors('status');

        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_invalid_payment_input_does_not_create_a_transaction(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $user->id]);

        $this->actingAs($user)->post(route('payments.submit', $booking), ['method' => ['gcash'], 'reference' => ['invalid']])
            ->assertRedirect()->assertSessionHasErrors(['method', 'reference']);

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_staff_cannot_verify_a_transfer_that_would_overpay_the_booking(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['total_amount' => 1000]);
        Payment::create(['booking_id' => $booking->id, 'amount' => 800, 'method' => 'cash', 'status' => 'paid', 'paid_at' => today()]);
        $pending = Payment::create(['booking_id' => $booking->id, 'amount' => 500, 'method' => 'gcash', 'status' => 'pending']);

        $this->actingAs($staff)->patch(route('payments.review', $pending), ['status' => 'paid'])->assertSessionHasErrors('status');

        $this->assertSame('pending', $pending->fresh()->status);
        $this->assertNull($pending->fresh()->reviewed_at);
    }

    private function configureAccounts(): void
    {
        config(['payments.gcash' => ['number' => '09000000000', 'account_name' => 'Test Resort'], 'payments.bank_transfer' => ['bank_name' => 'Test Bank', 'account_number' => 'TEST-ACCOUNT', 'account_name' => 'Test Resort']]);
    }

    /** @return array{method: string, amount: int, reference: string, receipt: UploadedFile} */
    private function transferData(string $method): array
    {
        return ['method' => $method, 'amount' => 500, 'reference' => '1234567890123', 'receipt' => UploadedFile::fake()->image('receipt.jpg')];
    }
}
