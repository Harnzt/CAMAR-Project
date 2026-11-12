<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->enum('verification_status', ['pending', 'approved', 'rejected', 'revision_required'])
                ->default('approved');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('admin_notes')->nullable();
            $table->timestamp('submitted_at')->nullable();

            $table->string('name');
            $table->string('company_name');
            $table->string('category');
            $table->string('location')->nullable();
            $table->string('standard')->nullable();
            $table->integer('duration_months')->default(12);
            $table->decimal('price_per_ton', 15, 2);
            $table->integer('stock_available')->default(0);
            $table->bigInteger('area_ha')->nullable();
            $table->bigInteger('co2_per_year')->nullable();
            $table->integer('families_impacted')->nullable();
            $table->integer('verified_year')->nullable();
            $table->text('description')->nullable();
            $table->text('methodology')->nullable();
            $table->string('image')->nullable();
            $table->timestamps();

            $table->index('verification_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
