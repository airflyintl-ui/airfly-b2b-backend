<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Check existing duplicate ticket numbers first.
        $duplicateTicket = DB::table('bookings')
            ->select('ticket_number')
            ->whereNotNull('ticket_number')
            ->groupBy('ticket_number')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateTicket) {
            throw new RuntimeException(
                'Duplicate ticket number found: '
                . $duplicateTicket->ticket_number
                . '. Please resolve duplicates before running this migration.'
            );
        }

        // Allow Pending bookings without PNR.
        DB::statement("
            ALTER TABLE bookings
            MODIFY pnr VARCHAR(255) NULL
        ");

        // Add Rejected booking status.
        DB::statement("
            ALTER TABLE bookings
            MODIFY booking_status
            ENUM('Pending', 'Confirmed', 'Cancelled', 'Rejected')
            NOT NULL DEFAULT 'Pending'
        ");

        // Ensure ticket numbers are unique.
        DB::statement("
            ALTER TABLE bookings
            ADD UNIQUE INDEX bookings_ticket_number_unique (ticket_number)
        ");
    }

    public function down(): void
    {
        // Remove ticket number unique index.
        DB::statement("
            ALTER TABLE bookings
            DROP INDEX bookings_ticket_number_unique
        ");

        // Generate PNR for records that have NULL PNR.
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
            ->update([
                'booking_status' => 'Cancelled',
            ]);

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
