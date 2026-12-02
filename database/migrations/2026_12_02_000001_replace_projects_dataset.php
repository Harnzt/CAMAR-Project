<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dataset baru (IDTBS) tidak memakai stok: semua proyek bisa dibeli
     * dalam jumlah sebarang. Kolom `stock_available` dihapus, dan
     * `duration_months` dibuat nullable karena dataset baru tidak
     * menyediakan durasi (kolom legacy yang tidak lagi dipakai).
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->integer('duration_months')->nullable()->change();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('stock_available');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->integer('stock_available')->nullable()->default(0)->after('price_per_ton');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->integer('duration_months')->nullable(false)->default(12)->change();
        });
    }
};
