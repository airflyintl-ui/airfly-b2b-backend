<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('homepage_posters', function (Blueprint $table) {
            $table->string('poster_type', 30)
                ->default('homepage')
                ->after('description');

            $table->index(
                ['poster_type', 'is_active', 'sort_order'],
                'homepage_posters_type_active_order_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('homepage_posters', function (Blueprint $table) {
            $table->dropIndex('homepage_posters_type_active_order_index');
            $table->dropColumn('poster_type');
        });
    }
};
