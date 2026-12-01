<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_fare_offers', function (Blueprint $table) {
            $table->string('airline_name')->nullable()->change();
            $table->date('departure_date')->nullable()->change();
            $table->decimal('fare', 12, 2)->nullable()->change();
        });

        Schema::table('group_fare_offer_dates', function (Blueprint $table) {
            $table->string('airline_name', 255)->nullable()->change();
            $table->string('flight_number', 50)->nullable()->change();
            $table->decimal('fare', 12, 2)->nullable()->change();
            $table->string('flight_type', 20)->nullable()->change();
            $table->string('connection_type', 20)->nullable()->change();
            $table->unsignedInteger('total_seats')->nullable()->change();
            $table->unsignedInteger('available_seats')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Keep existing data safe.
        // Do not force nullable fields back to NOT NULL.
    }
};
