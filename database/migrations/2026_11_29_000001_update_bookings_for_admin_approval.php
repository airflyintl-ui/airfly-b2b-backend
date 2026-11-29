<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // PNR will be generated only after Admin approval.
        DB::statement("
            ALTER TABLE bookings
            MODIFY pnr VARCHAR(255) NULL
        ");

        // Add Rejected status for Admin decisions.
        DB::statement("
            ALTER TABLE bookings
            MODIFY booking_status
            ENUM('Pending', 'Confirmed', 'Cancelled', 'Rejected')
            NOT NULL DEFAULT 'Pending'
        ");
    }

    public function down(): void
    {
        // Give any pending request a unique reference before
        // restoring the original NOT NULL constraint.
        $pending = DB::table('bookings')
            ->whereNull('pnr')
            ->orderBy('id')
            ->get(['id']);

        foreach ($pending as $booking) {
            DB::table('bookings')
                ->where('id', $booking->id)
                ->update([
                    'pnr' => 'AFR' . str_pad(
                        (string) $booking->id,
                        10,
                        '0',
                        STR_PAD_LEFT
                    ),
                ]);
        }

        DB::table('bookings')
            ->where('booking_status', 'Rejected')
            ->update(['booking_status' => 'Cancelled']);

        DB::statement("
            ALTER TABLE bookings
            MODIFY pnr VARCHAR(255) NOT NULL
        ");

        DB::statement("
            ALTER TABLE bookings
            MODIFY booking_status
            ENUM('Pending', 'Confirmed', 'Cancelled')
            NOT NULL DEFAULT 'Pending'
        ");
    }
};
