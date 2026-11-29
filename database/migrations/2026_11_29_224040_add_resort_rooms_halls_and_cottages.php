<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! DB::table('resources')->exists()) {
            return;
        }

        $resources = json_decode(file_get_contents(database_path('seeders/resort-collection.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach ($resources as $resource) {
            if (DB::table('resources')->where('name', $resource['name'])->where('type', $resource['type'])->exists()) {
                continue;
            }

            $resource['rate'] = DB::table('resources')->where('type', $resource['type'])->orderBy('id')->value('rate') ?? $resource['rate'];
            $resource['amenities'] = json_encode($resource['amenities'], JSON_THROW_ON_ERROR);
            DB::table('resources')->insert([...$resource, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /**
     * Preserve spaces and their booking history when rolling back.
     */
    public function down(): void {}
};
