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

class ReceiptPreviewTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['user'])]
    #[TestWith(['staff'])]
    #[TestWith(['manager'])]
    #[TestWith(['owner'])]
    public function test_authorized_user_can_view_inline_receipt_and_still_download_it(string $role): void
    {
        Storage::fake('local');
        $customer = User::factory()->create(['role' => 'user']);
        $actor = $role === 'user' ? $customer : User::factory()->create(['role' => $role]);
        $booking = Booking::factory()->create(['created_by' => $customer->id, 'status' => 'confirmed']);
        $path = UploadedFile::fake()->image('receipt.jpg')->store('payment-receipts', 'local');
        $payment = Payment::create(['booking_id' => $booking->id, 'method' => 'gcash', 'amount' => 280, 'status' => 'pending', 'receipt_path' => $path]);

        $preview = $this->actingAs($actor)->get(route('payments.receipt', ['payment' => $payment, 'preview' => 1]))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringStartsWith('inline;', $preview->headers->get('Content-Disposition'));
        $this->assertSame(Storage::disk('local')->get($path), $preview->streamedContent());
        $this->get(route('bookings.show', $booking))->assertOk()->assertSee('Uploaded payment receipt')->assertSee('preview=1', false)->assertSee('Open full receipt');
        $this->get(route('payments.receipt', $payment))->assertOk()->assertDownload();
    }

    public function test_another_customer_cannot_view_receipt(): void
    {
        Storage::fake('local');
        $other = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create();
        $path = UploadedFile::fake()->image('receipt.jpg')->store('payment-receipts', 'local');
        $payment = Payment::create(['booking_id' => $booking->id, 'method' => 'gcash', 'amount' => 280, 'status' => 'pending', 'receipt_path' => $path]);

        $this->actingAs($other)->get(route('payments.receipt', ['payment' => $payment, 'preview' => 1]))->assertNotFound();
    }

    public function test_pdf_receipt_has_view_link_and_inline_pdf_response(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $user->id]);
        Storage::disk('local')->put('payment-receipts/proof.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");
        $payment = Payment::create(['booking_id' => $booking->id, 'method' => 'gcash', 'amount' => 280, 'status' => 'pending', 'receipt_path' => 'payment-receipts/proof.pdf']);

        $this->actingAs($user)->get(route('payments.receipt', ['payment' => $payment, 'preview' => 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('bookings.show', $booking))->assertOk()->assertSee('PDF payment receipt attached.')->assertSee('Open full receipt');
    }

    public function test_unsafe_content_cannot_be_previewed_inline(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $user->id]);
        Storage::disk('local')->put('payment-receipts/proof.html', '<html><script>alert(1)</script></html>');
        $payment = Payment::create(['booking_id' => $booking->id, 'method' => 'gcash', 'amount' => 280, 'status' => 'pending', 'receipt_path' => 'payment-receipts/proof.html']);

        $this->actingAs($user)->get(route('payments.receipt', ['payment' => $payment, 'preview' => 1]))->assertStatus(415);
    }
}
