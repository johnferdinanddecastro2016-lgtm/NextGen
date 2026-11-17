<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PaymentBadgeTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['owner'])]
    #[TestWith(['manager'])]
    #[TestWith(['staff'])]
    public function test_new_payments_show_a_badge_and_opening_payments_clears_only_that_users_badge(string $role): void
    {
        $viewer = User::factory()->create(['role' => $role]);
        $otherStaff = User::factory()->create(['role' => 'staff']);
        $payment = $this->payment();

        $this->actingAs($viewer)->get(route('resources.index'))->assertOk()
            ->assertSee('aria-label="1 new payments"', false);
        $this->getJson(route('payments.unread-count'))->assertOk()->assertExactJson(['count' => 1]);
        $this->get(route('payments.index'))->assertOk()->assertViewHas('unreadPayments', 0);

        $this->getJson(route('payments.unread-count'))->assertOk()->assertExactJson(['count' => 0]);
        $this->assertSame($payment->id, $viewer->fresh()->payments_last_seen_id);
        $this->actingAs($otherStaff)->getJson(route('payments.unread-count'))->assertOk()->assertExactJson(['count' => 1]);
    }

    public function test_a_new_payment_reappears_after_payments_were_viewed_and_reading_the_count_does_not_clear_it(): void
    {
        $viewer = User::factory()->create(['role' => 'owner']);
        $first = $this->payment();
        $this->actingAs($viewer)->get(route('payments.index'))->assertOk();
        $this->payment();

        $this->getJson(route('payments.unread-count'))->assertOk()->assertExactJson(['count' => 1]);

        $this->getJson(route('payments.unread-count'))->assertOk()->assertExactJson(['count' => 1]);
        $this->assertSame($first->id, $viewer->fresh()->payments_last_seen_id);
    }

    public function test_an_older_page_cannot_move_the_viewed_marker_backwards(): void
    {
        $viewer = User::factory()->create(['role' => 'staff']);
        $first = $this->payment();
        $second = $this->payment();
        $viewer->markPaymentsViewed($second->id);

        $viewer->markPaymentsViewed($first->id);

        $this->assertSame($second->id, $viewer->fresh()->payments_last_seen_id);
        $this->assertSame(0, $viewer->unreadPaymentsCount());
    }

    public function test_customers_cannot_access_the_staff_payment_count_or_see_its_badge(): void
    {
        $customer = User::factory()->create(['role' => 'user']);
        $this->payment();

        $this->actingAs($customer)->getJson(route('payments.unread-count'))->assertForbidden();

        $this->get(route('resources.index'))->assertOk()->assertDontSee('data-payment-unread-badge', false);
        $this->assertSame(0, $customer->fresh()->payments_last_seen_id);
    }

    public function test_guests_cannot_read_payment_counts(): void
    {
        $this->getJson(route('payments.unread-count'))->assertUnauthorized();
    }

    public function test_viewing_payments_does_not_approve_a_pending_payment(): void
    {
        $viewer = User::factory()->create(['role' => 'owner']);
        $payment = $this->payment();

        $this->actingAs($viewer)->get(route('payments.index'))->assertOk();

        $this->assertSame('pending', $payment->fresh()->status);
    }

    private function payment(): Payment
    {
        $booking = Booking::factory()->create();

        return Payment::create(['booking_id' => $booking->id, 'amount' => 100, 'method' => 'gcash', 'status' => 'pending']);
    }
}
