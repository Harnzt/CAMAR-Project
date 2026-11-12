<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emission_calculations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('calculation_mode', 20)->nullable();

            $table->decimal('scope1_kg', 15, 4)->default(0);
            $table->decimal('scope2_kg', 15, 4)->default(0);
            $table->decimal('scope3_kg', 15, 4)->default(0);
            $table->json('scope_details')->nullable();
            $table->decimal('total_kg', 15, 4)->default(0);
            $table->decimal('total_ton', 15, 6)->default(0);

            $table->decimal('fuel_consumption', 15, 4)->nullable();
            $table->decimal('fuel_factor', 10, 4)->nullable();
            $table->decimal('electricity_consumption', 15, 4)->nullable();
            $table->decimal('electricity_factor', 10, 4)->nullable();
            $table->decimal('transport_distance', 15, 4)->nullable();
            $table->decimal('transport_factor', 10, 4)->nullable();
            $table->decimal('waste_amount', 15, 4)->nullable();
            $table->decimal('waste_factor', 10, 4)->nullable();

            $table->decimal('estimated_cost', 15, 2)->default(0);
            $table->decimal('price_per_ton', 10, 2)->default(50000);
            $table->boolean('is_offset')->default(false);
            $table->timestamps();

            $table->decimal('household_energy_kg', 15, 4)->default(0);
            $table->decimal('private_vehicle_kg', 15, 4)->default(0);
            $table->decimal('electricity_kg', 15, 4)->default(0);
            $table->decimal('public_transport_kg', 15, 4)->default(0);
            $table->decimal('personal_flight_kg', 15, 4)->default(0);
            $table->decimal('food_kg', 15, 4)->default(0);
            $table->decimal('water_kg', 15, 4)->default(0);
            $table->decimal('waste_kg', 15, 4)->default(0);
            $table->decimal('stationary_combustion_kg', 15, 4)->default(0);
            $table->decimal('operational_vehicle_kg', 15, 4)->default(0);
            $table->decimal('business_flight_kg', 15, 4)->default(0);
            $table->decimal('hotel_accommodation_kg', 15, 4)->default(0);
            $table->decimal('business_train_kg', 15, 4)->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emission_calculations');
    }
};
