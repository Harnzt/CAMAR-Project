<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('emission_calculation_id')
                ->nullable()
                ->after('user_id')
                ->constrained('emission_calculations')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['emission_calculation_id']);
            $table->dropColumn('emission_calculation_id');
        });
    }
};