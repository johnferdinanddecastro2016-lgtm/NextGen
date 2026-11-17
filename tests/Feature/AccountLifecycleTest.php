<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AccountLifecycleTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_can_deactivate_reactivate_and_delete_an_account_without_losing_bookings(): void
    {
        $admin = User::factory()->create(['role' => 'owner']);
        $customer = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create(['created_by' => $customer->id]);
        DB::table('sessions')->insert(['id' => 'test-session', 'user_id' => $customer->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($admin)->get(route('users.index'))->assertOk()->assertSee('Deactivate')->assertSee('Delete account');
        $this->patch(route('users.update-status', $customer), ['is_active' => false])->assertSessionHasNoErrors();
        $this->assertFalse($customer->fresh()->is_active);
        $this->assertDatabaseMissing('sessions', ['user_id' => $customer->id]);
        $this->patch(route('users.update-status', $customer), ['is_active' => true])->assertSessionHasNoErrors();
        $this->assertTrue($customer->fresh()->is_active);
        $this->delete(route('users.destroy', $customer))->assertSessionHasNoErrors();

        $this->assertSoftDeleted($customer);
        $this->assertModelExists($booking);
        $this->assertDatabaseHas('activities', ['type' => 'user_deleted', 'subject_id' => $customer->id]);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_inactive_and_deleted_accounts_cannot_log_in(bool $deleted): void
    {
        $customer = User::factory()->create(['is_active' => false]);
        if ($deleted) {
            $customer->delete();
        }

        $this->post(route('login.submit'), ['login' => $customer->email, 'password' => 'password'])->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_existing_session_is_rejected_for_an_inactive_account(): void
    {
        $customer = User::factory()->create(['role' => 'user', 'is_active' => false]);

        $this->actingAs($customer)->get(route('resources.index'))->assertRedirectToRoute('login');

        $this->assertGuest();
    }

    #[TestWith(['staff'])]
    #[TestWith(['user'])]
    public function test_unprivileged_roles_cannot_manage_accounts(string $role): void
    {
        $actor = User::factory()->create(['role' => $role]);
        $customer = User::factory()->create(['role' => 'user']);

        $this->actingAs($actor)->delete(route('users.destroy', $customer))->assertForbidden();
        $this->patch(route('users.update-status', $customer), ['is_active' => false])->assertForbidden();
        $this->post(route('users.store'), [])->assertForbidden();

        $this->assertTrue($customer->fresh()->is_active);
    }

    public function test_admin_account_cannot_be_deactivated_or_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'owner']);
        $otherAdmin = User::factory()->create(['role' => 'owner']);

        $this->actingAs($admin)->delete(route('users.destroy', $admin))->assertForbidden();
        $this->patch(route('users.update-status', $admin), ['is_active' => false])->assertForbidden();
        $this->delete(route('users.destroy', $otherAdmin))->assertForbidden();

        $this->assertDatabaseCount('users', 2);
    }

    #[TestWith(['staff'])]
    #[TestWith(['manager'])]
    public function test_owner_can_create_and_edit_team_accounts(string $role): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $data = ['name' => 'New team member', 'username' => 'newmember', 'email' => 'newmember@example.test', 'password' => 'secure-password', 'password_confirmation' => 'secure-password', 'role' => $role];

        $this->actingAs($owner)->from(route('users.index'))->post(route('users.store'), $data)
            ->assertRedirectToRoute('users.index')->assertSessionHasNoErrors();
        $member = User::where('email', $data['email'])->sole();
        $originalPassword = $member->password;

        $this->assertTrue(Hash::check('secure-password', $originalPassword));
        $this->assertTrue($member->is_active);
        $this->assertSame($role, $member->role);
        $this->assertDatabaseHas('activities', ['user_id' => $owner->id, 'type' => 'user_created', 'subject_id' => $member->id]);

        $this->put(route('users.update', $member), array_replace($data, ['name' => 'Updated member', 'password' => null]))
            ->assertRedirectToRoute('users.index')->assertSessionHasNoErrors();

        $this->assertSame('Updated member', $member->fresh()->name);
        $this->assertSame($originalPassword, $member->fresh()->password);
        $this->assertDatabaseHas('activities', ['user_id' => $owner->id, 'type' => 'user_updated', 'subject_id' => $member->id]);
    }

    public function test_manager_can_administer_staff_but_cannot_escalate_privileges(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $data = ['name' => 'New staff', 'username' => 'newstaff', 'email' => 'newstaff@example.test', 'password' => 'secure-password', 'password_confirmation' => 'secure-password', 'role' => 'staff'];

        $this->actingAs($manager)->get(route('users.index'))->assertOk()->assertSee('Add account');
        $this->from(route('users.index'))->post(route('users.store'), $data)->assertRedirectToRoute('users.index')->assertSessionHasNoErrors();
        $staff = User::where('email', $data['email'])->sole();
        $this->put(route('users.update', $staff), array_replace($data, ['name' => 'Updated staff', 'password' => null]))->assertRedirectToRoute('users.index')->assertSessionHasNoErrors();
        $this->put(route('users.update-role', $staff), ['role' => 'owner'])->assertForbidden();
        $this->patch(route('users.update-status', $staff), ['is_active' => false])->assertRedirectToRoute('users.index');

        $this->assertSame('Updated staff', $staff->fresh()->name);
        $this->assertSame('staff', $staff->fresh()->role);
        $this->assertFalse($staff->fresh()->is_active);
        $this->assertDatabaseHas('activities', ['user_id' => $manager->id, 'type' => 'user_deactivated', 'subject_id' => $staff->id]);
    }
}
