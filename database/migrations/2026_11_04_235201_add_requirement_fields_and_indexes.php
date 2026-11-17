<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->text('address')->nullable();
        });
        Schema::table('bookings', function (Blueprint $table): void {
            $table->text('guest_address')->nullable();
            $table->index(['resource_id', 'status', 'check_in', 'check_out'], 'bookings_availability_index');
            $table->index(['created_by', 'created_at']);
        });
        Schema::table('payments', function (Blueprint $table): void {
            $table->index(['status', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex(['status', 'paid_at']);
        });
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex('bookings_availability_index');
            $table->dropIndex(['created_by', 'created_at']);
            $table->dropColumn('guest_address');
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropColumn(['is_active', 'address']);
        });
    }
};
