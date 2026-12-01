<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // Identitas & klasifikasi dataset (Voluntary Registry Offsets Database)
            $table->string('project_code', 32)->nullable()->after('id')->unique();
            $table->string('registry', 32)->nullable()->after('project_code');
            $table->string('registry_status', 100)->nullable()->after('registry');
            $table->string('project_type', 100)->nullable()->after('registry_status');
            $table->string('reduction_removal', 50)->nullable()->after('project_type');

            // Lokasi
            $table->string('region', 100)->nullable()->after('reduction_removal');
            $table->string('country', 100)->nullable()->after('region');

            // Kredit & vintage
            $table->unsignedBigInteger('credits_issued')->nullable()->after('country');
            $table->unsignedBigInteger('credits_retired')->nullable()->after('credits_issued');
            $table->unsignedBigInteger('credits_remaining')->nullable()->after('credits_retired');
            $table->unsignedSmallInteger('vintage_year')->nullable()->after('credits_remaining');
            $table->unsignedBigInteger('estimated_annual_reductions')->nullable()->after('vintage_year');

            // Kualitas & sertifikasi
            $table->text('certifications')->nullable()->after('estimated_annual_reductions');

            // Supply & harga dataset
            $table->decimal('eligible_supply', 16, 3)->nullable()->after('certifications');
            $table->decimal('price_per_ton_usd', 10, 2)->nullable()->after('eligible_supply');
            $table->text('price_source')->nullable()->after('price_per_ton_usd');
            $table->text('price_notes')->nullable()->after('price_source');

            // Harga legacy (IDR) boleh kosong untuk proyek dataset import
            // yang hanya memiliki harga USD.
            $table->decimal('price_per_ton', 15, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['project_code']);
            $table->dropColumn([
                'project_code',
                'registry',
                'registry_status',
                'project_type',
                'reduction_removal',
                'region',
                'country',
                'credits_issued',
                'credits_retired',
                'credits_remaining',
                'vintage_year',
                'estimated_annual_reductions',
                'certifications',
                'eligible_supply',
                'price_per_ton_usd',
                'price_source',
                'price_notes',
            ]);
        });
    }
};
