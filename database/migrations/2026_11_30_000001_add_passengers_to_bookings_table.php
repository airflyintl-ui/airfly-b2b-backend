<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PNR is generated later when Admin approves the booking.
        DB::statement(
            'ALTER TABLE bookings MODIFY pnr VARCHAR(255) NULL'
        );

        Schema::create('booking_passengers', function (Blueprint $table) {
            $table->id();

            $table->foreignId('booking_id')
                ->constrained('bookings')
                ->cascadeOnDelete();

            $table->unsignedTinyInteger('position')->default(1);

            $table->enum('passenger_type', [
                'Adult',
                'Child',
                'Infant',
            ]);

            $table->string('first_name');
            $table->string('last_name');
            $table->date('date_of_birth');

            $table->enum('gender', [
                'Male',
                'Female',
                'Other',
            ]);

            $table->string('nationality', 100);
            $table->string('passport_number', 100);
            $table->date('passport_expiry')->nullable();

            $table->timestamps();

            $table->index(['booking_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_passengers');

        // Restore a non-null PNR safely if this migration is rolled back.
        DB::statement(
            "UPDATE bookings
             SET pnr = CONCAT('PENDING-', id)
             WHERE pnr IS NULL"
        );

        DB::statement(
            'ALTER TABLE bookings MODIFY pnr VARCHAR(255) NOT NULL'
        );
    }
};
