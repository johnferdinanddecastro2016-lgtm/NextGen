<?php

namespace Tests\Feature;

use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DocumentRequirementsTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['owner'])]
    #[TestWith(['manager'])]
    #[TestWith(['staff'])]
    public function test_fr01_document_roles_can_add_update_and_remove_listing_information(string $role): void
    {
        $actor = User::factory()->create(['role' => $role]);
        $data = ['name' => 'Document acceptance room', 'type' => 'Room', 'rate' => 1800, 'capacity' => 4, 'description' => 'Acceptance room information', 'status' => 'available'];

        $this->actingAs($actor)->post(route('resources.store'), $data)->assertRedirectToRoute('resources.index');
        $resource = Resource::where('name', $data['name'])->sole();
        $this->put(route('resources.update', $resource), array_replace($data, ['name' => 'Updated acceptance room']))->assertRedirectToRoute('resources.index');
        $this->assertSame('Updated acceptance room', $resource->fresh()->name);
        $this->delete(route('resources.destroy', $resource))->assertRedirectToRoute('resources.index');
        $this->assertDatabaseMissing('resources', ['id' => $resource->id]);
    }

    #[TestWith(['owner'])]
    #[TestWith(['manager'])]
    public function test_fr12_document_admin_roles_can_create_update_deactivate_and_assign_staff_accounts(string $role): void
    {
        $actor = User::factory()->create(['role' => $role]);
        $data = ['name' => 'Document staff', 'username' => 'documentstaff', 'email' => 'documentstaff@example.test', 'password' => 'acceptance-password', 'password_confirmation' => 'acceptance-password', 'role' => 'staff'];

        $this->actingAs($actor)->from(route('users.index'))->post(route('users.store'), $data)
            ->assertRedirectToRoute('users.index')->assertSessionHasNoErrors();
        $staff = User::where('email', $data['email'])->sole();
        $this->put(route('users.update', $staff), array_replace($data, ['name' => 'Updated document staff', 'password' => null]))
            ->assertRedirectToRoute('users.index')->assertSessionHasNoErrors();
        $this->put(route('users.update-role', $staff), ['role' => 'staff'])->assertRedirectToRoute('users.index')->assertSessionHasNoErrors();
        $this->patch(route('users.update-status', $staff), ['is_active' => false])->assertRedirectToRoute('users.index')->assertSessionHasNoErrors();

        $this->assertSame('Updated document staff', $staff->fresh()->name);
        $this->assertSame('staff', $staff->fresh()->role);
        $this->assertFalse($staff->fresh()->is_active);
    }

    public function test_fr02_customer_search_exposes_date_range_controls(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']))->get(route('resources.index'))->assertOk()
            ->assertSee('name="check_in"', false)->assertSee('name="check_out"', false);
    }

    public function test_fr02_staff_search_exposes_date_range_controls(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'staff']))->get(route('resources.index'))->assertOk()
            ->assertSee('name="check_in"', false)->assertSee('name="check_out"', false);
    }
}
