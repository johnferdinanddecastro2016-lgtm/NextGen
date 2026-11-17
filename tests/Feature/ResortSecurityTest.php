<?php

namespace Tests\Feature;

use App\BookingStatusNotification;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\ResortSetting;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ResortSecurityTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['dashboard'])]
    #[TestWith(['bookings'])]
    #[TestWith(['customers'])]
    #[TestWith(['payments'])]
    #[TestWith(['users'])]
    #[TestWith(['activity'])]
    #[TestWith(['notifications'])]
    public function test_guest_cannot_read_management_api(string $endpoint): void
    {
        $this->getJson('/api/v1/'.$endpoint)->assertUnauthorized();
    }

    #[TestWith(['staff', 'users'])]
    #[TestWith(['user', 'users'])]
    #[TestWith(['staff', 'activity'])]
    #[TestWith(['manager', 'activity'])]
    #[TestWith(['staff', 'notifications'])]
    #[TestWith(['manager', 'notifications'])]
    #[TestWith(['user', 'dashboard'])]
    #[TestWith(['user', 'customers'])]
    #[TestWith(['user', 'bookings'])]
    #[TestWith(['user', 'payments'])]
    public function test_role_cannot_read_restricted_records(string $role, string $endpoint): void
    {
        $actor = User::factory()->create(['role' => $role]);

        $this->actingAs($actor)->getJson('/api/v1/'.$endpoint)->assertForbidden();
    }

    public function test_customer_cannot_create_or_update_listings_through_either_interface(): void
    {
        $actor = User::factory()->create(['role' => 'user']);
        $room = Resource::factory()->create();

        $this->actingAs($actor)->postJson('/api/v1/resources', [])->assertForbidden();
        $this->postJson('/api/v1/resources/'.$room->id, [])->assertForbidden();
        $this->postJson('/resources', [])->assertForbidden();
        $this->putJson('/resources/'.$room->id, [])->assertForbidden();

        $this->assertModelExists($room);
    }

    public function test_staff_cannot_create_accounts_through_either_interface(): void
    {
        $actor = User::factory()->create(['role' => 'staff']);

        $this->actingAs($actor)->postJson('/api/v1/users', [])->assertForbidden();
        $this->postJson('/users', [])->assertForbidden();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_staff_cannot_read_revenue_reports_or_write_policies(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->getJson('/api/v1/reports')->assertForbidden();
        $this->putJson('/api/v1/settings', [])->assertForbidden();

        $this->assertDatabaseCount('resort_settings', 0);
    }

    public function test_deactivated_account_cannot_login_or_use_existing_api_session(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'is_active' => false, 'password' => 'test-password']);

        $this->postJson('/api/v1/login', ['login' => $user->email, 'password' => 'test-password'])->assertUnprocessable();
        $this->actingAs($user)->getJson('/api/v1/dashboard')->assertUnauthorized();

        $this->assertGuest();
    }

    public function test_last_active_owner_cannot_be_demoted_or_deactivated(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $data = ['name' => $owner->name, 'username' => $owner->username, 'email' => $owner->email, 'role' => 'staff', 'is_active' => false];

        $this->actingAs($owner)->putJson('/api/v1/users/'.$owner->id, $data)->assertUnprocessable()->assertJsonValidationErrors('role');

        $this->assertSame('owner', $owner->fresh()->role);
        $this->assertTrue($owner->fresh()->is_active);
    }

    public function test_owner_can_create_staff_and_change_password_with_hashed_storage(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $data = ['name' => 'New staff', 'username' => 'newstaff', 'email' => 'staff@example.test', 'role' => 'staff', 'is_active' => true, 'password' => 'a-long-secret-password', 'password_confirmation' => 'a-long-secret-password'];

        $created = $this->actingAs($owner)->postJson('/api/v1/users', $data)->assertOk()->assertJsonMissingPath('password');
        $staff = User::findOrFail($created->json('id'));

        $this->assertTrue(Hash::check('a-long-secret-password', $staff->password));
        $this->putJson('/api/v1/users/'.$staff->id, array_replace($data, ['is_active' => false]))->assertOk();
        $this->assertFalse($staff->fresh()->is_active);
        $this->assertDatabaseHas('activities', ['subject_id' => $staff->id, 'type' => 'user_saved']);
    }

    public function test_client_cannot_escalate_roles_by_logging_in(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'password' => 'test-password']);

        $this->postJson('/api/v1/login', ['login' => $staff->username, 'password' => 'test-password', 'role' => 'owner'])->assertOk()->assertJsonPath('user.role', 'staff')->assertJsonMissingPath('user.password');

        $this->assertDatabaseHas('activities', ['user_id' => $staff->id, 'type' => 'login']);
    }

    public function test_guest_listing_endpoint_never_exposes_archived_listings(): void
    {
        Resource::factory()->create(['is_active' => false, 'status' => 'archived']);

        $this->getJson('/api/v1/resources?all=1')->assertOk()->assertJsonCount(0, 'data');
    }

    #[TestWith(['staff'])]
    #[TestWith(['manager'])]
    public function test_operational_roles_cannot_cancel_outside_an_owner_configured_notice_window(string $role): void
    {
        Notification::fake();
        $this->travelTo('2026-11-06 10:00:00');
        ResortSetting::create(['key' => 'cancellation_notice_hours', 'value' => '72']);
        $actor = User::factory()->create(['role' => $role]);
        $booking = Booking::factory()->create(['check_in' => '2026-11-07', 'check_out' => '2026-11-08']);

        $this->actingAs($actor)->patchJson('/api/v1/bookings/'.$booking->id, ['status' => 'cancelled', 'cancellation_reason' => 'Guest request'])->assertUnprocessable()->assertJsonValidationErrors('check_in');

        $this->assertSame('pending', $booking->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_owner_policy_override_is_audited(): void
    {
        Notification::fake();
        $this->travelTo('2026-11-06 10:00:00');
        ResortSetting::create(['key' => 'cancellation_notice_hours', 'value' => '72']);
        $owner = User::factory()->create(['role' => 'owner']);
        $booking = Booking::factory()->create(['check_in' => '2026-11-07', 'check_out' => '2026-11-08']);

        $this->actingAs($owner)->patchJson('/api/v1/bookings/'.$booking->id, ['status' => 'cancelled', 'cancellation_reason' => 'Owner-approved exception'])->assertOk();

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertTrue(Activity::where('subject_id', $booking->id)->where('description', 'like', '%owner policy override%')->exists());
        Notification::assertSentOnDemand(BookingStatusNotification::class);
    }
}
