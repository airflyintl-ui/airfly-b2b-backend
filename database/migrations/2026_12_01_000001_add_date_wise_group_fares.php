<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Add notice text to existing offers.
         * Existing offer data will remain unchanged.
         */
        Schema::table('group_fare_offers', function (Blueprint $table) {
            $table->text('notice_text')->nullable();
        });

        /*
         * Date-wise flight and fare information.
         * One offer can have multiple flight entries,
         * including multiple flights on the same date.
         */
        Schema::create('group_fare_offer_dates', function (Blueprint $table) {
            $table->id();

            $table->foreignId('group_fare_offer_id')
                ->constrained('group_fare_offers')
                ->cascadeOnDelete();

            $table->date('departure_date');

            $table->string('airline_name', 255);
            $table->string('flight_number', 50);

            $table->decimal('fare', 12, 2);
            $table->string('currency', 10)->default('BDT');

            $table->string('flight_type', 20);
            $table->unsignedSmallInteger('transit_hours')->default(0);
            $table->unsignedSmallInteger('transit_minutes')->default(0);

            $table->string('connection_type', 20);
            $table->unsignedTinyInteger('stops')->default(0);

            $table->unsignedInteger('total_seats');
            $table->unsignedInteger('available_seats');

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(
                ['group_fare_offer_id', 'departure_date'],
                'group_fare_offer_dates_offer_date_idx'
            );

            $table->index(
                ['departure_date', 'is_active'],
                'group_fare_offer_dates_date_active_idx'
            );
        });

        /*
         * Add selected date and immutable request snapshots.
         * Nullable fields preserve compatibility with old requests.
         */
        Schema::table('group_fare_requests', function (Blueprint $table) {
            $table->foreignId('group_fare_offer_date_id')
                ->nullable()
                ->constrained('group_fare_offer_dates')
                ->nullOnDelete();

            $table->date('departure_date_snapshot')->nullable();

            $table->string('airline_name_snapshot', 255)->nullable();
            $table->string('flight_number_snapshot', 50)->nullable();

            $table->decimal('fare_snapshot', 12, 2)->nullable();
            $table->string('currency_snapshot', 10)->nullable();

            $table->string('flight_type_snapshot', 20)->nullable();

            $table->unsignedSmallInteger('transit_hours_snapshot')
                ->nullable();

            $table->unsignedSmallInteger('transit_minutes_snapshot')
                ->nullable();

            $table->string('connection_type_snapshot', 20)->nullable();
            $table->unsignedTinyInteger('stops_snapshot')->nullable();

            $table->unsignedInteger('total_seats_snapshot')->nullable();
            $table->unsignedInteger('available_seats_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('group_fare_requests', function (Blueprint $table) {
            $table->dropForeign(['group_fare_offer_date_id']);

            $table->dropColumn([
                'group_fare_offer_date_id',
                'departure_date_snapshot',
                'airline_name_snapshot',
                'flight_number_snapshot',
                'fare_snapshot',
                'currency_snapshot',
                'flight_type_snapshot',
                'transit_hours_snapshot',
                'transit_minutes_snapshot',
                'connection_type_snapshot',
                'stops_snapshot',
                'total_seats_snapshot',
                'available_seats_snapshot',
            ]);
        });

        Schema::dropIfExists('group_fare_offer_dates');

        Schema::table('group_fare_offers', function (Blueprint $table) {
            $table->dropColumn('notice_text');
        });
    }
};
