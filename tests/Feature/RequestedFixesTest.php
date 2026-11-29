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

class RequestedFixesTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['091234567890'])]
    #[TestWith(['09123abc456'])]
    public function test_profile_rejects_invalid_contact_numbers(string $phone): void
    {
        $user = User::factory()->create(['role' => 'user', 'phone' => '09123456789']);
        $this->actingAs($user)->put(route('profile.update'), ['name' => $user->name, 'username' => $user->username, 'email' => $user->email, 'phone' => $phone])->assertSessionHasErrors('phone');
        $this->assertSame('09123456789', $user->fresh()->phone);
    }

    #[TestWith(['ABC123'])]
    #[TestWith(['123-456'])]
    #[TestWith(['123 456'])]
    public function test_pay_now_rejects_non_numeric_references(string $reference): void
    {
        config(['services.paymongo.enabled' => false]);
        $user = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $user->id, 'status' => 'confirmed', 'payment_method' => 'gcash']);
        $this->actingAs($user)->post(route('payments.submit', $booking), ['method' => 'gcash', 'amount' => 100, 'reference' => $reference])->assertSessionHasErrors('reference');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_photos_use_the_current_site_and_archived_rooms_are_hidden(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        Resource::factory()->create(['name' => 'Visible cottage', 'image' => 'uploads/resources/cottage.jpg']);
        Resource::factory()->create(['name' => 'Archived cottage', 'status' => 'archived', 'is_active' => false]);
        $this->actingAs($user)->get(route('resources.index'))->assertOk()->assertSee('src="/storage/uploads/resources/cottage.jpg"', false)->assertDontSee('Archived cottage');
    }

    public function test_staff_listing_hides_archived_rooms_and_keeps_booking_history(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $room = Resource::factory()->create(['status' => 'archived', 'is_active' => false]);
        $booking = Booking::factory()->create(['resource_id' => $room->id]);
        $this->actingAs($staff)->getJson('/api/v1/resources?all=1')->assertOk()->assertJsonCount(0, 'data');
        $this->assertModelExists($booking);
        $this->assertModelExists($room);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_archived_status_is_rejected_when_saving_rooms(bool $api): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $data = ['name' => 'New room', 'type' => 'Room', 'rate' => 1000, 'capacity' => 2, 'status' => 'archived'];
        $this->actingAs($owner);
        if ($api) {
            $this->postJson('/api/v1/resources', $data)->assertUnprocessable()->assertJsonValidationErrors('status');
        } else {
            $this->post(route('resources.store'), $data)->assertSessionHasErrors('status');
        }
        $this->assertDatabaseCount('resources', 0);
    }

    public function test_customer_login_still_requires_otp_with_an_old_trust_cookie(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'sender@example.test', 'mail.mailers.smtp.username' => 'sender@example.test', 'mail.mailers.smtp.password' => 'test-password']);
        Notification::fake();
        $user = User::factory()->unverified()->create(['role' => 'user']);
        $this->withCookie('trusted_device', str_repeat('a', 64))->post(route('login.submit'), ['login' => $user->email, 'password' => 'password'])->assertRedirectToRoute('login.otp');
        $this->assertGuest();
        Notification::assertSentOnDemand(LoginOtpNotification::class);
        $this->get(route('login.otp'))->assertOk()->assertDontSee('Trust this device');
    }
}
