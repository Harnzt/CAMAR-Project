<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_project_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            // Preferensi biner (0/1) untuk 2 kriteria SAW:
            // {"price":0|1,"vintage":0|1}. Lihat SawRecommendationService.
            $table->json('importance');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_project_preferences');
    }
};
