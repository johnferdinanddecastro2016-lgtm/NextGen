<?php

namespace Database\Seeders;

use App\Models\Resource;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class ResourceSeeder extends Seeder
{
    public function run(): void
    {
        $resources = [
            [
                'name' => 'Ocean View Deluxe',
                'type' => 'Room',
                'description' => 'A spacious room with a private balcony and panoramic sea view.',
                'rate' => 4200,
                'capacity' => 2,
                'amenities' => ['Air Conditioning', 'Breakfast', 'Wi-Fi', 'Ocean View'],
                'status' => 'available',
                'image' => 'rooms/ocean-view-deluxe.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Garden Family Suite',
                'type' => 'Room',
                'description' => 'Comfortable family accommodation with a garden-facing terrace.',
                'rate' => 5600,
                'capacity' => 4,
                'amenities' => ['2 Queen Beds', 'Garden View', 'Mini Bar', 'Wi-Fi'],
                'status' => 'available',
                'image' => 'rooms/garden-family-suite.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Laguna Suite',
                'type' => 'Room',
                'description' => 'Premium suite for couples seeking privacy and luxury.',
                'rate' => 6800,
                'capacity' => 3,
                'amenities' => ['Bathtub', 'King Bed', 'Private Lounge', 'Breakfast'],
                'status' => 'available',
                'image' => 'rooms/laguna-suite.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Pascual Pool Deck',
                'type' => 'Pool',
                'description' => 'Resort pool with lounge chairs and poolside service.',
                'rate' => 2500,
                'capacity' => 15,
                'amenities' => ['Pool Bar', 'Lounge Chairs', 'Shower', 'Sun Deck'],
                'status' => 'available',
                'image' => 'facilities/pool-deck.jpg',
                'is_active' => true,
            ],
            [
                'name' => 'Grand Function Hall',
                'type' => 'Function Hall',
                'description' => 'Multi-purpose hall for events, parties, and meetings.',
                'rate' => 9000,
                'capacity' => 80,
                'amenities' => ['Stage', 'Sound System', 'Lighting', 'Catering Setup'],
                'status' => 'available',
                'image' => 'facilities/grand-function-hall.jpg',
                'is_active' => true,
            ],
        ];

        foreach ($resources as $resource) {
            if (! Storage::disk('public')->exists($resource['image'])) {
                $resource['image'] = null;
            }
            Resource::firstOrCreate(
                ['name' => $resource['name']],
                $resource
            );
        }
    }
}
