<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resources', function (Blueprint $table): void {
            $table->unsignedInteger('quantity')->default(1)->after('capacity');
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->unsignedInteger('units')->default(1)->after('guests');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn('units');
        });

        Schema::table('resources', function (Blueprint $table): void {
            $table->dropColumn('quantity');
        });
    }
};
