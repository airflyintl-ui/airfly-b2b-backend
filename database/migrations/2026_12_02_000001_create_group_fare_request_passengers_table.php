<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_fare_request_passengers', function (Blueprint $table) {
            $table->id();

            $table->foreignId('group_fare_request_id')
                ->constrained('group_fare_requests')
                ->cascadeOnDelete();

            $table->string('passenger_name', 255);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_fare_request_passengers');
    }
};
