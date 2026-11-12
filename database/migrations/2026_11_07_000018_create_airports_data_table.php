<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('airports_data', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->string('name');
            $table->decimal('latitude_deg', 8, 6);
            $table->decimal('longitude_deg', 9, 6);
            $table->string('iata_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('airports_data');
    }
};
