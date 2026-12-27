<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'civil_aviation_license_no' => function (Blueprint $table) {
                $table->string('civil_aviation_license_no', 100)->nullable();
            },
            'civil_aviation_agency_name' => function (Blueprint $table) {
                $table->string('civil_aviation_agency_name')->nullable();
            },
            'civil_aviation_email' => function (Blueprint $table) {
                $table->string('civil_aviation_email')->nullable();
            },
            'civil_aviation_phone' => function (Blueprint $table) {
                $table->string('civil_aviation_phone', 50)->nullable();
            },
            'civil_aviation_expiry_date' => function (Blueprint $table) {
                $table->date('civil_aviation_expiry_date')->nullable();
            },
            'civil_aviation_registry_status' => function (Blueprint $table) {
                $table->string('civil_aviation_registry_status')->nullable();
            },
            'civil_aviation_verified' => function (Blueprint $table) {
                $table->boolean('civil_aviation_verified')->default(false);
            },
            'civil_aviation_verified_at' => function (Blueprint $table) {
                $table->timestamp('civil_aviation_verified_at')->nullable();
            },
            'civil_aviation_required' => function (Blueprint $table) {
                $table->boolean('civil_aviation_required')->default(true);
            },
        ];

        foreach ($columns as $column => $definition) {
            if (!Schema::hasColumn('agents', $column)) {
                Schema::table('agents', function (Blueprint $table) use ($definition) {
                    $definition($table);
                });
            }
        }
    }

    public function down(): void
    {
        // Intentionally preserve Civil Aviation data.
        // Do not drop these columns during rollback.
    }
};
