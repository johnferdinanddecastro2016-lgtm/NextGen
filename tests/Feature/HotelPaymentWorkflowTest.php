<?php

namespace Tests\Feature;

use App\BookingStatusNotification;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\ResortSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class HotelPaymentWorkflowTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['gcash'])]
    #[TestWith(['bank_transfer'])]
    public function test_full_transfer_verification_completes_payment_and_allows_the_stay(string $method): void
    {
        $this->freezeTime();
        Notification::fake();
        Storage::fake('local');
        $this->configureAccounts();
        $booking = $this->booking('pending');
        $booking->update(['payment_method' => $method]);
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->patchJson('/api/v1/bookings/'.$booking->id, ['status' => 'confirmed'])->assertOk();
        $this->assertDatabaseCount('payments', 0);
        $this->submitProof($booking, $this->proof($booking, $method) + ['status' => 'paid', 'reviewed_by' => $staff->id])->assertRedirectToRoute('bookings.show', $booking);

        $payment = Payment::sole();
        $this->assertSame('pending', $payment->status);
        $this->assertNull($payment->reviewed_by);
        Storage::disk('local')->assertExists($payment->receipt_path);
        $this->actingAs($staff)->get(route('payments.receipt', $payment))->assertOk()->assertDownload();
        $this->patchJson('/api/v1/payments/'.$payment->id, ['status' => 'paid', 'review_notes' => 'Matched funds in merchant account'])->assertOk();
        $this->assertSame(today()->toDateString(), $payment->fresh()->paid_at->toDateString());
        $this->patchJson('/api/v1/bookings/'.$booking->id, ['status' => 'confirmed'])->assertOk();
        $this->postJson('/api/v1/payments', ['booking_id' => $booking->id, 'method' => 'cash', 'amount' => 650, 'paid_at' => today()->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->postJson('/api/v1/lookup', $this->credentials($booking))->assertOk()->assertJsonPath('balance', 0)->assertJsonPath('payment_status', 'Paid');
        $this->patchJson('/api/v1/bookings/'.$booking->id, ['status' => 'checked-in'])->assertOk();
        $this->patchJson('/api/v1/bookings/'.$booking->id, ['status' => 'checked-out'])->assertOk();
        $this->patchJson('/api/v1/bookings/'.$booking->id, ['status' => 'completed'])->assertOk();
        $this->assertSame('completed', $booking->fresh()->status);
        Notification::assertSentOnDemand(BookingStatusNotification::class);
    }

    #[TestWith(['pending'])]
    #[TestWith(['cancelled'])]
    #[TestWith(['completed'])]
    public function test_unconfirmed_or_closed_booking_cannot_receive_transfer(string $status): void
    {
        $this->configureAccounts();
        $booking = $this->booking($status);

        $this->submitProof($booking, $this->proof($booking))->assertUnprocessable()->assertJsonValidationErrors('method');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_wrong_key_upload_validation_and_overpayment_are_rejected(): void
    {
        $this->configureAccounts();
        $booking = $this->booking('confirmed');
        $proof = $this->proof($booking);

        $this->postJson('/api/v1/lookup', array_replace($this->credentials($booking), ['secret' => 'wrong']))->assertNotFound();
        $this->submitProof($booking, array_replace($proof, ['amount' => 1000.01]))->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->submitProof($booking, array_replace($proof, ['receipt' => UploadedFile::fake()->create('script.php', 1, 'application/x-php')]))->assertUnprocessable()->assertJsonValidationErrors('receipt');
        unset($proof['receipt']);
        $this->submitProof($booking, $proof)->assertUnprocessable()->assertJsonValidationErrors('receipt');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_rejected_transfer_exposes_reason_and_allows_resubmission(): void
    {
        Storage::fake('local');
        $this->configureAccounts();
        $booking = $this->booking('confirmed');
        $staff = User::factory()->create(['role' => 'staff']);
        $this->submitProof($booking, $this->proof($booking))->assertRedirectToRoute('bookings.show', $booking);
        $payment = Payment::sole();
        $this->submitProof($booking, array_replace($this->proof($booking), ['reference' => '9876543210123']))->assertUnprocessable()->assertJsonValidationErrors('amount');

        $this->actingAs($staff)->patchJson('/api/v1/payments/'.$payment->id, ['status' => 'failed', 'review_notes' => 'Transfer not found'])->assertOk();
        $this->postJson('/api/v1/lookup', $this->credentials($booking))->assertOk()->assertJsonPath('pending_amount', 0)->assertJsonPath('payments.0.review_notes', 'Transfer not found');
        $this->submitProof($booking, array_replace($this->proof($booking), ['reference' => '9876543210124']))->assertRedirectToRoute('bookings.show', $booking);

        $this->assertDatabaseCount('payments', 2);
    }

    public function test_duplicate_normalized_reference_cannot_pay_another_booking(): void
    {
        Storage::fake('local');
        $this->configureAccounts();
        $first = $this->booking('confirmed');
        $second = $this->booking('confirmed');
        $this->submitProof($first, array_replace($this->proof($first), ['reference' => '1234567890125']))->assertRedirectToRoute('bookings.show', $first);

        $this->submitProof($second, array_replace($this->proof($second), ['reference' => '1234567890125']))->assertUnprocessable()->assertJsonValidationErrors('reference');

        $this->assertDatabaseCount('payments', 1);
    }

    #[TestWith(['confirmed', 'checked-in'])]
    #[TestWith(['checked-in', 'checked-out'])]
    #[TestWith(['checked-out', 'completed'])]
    public function test_balance_blocks_stay_progress(string $from, string $to): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = $this->booking($from);
        Payment::create(['booking_id' => $booking->id, 'amount' => 350, 'method' => 'gcash', 'status' => 'paid']);

        $this->actingAs($staff)->patchJson('/api/v1/bookings/'.$booking->id, ['status' => $to])->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertSame($from, $booking->fresh()->status);
    }

    public function test_provider_payment_cannot_be_manually_verified(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = $this->booking('confirmed');
        $payment = Payment::create(['booking_id' => $booking->id, 'amount' => 350, 'method' => 'gcash', 'status' => 'pending', 'provider_session_id' => 'cs_example']);

        $this->actingAs($staff)->patchJson('/api/v1/payments/'.$payment->id, ['status' => 'paid', 'review_notes' => 'Unverified'])->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertSame('pending', $payment->fresh()->status);
    }

    private function configureAccounts(): void
    {
        config(['services.paymongo.secret_key' => null, 'payments.gcash.account_name' => 'Test Resort', 'payments.gcash.number' => '09171234567', 'payments.bank_transfer' => ['bank_name' => 'Test Bank', 'account_name' => 'Test Resort', 'account_number' => '1234567890']]);
    }

    public function test_owner_saves_verified_receiving_accounts_for_guest_lookup(): void
    {
        config(['services.paymongo.secret_key' => null]);
        $owner = User::factory()->create(['role' => 'owner']);
        $booking = $this->booking('confirmed');
        $settings = array_replace(ResortSetting::values(), ['gcash_account_name' => 'Resort Merchant', 'gcash_number' => '09171234567', 'bank_name' => 'Resort Bank', 'bank_account_name' => 'Resort Merchant', 'bank_account_number' => '1234567890']);

        $this->actingAs($owner)->putJson('/api/v1/settings', $settings)->assertOk();

        $this->assertDatabaseHas('resort_settings', ['key' => 'bank_account_number', 'value' => '1234567890']);
        $this->postJson('/api/v1/lookup', $this->credentials($booking))->assertOk()->assertJsonPath('payment_accounts.bank_transfer.number', '1234567890')->assertJsonPath('payment_accounts.gcash.account_name', 'Resort Merchant');
    }

    public function test_unconfigured_account_blocks_transfer_submission(): void
    {
        config(['payments.gcash.account_name' => null, 'payments.gcash.number' => null]);
        $booking = $this->booking('confirmed');

        $this->submitProof($booking, $this->proof($booking))->assertUnprocessable()->assertJsonValidationErrors('method');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_staff_can_record_cash_balance_through_existing_booking_page(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = $this->booking('confirmed');
        $booking->update(['payment_method' => 'gcash']);
        Payment::create(['booking_id' => $booking->id, 'amount' => 350, 'method' => 'gcash', 'status' => 'paid']);

        $this->actingAs($staff)->get(route('bookings.show', $booking))->assertOk()->assertSee('Payment method received');
        $this->post(route('payments.store'), ['booking_id' => $booking->id, 'method' => 'cash', 'amount' => 650])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payments', ['booking_id' => $booking->id, 'method' => 'cash', 'amount' => 650, 'status' => 'paid']);
        $this->assertSame('gcash', $booking->fresh()->payment_method);
    }

    private function submitProof(Booking $booking, array $data): TestResponse
    {
        return $this->actingAs($booking->customerAccount)->postJson(route('payments.submit', $booking), $data);
    }

    private function booking(string $status): Booking
    {
        return Booking::factory()->create(['status' => $status, 'created_by' => null, 'payment_method' => 'gcash', 'customer_user_id' => User::factory()->create(['role' => 'user'])->id, 'lookup_hash' => hash('sha256', 'private-key'), 'total_amount' => 1000, 'deposit_amount' => 350]);
    }

    /** @return array{reference: string, secret: string} */
    private function credentials(Booking $booking): array
    {
        return ['reference' => $booking->reference, 'secret' => 'private-key'];
    }

    /** @return array<string, mixed> */
    private function proof(Booking $booking, string $method = 'gcash'): array
    {
        return array_replace($this->credentials($booking), ['method' => $method, 'amount' => 1000, 'reference' => '1234567890123', 'receipt' => UploadedFile::fake()->create('receipt.pdf', 10, 'application/pdf')]);
    }
}
