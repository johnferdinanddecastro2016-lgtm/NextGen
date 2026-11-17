<?php

namespace Tests\Feature;

use App\Models\ResortSetting;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RequirementIntegrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['owner'])]
    #[TestWith(['manager'])]
    public function test_account_forms_are_available_to_authorized_administrators(string $role): void
    {
        $actor = User::factory()->create(['role' => $role]);
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($actor)->get(route('users.create'))->assertOk()->assertSee('name="password_confirmation"', false);
        $this->get(route('users.edit', $staff))->assertOk()->assertSee($staff->email)->assertSee('Save account');
        $this->get(route('users.index'))->assertOk()->assertSee(route('users.create'), false)->assertSee(route('users.edit', $staff), false);
    }

    #[TestWith(['owner'])]
    #[TestWith(['manager'])]
    public function test_manager_cannot_change_protected_accounts_through_web_or_api(string $targetRole): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $target = User::factory()->create(['role' => $targetRole, 'name' => 'Protected administrator']);
        $data = ['name' => 'Changed', 'username' => $target->username, 'email' => $target->email, 'role' => 'staff', 'is_active' => false];

        $this->actingAs($manager)->get(route('users.edit', $target))->assertForbidden();
        $this->put(route('users.update', $target), $data)->assertForbidden();
        $this->put(route('users.update-role', $target), ['role' => 'staff'])->assertForbidden();
        $this->patch(route('users.update-status', $target), ['is_active' => false])->assertForbidden();
        $this->delete(route('users.destroy', $target))->assertForbidden();
        $this->putJson('/api/v1/users/'.$target->id, $data)->assertForbidden();

        $this->assertSame('Protected administrator', $target->fresh()->name);
        $this->assertSame($targetRole, $target->fresh()->role);
        $this->assertTrue($target->fresh()->is_active);
        $this->assertDatabaseCount('activities', 0);
    }

    #[TestWith(['owner'])]
    #[TestWith(['manager'])]
    public function test_manager_cannot_create_privileged_accounts_or_promote_staff(string $role): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $staff = User::factory()->create(['role' => 'staff']);
        $data = ['name' => 'Escalation', 'username' => 'escalation', 'email' => 'escalation@example.test', 'role' => $role, 'is_active' => true, 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password'];

        $this->actingAs($manager)->post(route('users.store'), $data)->assertForbidden();
        $this->postJson('/api/v1/users', $data)->assertForbidden();
        $this->put(route('users.update', $staff), $data)->assertForbidden();
        $this->putJson('/api/v1/users/'.$staff->id, $data)->assertForbidden();
        $this->put(route('users.update-role', $staff), ['role' => $role])->assertForbidden();

        $this->assertSame('staff', $staff->fresh()->role);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_manager_api_can_administer_staff_without_disclosing_protected_accounts(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $owner = User::factory()->create(['role' => 'owner']);
        $data = ['name' => 'New team member', 'username' => 'teammember', 'email' => 'member@example.test', 'role' => 'staff', 'is_active' => true, 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password'];

        $id = $this->actingAs($manager)->postJson('/api/v1/users', $data)->assertOk()->assertJsonMissingPath('password')->json('id');
        $this->putJson('/api/v1/users/'.$id, array_replace($data, ['name' => 'Updated', 'is_active' => false, 'password' => null]))->assertOk();
        $this->getJson('/api/v1/users')->assertOk()->assertJsonCount(1, 'data')->assertJsonMissing(['email' => $owner->email]);
        $this->get(route('users.index'))->assertOk()->assertDontSee($owner->email);

        $this->assertDatabaseHas('users', ['id' => $id, 'name' => 'Updated', 'role' => 'staff', 'is_active' => false]);
    }

    #[TestWith(['Room'])]
    #[TestWith(['Cottage'])]
    #[TestWith(['Function Hall'])]
    #[TestWith(['Pool'])]
    public function test_staff_can_create_and_update_each_listing_category_through_api(string $type): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $data = ['name' => 'Document listing', 'type' => $type, 'description' => 'A bookable resort space', 'capacity' => 4, 'rate' => 1000, 'status' => 'available'];
        $id = $this->actingAs($staff)->postJson('/api/v1/resources', $data)->assertOk()->json('id');
        $this->postJson('/api/v1/resources/'.$id, array_replace($data, ['rate' => 1200]))->assertOk();

        $this->assertDatabaseHas('resources', ['id' => $id, 'type' => $type, 'rate' => 1200]);
    }

    public function test_configured_policies_and_privacy_are_shown_in_active_customer_and_booking_views(): void
    {
        ResortSetting::create(['key' => 'privacy_notice', 'value' => '<script>privateNotice()</script>']);
        ResortSetting::create(['key' => 'booking_terms', 'value' => 'Owner-reviewed booking terms']);
        ResortSetting::create(['key' => 'check_in_time', 'value' => '15:30']);
        $resource = Resource::factory()->create();

        $this->get(route('customer.resource', $resource))->assertOk()->assertDontSee('<script>privateNotice()</script>', false);
        $this->actingAs(User::factory()->create(['role' => 'staff']));
        $this->get(route('bookings.create'))->assertOk()->assertSee('Owner-reviewed booking terms')->assertSee('Privacy notice')->assertSee('15:30')
            ->assertSee('<script>privateNotice()</script>')->assertDontSee('<script>privateNotice()</script>', false);
    }
}
