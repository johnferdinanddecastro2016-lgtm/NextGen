Email sign-in is unavailable. The resort owner must complete the sender email configuration.<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            UPDATE resources
            SET status = CASE
                WHEN COALESCE((
                    SELECT SUM(bookings.units)
                    FROM bookings
                    WHERE bookings.resource_id = resources.id
                      AND bookings.status IN ('confirmed', 'checked-in')
                ), 0) >= resources.quantity THEN 'booked'
                ELSE 'available'
            END
            WHERE is_active = TRUE AND status NOT IN ('maintenance', 'archived')
        SQL);
    }

    public function down(): void
    {
        // Resource status is derived from bookings and is recalculated by BookingWorkflow.
    }
};
