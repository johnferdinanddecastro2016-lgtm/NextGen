<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FullTransferPaymentTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['gcash'])]
    #[TestWith(['bank_transfer'])]
    public function test_exact_full_balance_is_prefilled_readonly_and_submitted_for_manual_verification(string $method): void
    {
        Storage::fake('local');
        config(['services.paymongo.enabled' => false, 'payments.gcash.number' => '09171234567', 'payments.gcash.account_name' => 'Resort', 'payments.bank_transfer' => ['bank_name' => 'Bank', 'account_number' => '123456789', 'account_name' => 'Resort']]);
        $customer = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['customer_user_id' => $customer->id, 'status' => 'confirmed', 'payment_method' => $method, 'total_amount' => 5000]);
        Payment::create(['booking_id' => $booking->id, 'amount' => 500, 'method' => 'cash', 'status' => 'paid']);

        $this->actingAs($customer)->withSession(['_old_input' => ['amount' => 1]])->get(route('bookings.show', $booking))
            ->assertOk()->assertSee('Full payment amount (PHP)')->assertSee('value="4500.00" readonly required', false);
        $this->post(route('payments.submit', $booking), ['method' => $method, 'amount' => 4500, 'reference' => '1234567890123', 'receipt' => UploadedFile::fake()->image('receipt.jpg')])->assertSessionHasNoErrors()->assertRedirectToRoute('bookings.show', $booking);

        $this->assertDatabaseHas('payments', ['booking_id' => $booking->id, 'amount' => 4500, 'method' => $method, 'status' => 'pending']);
        $this->assertSame(500.0, (float) $booking->payments()->where('status', 'paid')->sum('amount'));
    }

    #[TestWith(['gcash', 1750])]
    #[TestWith(['bank_transfer', 1750])]
    #[TestWith(['gcash', 4999.99])]
    #[TestWith(['bank_transfer', 5000.01])]
    public function test_modified_amounts_cannot_create_a_payment_or_upload_files(string $method, float $amount): void
    {
        Storage::fake('local');
        config(['services.paymongo.enabled' => false, 'payments.gcash.number' => '09171234567', 'payments.gcash.account_name' => 'Resort', 'payments.bank_transfer' => ['bank_name' => 'Bank', 'account_number' => '123456789', 'account_name' => 'Resort']]);
        $customer = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['customer_user_id' => $customer->id, 'status' => 'confirmed', 'payment_method' => $method, 'total_amount' => 5000]);

        $this->actingAs($customer)->postJson(route('payments.submit', $booking), ['method' => $method, 'amount' => $amount, 'reference' => '9876543210123', 'receipt' => UploadedFile::fake()->image('receipt.jpg')])->assertUnprocessable()->assertJsonValidationErrors('amount');

        $this->assertDatabaseCount('payments', 0);
        Storage::disk('local')->assertDirectoryEmpty('/');
    }

    public function test_secure_checkout_rejects_a_partial_amount_before_contacting_the_provider(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.paymongo.com/v2/checkout_sessions' => Http::response([])]);
        config(['services.paymongo.enabled' => true, 'services.paymongo.secret_key' => 'sk_test_full', 'services.paymongo.webhook_secret' => 'test-secret']);
        $customer = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['customer_user_id' => $customer->id, 'status' => 'confirmed', 'payment_method' => 'gcash']);

        $this->actingAs($customer)->postJson(route('payments.submit', $booking), ['method' => 'gcash', 'amount' => 1750])->assertUnprocessable()->assertJsonValidationErrors('amount');

        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }
}
