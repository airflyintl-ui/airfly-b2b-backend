<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE bookings
            MODIFY pnr VARCHAR(255) NULL
        ");

        DB::statement("
            ALTER TABLE bookings
            MODIFY booking_status
            ENUM('Pending', 'Confirmed', 'Cancelled', 'Rejected')
            NOT NULL DEFAULT 'Pending'
        ");
    }

    public function down(): void
    {
        $pendingBookings = DB::table('bookings')
            ->whereNull('pnr')
            ->orderBy('id')
            ->get(['id']);

        foreach ($pendingBookings as $booking) {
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
