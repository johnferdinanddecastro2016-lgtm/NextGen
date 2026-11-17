<?php

namespace Tests\Feature;

use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ResourceManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['owner'])]
    #[TestWith(['manager'])]
    #[TestWith(['staff'])]
    public function test_authorized_roles_can_open_the_room_form_and_save_a_room(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        Storage::fake('public');
        $payload = $this->roomData();
        $payload['image'] = UploadedFile::fake()->image('room.jpg');

        $this->actingAs($user)->get(route('resources.create'))->assertOk()
            ->assertSee('Room information')->assertSee('data-photo-preview', false)
            ->assertDontSee('name="amenities"', false);
        $this->post(route('resources.store'), $payload)->assertRedirectToRoute('resources.index');

        $room = Resource::where('name', $payload['name'])->sole();
        $this->assertSame($payload['description'], $room->description);
        $this->assertSame('2500.00', $room->rate);
        $this->assertTrue($room->is_active);
        Storage::disk('public')->assertExists($room->image);
        $this->assertDatabaseHas('activities', ['user_id' => $user->id, 'type' => 'resource_created', 'subject_id' => $room->id]);
    }

    public function test_staff_can_browse_create_and_edit_rooms_as_authorized_by_the_document(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $room = Resource::factory()->create(['name' => '<script>alert(1)</script>']);

        $this->actingAs($staff)->get(route('resources.index'))->assertOk()
            ->assertSee($room->name)->assertDontSee($room->name, false)
            ->assertSee('2,500.00')->assertSee('Up to 4 guests')
            ->assertSee(route('resources.create'), false)
            ->assertSee('aria-label="Delete '.e($room->name).'"', false)
            ->assertSee(route('resources.edit', $room), false);
        $this->get(route('resources.show', $room))->assertOk()
            ->assertSee($room->description)->assertDontSee('Included amenities')
            ->assertSee(route('resources.edit', $room), false);
        $this->get(route('resources.create'))->assertOk();
        $this->get(route('resources.edit', $room))->assertOk();
        $this->put(route('resources.update', $room), $this->roomData())->assertRedirectToRoute('resources.index');

        $this->assertDatabaseCount('resources', 1);
        $this->assertSame('Deluxe Room 101', $room->fresh()->name);
        $this->assertDatabaseHas('activities', ['user_id' => $staff->id, 'type' => 'resource_updated', 'subject_id' => $room->id]);
    }

    public function test_room_filters_and_pagination_preserve_the_search(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        Resource::factory()->count(11)->create();
        Resource::factory()->create(['type' => 'Cottage', 'name' => 'Garden Cottage']);
        Resource::factory()->create(['name' => 'Hidden room', 'status' => 'archived', 'is_active' => false]);

        $response = $this->actingAs($staff)->get(route('resources.index', ['q' => 'Room', 'type' => 'Room', 'status' => 'available']));

        $response->assertOk()->assertSee('11 spaces found')->assertSee('page=2', false)
            ->assertSee('q=Room', false)->assertDontSee('Hidden room')->assertDontSee('Garden Cottage');
        $this->get(route('resources.index', ['q' => 'Room', 'type' => 'Room', 'status' => 'available', 'page' => 2]))
            ->assertOk()->assertViewHas('resources', fn ($resources): bool => $resources->count() === 1);
    }

    public function test_invalid_room_data_is_rejected_and_keeps_input(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $payload = array_replace($this->roomData(), ['rate' => -1, 'capacity' => 0]);

        $response = $this->actingAs($owner)->from(route('resources.create'))->post(route('resources.store'), $payload);

        $response->assertRedirectToRoute('resources.create')->assertSessionHasErrors(['rate', 'capacity']);
        $response->assertSessionHasInput('name', 'Deluxe Room 101');
        $this->assertDatabaseCount('resources', 0);
    }

    public function test_room_form_displays_validation_feedback_and_previous_input(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $errors = ['default' => [
            'format' => ':message',
            'messages' => [
                'rate' => ['The rate field must be at least 0.'],
                'capacity' => ['The capacity field must be at least 1.'],
            ],
        ]];

        $this->actingAs($owner)->withSession(['errors' => $errors, '_old_input' => $this->roomData()])
            ->get(route('resources.create'))->assertOk()->assertSee('Deluxe Room 101')
            ->assertSee('rate-error', false)->assertSee('capacity-error', false)
            ->assertSee('The rate field must be at least 0.');
    }

    public function test_owner_can_edit_rooms_without_replacing_the_photo(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $room = Resource::factory()->create(['image' => 'uploads/resources/existing.jpg']);
        $payload = array_replace($this->roomData(), ['name' => 'Updated room', 'status' => 'maintenance']);

        $this->actingAs($owner)->get(route('resources.edit', $room))->assertOk()->assertSee($room->name)->assertDontSee('name="amenities"', false);
        $this->put(route('resources.update', $room), $payload)->assertRedirectToRoute('resources.index');

        $room->refresh();
        $this->assertSame('Updated room', $room->name);
        $this->assertSame('maintenance', $room->status);
        $this->assertSame($payload['description'], $room->description);
        $this->assertSame('uploads/resources/existing.jpg', $room->image);
        $this->assertDatabaseHas('activities', ['type' => 'resource_updated', 'subject_id' => $room->id]);
    }

    public function test_empty_room_list_gives_staff_a_useful_empty_state(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->get(route('resources.index'))->assertOk()
            ->assertSee('No rooms or facilities found')->assertSee('Clear filters')
            ->assertSee(route('resources.create'), false);
    }

    #[TestWith(['Room'])]
    #[TestWith(['Cottage'])]
    #[TestWith(['Function Hall'])]
    public function test_owner_can_save_the_supported_facility_types(string $type): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $payload = array_replace($this->roomData(), ['type' => $type]);

        $this->actingAs($owner)->post(route('resources.store'), $payload)->assertRedirectToRoute('resources.index');

        $this->assertDatabaseHas('resources', ['name' => $payload['name'], 'type' => $type]);
    }

    public function test_unsupported_facility_types_are_rejected_on_create_and_update(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $room = Resource::factory()->create();
        $payload = array_replace($this->roomData(), ['type' => 'Swimming Pool']);

        $this->actingAs($owner)->post(route('resources.store'), $payload)->assertSessionHasErrors('type');
        $this->put(route('resources.update', $room), $payload)->assertSessionHasErrors('type');

        $this->assertDatabaseCount('resources', 1);
        $this->assertSame('Room', $room->fresh()->type);
    }

    /** @return array{name: string, type: string, rate: int, capacity: int, description: string, status: string} */
    private function roomData(): array
    {
        return [
            'name' => 'Deluxe Room 101',
            'type' => 'Room',
            'rate' => 2500,
            'capacity' => 4,
            'description' => 'Deluxe room with Wi-Fi, air conditioning, and a private bathroom.',
            'status' => 'available',
        ];
    }
}
