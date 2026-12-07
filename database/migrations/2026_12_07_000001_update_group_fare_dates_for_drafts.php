<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Add per-flight meal information.
         * Example: FOOD
         */
        if (!Schema::hasColumn('group_fare_offer_dates', 'meal_info')) {
            Schema::table('group_fare_offer_dates', function (Blueprint $table) {
                $table->string('meal_info', 50)->nullable()->after('flight_type');
            });
        }

        /*
         * Draft offers may not have airline, flight number,
         * fare or seat inventory yet.
         *
         * These fields must therefore accept NULL.
         */
        DB::statement("
            ALTER TABLE group_fare_offer_dates
                MODIFY airline_name VARCHAR(255) NULL,
                MODIFY flight_number VARCHAR(50) NULL,
                MODIFY fare DECIMAL(12,2) NULL,
                MODIFY flight_type VARCHAR(20) NULL,
                MODIFY transit_hours SMALLINT UNSIGNED NULL DEFAULT 0,
                MODIFY transit_minutes SMALLINT UNSIGNED NULL DEFAULT 0,
                MODIFY connection_type VARCHAR(20) NULL,
                MODIFY stops TINYINT UNSIGNED NULL DEFAULT 0,
                MODIFY total_seats INT UNSIGNED NULL,
                MODIFY available_seats INT UNSIGNED NULL
        ");
    }

    public function down(): void
    {
        /*
         * Restore safe defaults before making columns NOT NULL.
         * This section is only for migration rollback.
         */
        DB::statement("
            UPDATE group_fare_offer_dates
            SET
                airline_name = COALESCE(airline_name, ''),
                flight_number = COALESCE(flight_number, ''),
                fare = COALESCE(fare, 0),
                flight_type = COALESCE(flight_type, 'Day'),
                transit_hours = COALESCE(transit_hours, 0),
                transit_minutes = COALESCE(transit_minutes, 0),
                connection_type = COALESCE(connection_type, 'Direct'),
                stops = COALESCE(stops, 0),
                total_seats = COALESCE(total_seats, 0),
                available_seats = COALESCE(available_seats, 0)
        ");

        DB::statement("
            ALTER TABLE group_fare_offer_dates
                MODIFY airline_name VARCHAR(255) NOT NULL,
                MODIFY flight_number VARCHAR(50) NOT NULL,
                MODIFY fare DECIMAL(12,2) NOT NULL,
                MODIFY flight_type VARCHAR(20) NOT NULL,
                MODIFY transit_hours SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                MODIFY transit_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                MODIFY connection_type VARCHAR(20) NOT NULL,
                MODIFY stops TINYINT UNSIGNED NOT NULL DEFAULT 0,
                MODIFY total_seats INT UNSIGNED NOT NULL,
                MODIFY available_seats INT UNSIGNED NOT NULL
        ");

        if (Schema::hasColumn('group_fare_offer_dates', 'meal_info')) {
            Schema::table('group_fare_offer_dates', function (Blueprint $table) {
                $table->dropColumn('meal_info');
            });
        }
    }
};
