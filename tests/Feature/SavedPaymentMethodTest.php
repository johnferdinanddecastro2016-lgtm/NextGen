<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SavedPaymentMethodTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['gcash', 'GCash'])]
    #[TestWith(['bank_transfer', 'Bank Transfer'])]
    public function test_payment_form_displays_only_saved_method_without_selector(string $method, string $label): void
    {
        config(['services.paymongo.secret_key' => null]);
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $user->id, 'status' => 'confirmed', 'payment_method' => $method]);

        $this->actingAs($user)->get(route('bookings.show', $booking))->assertOk()
            ->assertSee('Payment method selected during booking')->assertSee($label)
            ->assertSee('name="method" value="'.$method.'"', false)
            ->assertDontSee('Choose a payment method')->assertDontSee('type="radio"', false);
    }

    public function test_cash_booking_shows_front_desk_instructions_without_transfer_form(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $user->id, 'status' => 'confirmed', 'payment_method' => 'cash']);

        $this->actingAs($user)->get(route('bookings.show', $booking))->assertOk()
            ->assertSee('Please pay cash at the resort front desk')->assertDontSee('data-customer-payment', false)->assertDontSee('Choose a payment method');
    }

    #[TestWith(['gcash'])]
    #[TestWith(['bank_transfer'])]
    public function test_customer_cannot_switch_saved_transfer_method_to_cash(string $method): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $user->id, 'status' => 'confirmed', 'payment_method' => $method]);

        $this->actingAs($user)->post(route('payments.submit', $booking), ['method' => 'cash'])->assertSessionHasErrors('method');

        $this->assertSame($method, $booking->fresh()->payment_method);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_booking_without_saved_method_requests_resort_assistance(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $user->id, 'status' => 'confirmed', 'payment_method' => null]);

        $this->actingAs($user)->get(route('bookings.show', $booking))->assertOk()->assertSee('No payment method was saved')->assertDontSee('data-customer-payment', false);
        $this->post(route('payments.submit', $booking), ['method' => 'cash'])->assertSessionHasErrors('method');

        $this->assertNull($booking->fresh()->payment_method);
    }
}
