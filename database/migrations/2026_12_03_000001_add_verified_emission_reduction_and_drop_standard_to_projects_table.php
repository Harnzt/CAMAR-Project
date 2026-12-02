<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Replaces the (unused) `standard` field with a single
     * `verified_emission_reduction` metric, and normalises the registry of
     * every currently-available (approved) project to "SRN PPI".
     */
    public function up(): void
    {
        if (! Schema::hasColumn('projects', 'verified_emission_reduction')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->unsignedBigInteger('verified_emission_reduction')
                    ->default(0)
                    ->after('credits_remaining');
            });
        }

        if (Schema::hasColumn('projects', 'standard')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->dropColumn('standard');
            });
        }

        // Every project currently available for purchase is registered in SRN PPI.
        DB::table('projects')
            ->where(function ($q) {
                $q->whereNull('registry')->orWhere('registry', '!=', 'SRN PPI');
            })
            ->update(['registry' => 'SRN PPI', 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('verified_emission_reduction');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->string('standard')->nullable()->after('location');
        });
    }
};
