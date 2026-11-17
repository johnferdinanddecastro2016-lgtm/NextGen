<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('resources', function (Blueprint $table) {
            $table->unsignedInteger('capacity')->nullable()->default(2)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('resources')->whereNull('capacity')->update(['capacity' => 2]);

        Schema::table('resources', function (Blueprint $table) {
            $table->unsignedInteger('capacity')->default(2)->change();
        });
    }
};
