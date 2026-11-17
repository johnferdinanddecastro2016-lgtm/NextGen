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
        DB::table('bookings')->orderBy('id')->chunkById(200, function ($bookings): void {
            foreach ($bookings as $booking) {
                $changes = [];
                if (! $booking->reference) {
                    $changes['reference'] = 'NPR-'.strtoupper(bin2hex(random_bytes(8)));
                }
                if (! $booking->customer_id) {
                    $changes['customer_id'] = DB::table('customers')->insertGetId([
                        'name' => $booking->guest_name, 'email' => $booking->guest_email, 'phone' => $booking->guest_phone,
                        'address' => $booking->guest_address, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                if ($changes !== []) {
                    DB::table('bookings')->where('id', $booking->id)->update($changes);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Backfilled customer records and references are intentionally retained.
    }
};
