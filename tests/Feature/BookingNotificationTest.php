<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BookingNotificationTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::setUp();
        $this->beforeApplicationDestroyed(static function (): void {
            RefreshDatabaseState::$migrated = false;
        });
    }

    public function test_committed_booking_queues_an_encrypted_notification_that_the_worker_can_deliver(): void
    {
        $this->travelTo('2026-11-05 10:00:00');
        config(['mail.default' => 'array', 'queue.default' => 'database']);
        $staff = User::factory()->create(['role' => 'staff']);
        $room = Resource::factory()->create();
        $data = ['resource_id' => $room->id, 'guest_phone' => '09171234567', 'guest_address' => 'Manila', 'guests' => 2, 'payment_method' => 'cash', 'privacy_consent' => true, 'guest_name' => 'Guest', 'guest_email' => 'guest@example.test', 'check_in' => '2026-12-01', 'check_out' => '2026-12-02'];

        $this->actingAs($staff)->post(route('bookings.store'), $data)->assertRedirectToRoute('bookings.show', ['booking' => 1])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('jobs', 1);
        $payload = DB::table('jobs')->value('payload');
        $this->assertStringNotContainsString('guest@example.test', $payload);
        Queue::connection('database')->pop()->fire();
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertSame('guest@example.test', $messages->first()->getOriginalMessage()->getTo()[0]->getAddress());
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_rejected_booking_does_not_queue_a_notification(): void
    {
        $this->travelTo('2026-11-05 10:00:00');
        $staff = User::factory()->create(['role' => 'staff']);
        $room = Resource::factory()->create();
        Booking::factory()->create(['resource_id' => $room->id, 'check_in' => '2026-12-01', 'check_out' => '2026-12-03']);
        $data = ['resource_id' => $room->id, 'guest_phone' => '09171234567', 'guest_address' => 'Manila', 'guests' => 2, 'payment_method' => 'cash', 'privacy_consent' => true, 'guest_name' => 'Guest', 'guest_email' => 'guest@example.test', 'check_in' => '2026-12-02', 'check_out' => '2026-12-04'];

        $this->actingAs($staff)->post(route('bookings.store'), $data)->assertSessionHasErrors('resource_id');

        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('bookings', 1);
    }

    #[TestWith(['staff'])]
    #[TestWith(['owner'])]
    #[TestWith(['manager'])]
    public function test_confirmation_emails_the_guest_and_unchanged_saves_do_not_repeat_it(string $role): void
    {
        $this->travelTo('2026-11-05 10:00:00');
        config(['mail.default' => 'array', 'queue.default' => 'database', 'sms.enabled' => false]);
        $staff = User::factory()->create(['role' => $role]);
        $booking = Booking::factory()->create(['payment_method' => 'cash', 'guest_email' => 'customer@gmail.com']);
        $booking->payments()->create(['amount' => $booking->deposit_amount, 'method' => 'cash', 'status' => 'paid', 'paid_at' => now()]);

        $this->actingAs($staff)->put(route('bookings.update', $booking), ['status' => 'confirmed'])
            ->assertRedirectToRoute('bookings.index')->assertSessionHasNoErrors();

        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertDatabaseHas('notification_deliveries', ['booking_id' => $booking->id, 'event' => 'confirmed', 'channel' => 'mail']);
        Queue::connection('database')->pop()->fire();
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $message = $messages->first()->getOriginalMessage();
        $this->assertSame('customer@gmail.com', $message->getTo()[0]->getAddress());
        $this->assertSame('Booking #'.$booking->id.' - Confirmed', $message->getSubject());
        $this->assertStringContainsString($booking->reference, $message->getHtmlBody());

        $this->put(route('bookings.update', $booking), ['status' => 'confirmed', 'notes' => 'Guest called'])
            ->assertRedirectToRoute('bookings.index')->assertSessionHasNoErrors();

        $this->assertDatabaseCount('notification_deliveries', 1);
        $this->assertDatabaseCount('jobs', 0);
    }
}
