<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Resource;
use App\Models\User;
use App\Notifications\LoginOtpNotification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RoomBookingTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['user', 'resources.index'])]
    #[TestWith(['staff', 'staff.dashboard'])]
    #[TestWith(['owner', 'owner.dashboard'])]
    public function test_login_opens_the_correct_role_home(string $role, string $route): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'sender@example.test', 'mail.mailers.smtp.username' => 'sender@example.test', 'mail.mailers.smtp.password' => 'test-only']);
        $user = User::factory()->create(['role' => $role]);

        $response = $this->post(route('login.submit'), ['login' => $user->email, 'password' => 'password']);
        if ($role === 'user') {
            $response->assertRedirectToRoute('login.otp');
            $this->assertGuest();
            $code = '';
            Notification::assertSentOnDemand(LoginOtpNotification::class, function ($notification, $channels, $notifiable) use (&$code): bool {
                preg_match('/\b[0-9]{6}\b/', implode(' ', $notification->toMail($notifiable)->introLines), $matches);
                $code = $matches[0] ?? '';

                return $code !== '';
            });
            $this->post(route('login.otp.verify'), ['code' => $code])->assertRedirectToRoute($route);
        } else {
            $response->assertRedirectToRoute($route);
            Notification::assertNothingSent();
        }
        $this->assertAuthenticatedAs($user);
    }

    public function test_user_browses_rooms_without_dashboard_or_add_access(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $room = Resource::factory()->create();

        $this->actingAs($user)->get(route('resources.index'))->assertOk()
            ->assertDontSee('>Dashboard<', false)->assertDontSee(route('resources.create'), false)
            ->assertSee(route('customer.book'));
        $this->get(route('resources.show', $room))->assertOk()->assertSee('Book now')->assertSee(route('customer.book', ['resource_id' => $room->id]), false);
        $this->get(route('resources.create'))->assertForbidden();
        $this->post(route('resources.store'), [])->assertForbidden();
        $this->get(route('dashboard'))->assertRedirectToRoute('resources.index');
    }

    public function test_user_must_contact_staff_instead_of_creating_a_booking(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $room = Resource::factory()->create();
        $this->actingAs($user)->get(route('bookings.create', ['resource_id' => $room->id]))->assertForbidden();
        $this->post(route('bookings.store'), ['resource_id' => $room->id])->assertForbidden();
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_user_cannot_access_another_users_booking_or_change_status(): void
    {
        $other = User::factory()->create(['role' => 'user']);
        $user = User::factory()->create(['role' => 'user']);
        $room = Resource::factory()->create();
        $booking = Booking::create([
            'resource_id' => $room->id, 'guest_name' => 'Other Guest', 'guest_email' => $other->email,
            'check_in' => '2026-12-01', 'check_out' => '2026-12-02',
            'status' => 'pending', 'total_amount' => 2500, 'deposit_amount' => 875, 'created_by' => $other->id,
        ]);

        $this->actingAs($user)->get(route('bookings.index'))->assertOk()->assertDontSee('Other Guest');
        $this->get(route('bookings.show', $booking))->assertNotFound();
        $this->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertForbidden();
        $this->post(route('payments.store'), [])->assertForbidden();
        $this->assertSame('pending', $booking->fresh()->status);
    }
}
