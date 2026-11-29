<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ResourceDeletionTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return iterable<string, array{string, string, bool}> */
    public static function deletionCases(): iterable
    {
        foreach (['owner', 'manager', 'staff'] as $role) {
            foreach (['Room', 'Cottage', 'Function Hall', 'Pool'] as $type) {
                foreach ([false, true] as $api) {
                    yield $role.' '.$type.' '.($api ? 'API' : 'web') => [$role, $type, $api];
                }
            }
        }
    }

    #[DataProvider('deletionCases')]
    public function test_authorized_users_permanently_delete_unbooked_listings(string $role, string $type, bool $api): void
    {
        $actor = User::factory()->create(['role' => $role]);
        $resource = Resource::factory()->create(['type' => $type]);
        $otherResource = Resource::factory()->create();

        $this->actingAs($actor);
        if ($api) {
            $this->deleteJson('/api/v1/resources/'.$resource->id)->assertOk();
        } else {
            $this->delete(route('resources.destroy', $resource))->assertRedirectToRoute('resources.index');
        }

        $this->assertDatabaseMissing('resources', ['id' => $resource->id]);
        $this->assertModelExists($otherResource);
        $this->assertDatabaseHas('activities', [
            'user_id' => $actor->id,
            'type' => $api ? 'resource_removed' : 'resource_deleted',
            'subject_id' => $resource->id,
        ]);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_staff_deletion_preserves_completed_booking_history(bool $api): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $booking = Booking::factory()->create(['status' => 'completed', 'check_in' => today()->subDays(3), 'check_out' => today()->subDay()]);
        $resource = $booking->resource;

        $this->actingAs($staff);
        if ($api) {
            $this->deleteJson('/api/v1/resources/'.$resource->id)->assertUnprocessable()->assertJsonValidationErrors('resource');
        } else {
            $this->from(route('resources.index'))->delete(route('resources.destroy', $resource))
                ->assertRedirectToRoute('resources.index')->assertSessionHasErrors('resource');
        }

        $this->assertDatabaseHas('resources', ['id' => $resource->id, 'is_active' => true, 'status' => $resource->status]);
        $this->assertModelExists($booking);
    }

    public function test_customer_and_guest_cannot_delete_a_listing(): void
    {
        $resource = Resource::factory()->create();

        $this->deleteJson('/api/v1/resources/'.$resource->id)->assertUnauthorized();
        $this->delete(route('resources.destroy', $resource))->assertRedirectToRoute('login');
        $this->actingAs(User::factory()->create(['role' => 'user']));
        $this->deleteJson('/api/v1/resources/'.$resource->id)->assertForbidden();
        $this->delete(route('resources.destroy', $resource))->assertForbidden();

        $this->assertModelExists($resource);
    }

    #[TestWith(['owner', true])]
    #[TestWith(['manager', true])]
    #[TestWith(['staff', true])]
    #[TestWith(['user', false])]
    public function test_delete_controls_follow_permissions(string $role, bool $allowed): void
    {
        $resource = Resource::factory()->create();
        $this->actingAs(User::factory()->create(['role' => $role]));

        foreach ([route('resources.index'), route('resources.show', $resource)] as $url) {
            $response = $this->get($url)->assertOk();
            $label = 'aria-label="Delete '.$resource->name.'"';
            if ($allowed) {
                $response->assertSee($label, false);
            } else {
                $response->assertDontSee($label, false);
            }
        }
    }
}
