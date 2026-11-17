<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StaffDashboardTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_staff_login_ignores_an_intended_admin_dashboard(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'is_active' => true,
            'password' => 'password123',
        ]);
        $this->get(route('owner.dashboard'));

        $this->post(route('login.submit'), [
            'login' => $staff->email,
            'password' => 'password123',
        ])->assertRedirectToRoute('staff.dashboard');

        $this->get(route('staff.dashboard'))->assertOk()
            ->assertSee('Staff Dashboard');
    }

    public function test_active_staff_can_open_the_staff_dashboard(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'is_active' => true]);

        $this->actingAs($staff)->get(route('staff.dashboard'))->assertOk()
            ->assertSee('Staff Dashboard')
            ->assertSee('Browse rooms')->assertSee(route('resources.index'), false)
            ->assertDontSee('New booking')
            ->assertSee('Add rooms')->assertSee(route('resources.create'), false);
    }
}
