<?php

namespace Tests\Feature;

use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResourceGalleryTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_gallery_upload_browse_and_authorized_removal(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create(['role' => 'owner']);
        $data = ['name' => 'Gallery suite', 'type' => 'Room', 'description' => 'Suite', 'capacity' => 4, 'rate' => 1500, 'status' => 'available', 'gallery' => [UploadedFile::fake()->image('bedroom.jpg'), UploadedFile::fake()->image('balcony.jpg')]];

        $response = $this->actingAs($owner)->post('/api/v1/resources', $data, ['Accept' => 'application/json'])->assertOk()->assertJsonCount(2, 'images');
        $resource = Resource::findOrFail($response->json('id'));
        $image = $resource->images()->firstOrFail();
        Storage::disk('public')->assertExists($image->path);
        $this->getJson('/api/v1/resources')->assertOk()->assertJsonCount(2, 'data.0.images');
        $this->deleteJson('/api/v1/resources/'.$resource->id.'/images/'.$image->id)->assertOk();

        Storage::disk('public')->assertMissing($image->path);
        $this->assertDatabaseCount('resource_images', 1);
    }

    public function test_gallery_image_cannot_be_removed_through_another_listing(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $room = Resource::factory()->create();
        $other = Resource::factory()->create();
        $image = $other->images()->create(['path' => 'other.jpg']);

        $this->actingAs($owner)->deleteJson('/api/v1/resources/'.$room->id.'/images/'.$image->id)->assertNotFound();

        $this->assertModelExists($image);
    }
}
