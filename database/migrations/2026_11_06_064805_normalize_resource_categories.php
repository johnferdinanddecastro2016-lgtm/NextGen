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
        DB::table('resources')->whereIn('type', ['Deluxe Room', 'Family Room', 'Suite Room'])->update(['type' => 'Room']);
        DB::table('resources')->where('type', 'Swimming Pool')->update(['type' => 'Pool']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Original room subcategories cannot be reconstructed from the normalized category.
    }
};
