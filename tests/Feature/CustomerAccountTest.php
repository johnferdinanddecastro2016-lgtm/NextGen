<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CustomerAccountTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_can_only_see_their_own_bookings_and_payments(): void
    {
        $customer = User::factory()->create(['role' => 'user']);
        $otherCustomer = User::factory()->create(['role' => 'user']);
        $resource = Resource::factory()->create();
        $ownBooking = $this->createBooking($resource, $customer, 'My Guest Name');
        $otherBooking = $this->createBooking($resource, $otherCustomer, 'Other Guest Name');
        Payment::create([
            'booking_id' => $ownBooking->id,
            'amount' => 1000,
            'method' => 'cash',
            'status' => 'paid',
        ]);
        Payment::create([
            'booking_id' => $otherBooking->id,
            'amount' => 9000,
            'method' => 'cash',
            'status' => 'paid',
        ]);

        $this->actingAs($customer)->get(route('my-booking'))->assertOk()
            ->assertSee('My Booking')->assertSee('My Guest Name')->assertDontSee('Other Guest Name')
            ->assertSee(route('my-payments'), false);
        $this->get(route('my-payments'))->assertOk()
            ->assertSee('My Payments')->assertSee('My Guest Name')
            ->assertSee('1,000.00')->assertDontSee('Other Guest Name')->assertDontSee('9,000.00')
            ->assertSee(route('my-booking'), false);
    }

    public function test_admin_cannot_access_customer_account_pages(): void
    {
        $admin = User::factory()->create(['role' => 'owner']);

        $this->actingAs($admin)->get(route('my-booking'))->assertForbidden();
        $this->get(route('my-payments'))->assertForbidden();
    }

    private function createBooking(Resource $resource, User $customer, string $guestName): Booking
    {
        return Booking::create([
            'resource_id' => $resource->id,
            'guest_name' => $guestName,
            'guest_email' => $customer->email,
            'check_in' => '2026-12-01',
            'check_out' => '2026-12-02',
            'status' => 'pending',
            'total_amount' => 5000,
            'deposit_amount' => 1750,
            'created_by' => $customer->id,
        ]);
    }
}
