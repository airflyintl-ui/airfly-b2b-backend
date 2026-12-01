<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_fare_request_documents', function (Blueprint $table) {
            $table->id();

            $table->foreignId('group_fare_request_id')
                ->constrained('group_fare_requests')
                ->cascadeOnDelete();

            $table->string('document_path');
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');

            $table->timestamps();

            $table->index('group_fare_request_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_fare_request_documents');
    }
};
