<?php

namespace Database\Seeders;

use App\Models\EmissionCalculation;
use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoDataSeeder extends Seeder
{
    private const PASSWORD = 'Demo123!';

    public function run(): void
    {
        $auditor = $this->seedUser([
            'name' => 'Auditor CAMAR',
            'email' => 'demo.auditor@camar.id',
            'role' => 'auditor',
            'account_category' => 'personal',
            'phone' => '081200000001',
        ]);

        $this->seedUser([
            'name' => 'Admin CAMAR',
            'email' => 'demo.admin@camar.id',
            'role' => 'admin',
            'account_category' => 'personal',
            'phone' => '081200000002',
        ]);

        $companyBuyer = $this->seedUser([
            'name' => 'Budi Santoso',
            'email' => 'demo.company@camar.id',
            'role' => 'buyer',
            'account_category' => 'company',
            'company_name' => 'PT Nusantara Hijau',
            'industry' => 'Energi Terbarukan',
            'position' => 'Sustainability Manager',
            'phone' => '081200000003',
            'verified_by' => $auditor->id,
        ]);

        $personalBuyer = $this->seedUser([
            'name' => 'Siti Rahma',
            'email' => 'demo.personal@camar.id',
            'role' => 'buyer',
            'account_category' => 'personal',
            'job_title' => 'Konsultan Lingkungan',
            'phone' => '081200000004',
            'verified_by' => $auditor->id,
        ]);

        $reviewedAt = now()->subDays(30);

        $mangrove = $this->seedProject([
            'owner_id' => $companyBuyer->id,
            'company_name' => 'PT Nusantara Hijau',
            'name' => 'Restorasi Mangrove Delta Mahakam',
            'category' => 'Blue Carbon',
            'location' => 'Kutai Kartanegara, Kalimantan Timur',
            'standard' => 'VCS + CCB Gold',
            'duration_months' => 36,
            'price_per_ton' => 165000,
            'stock_available' => 1200,
            'area_ha' => 8500,
            'co2_per_year' => 18500,
            'families_impacted' => 420,
            'verified_year' => 2024,
            'description' => 'Restorasi mangrove untuk melindungi pesisir dan menyerap karbon biru.',
            'methodology' => 'VM0033',
            'verification_status' => 'approved',
            'reviewed_by' => $auditor->id,
            'reviewed_at' => $reviewedAt,
            'submitted_at' => $reviewedAt->copy()->subDays(7),
        ]);

        $communityForest = $this->seedProject([
            'owner_id' => $companyBuyer->id,
            'company_name' => 'PT Nusantara Hijau',
            'name' => 'Hutan Rakyat Gunung Kidul',
            'category' => 'Forestry & Nature-Based',
            'location' => 'Gunung Kidul, DI Yogyakarta',
            'standard' => 'Plan Vivo',
            'duration_months' => 24,
            'price_per_ton' => 140000,
            'stock_available' => 850,
            'area_ha' => 3200,
            'co2_per_year' => 12000,
            'families_impacted' => 260,
            'verified_year' => 2024,
            'description' => 'Pengelolaan hutan rakyat bersama petani lokal untuk penyerapan karbon.',
            'methodology' => 'Plan Vivo Standard',
            'verification_status' => 'approved',
            'reviewed_by' => $auditor->id,
            'reviewed_at' => $reviewedAt,
            'submitted_at' => $reviewedAt->copy()->subDays(7),
        ]);

        $solarRoof = $this->seedProject([
            'owner_id' => $companyBuyer->id,
            'company_name' => 'PT Nusantara Hijau',
            'name' => 'PLTS Atap Komunitas Surabaya',
            'category' => 'Renewable Energy',
            'location' => 'Surabaya, Jawa Timur',
            'standard' => 'Gold Standard',
            'duration_months' => 24,
            'price_per_ton' => 180000,
            'stock_available' => 600,
            'area_ha' => 120,
            'co2_per_year' => 9800,
            'families_impacted' => 180,
            'verified_year' => 2025,
            'description' => 'Pembangunan PLTS atap untuk fasilitas komunitas dan sekolah.',
            'methodology' => 'Gold Standard Renewable Energy',
            'verification_status' => 'approved',
            'reviewed_by' => $auditor->id,
            'reviewed_at' => $reviewedAt,
            'submitted_at' => $reviewedAt->copy()->subDays(7),
        ]);

        $biogas = $this->seedProject([
            'owner_id' => $companyBuyer->id,
            'company_name' => 'PT Nusantara Hijau',
            'name' => 'Biogas Desa Sukamaju',
            'category' => 'Waste Management',
            'location' => 'Sukamaju, Sulawesi Selatan',
            'standard' => 'Verra VCS',
            'duration_months' => 18,
            'price_per_ton' => 125000,
            'stock_available' => 300,
            'area_ha' => 80,
            'co2_per_year' => 6400,
            'families_impacted' => 150,
            'verified_year' => 2025,
            'description' => 'Pengolahan limbah ternak menjadi biogas untuk rumah tangga desa.',
            'methodology' => 'AMS-I.C',
            'verification_status' => 'approved',
            'reviewed_by' => $auditor->id,
            'reviewed_at' => $reviewedAt,
            'submitted_at' => $reviewedAt->copy()->subDays(7),
        ]);

        $companyEmission = $this->seedEmission($companyBuyer, [
            'calculation_mode' => 'company',
            'scope1_kg' => 4700,
            'scope2_kg' => 800,
            'scope3_kg' => 500,
            'stationary_combustion_kg' => 2800,
            'operational_vehicle_kg' => 1900,
            'business_flight_kg' => 800,
            'hotel_accommodation_kg' => 300,
            'business_train_kg' => 200,
            'total_kg' => 6000,
            'total_ton' => 6,
        ]);

        $personalEmission = $this->seedEmission($personalBuyer, [
            'calculation_mode' => 'personal',
            'scope1_kg' => 1600,
            'scope2_kg' => 500,
            'scope3_kg' => 400,
            'household_energy_kg' => 900,
            'private_vehicle_kg' => 700,
            'electricity_kg' => 500,
            'public_transport_kg' => 250,
            'personal_flight_kg' => 100,
            'food_kg' => 40,
            'water_kg' => 10,
            'total_kg' => 2500,
            'total_ton' => 2.5,
        ]);

        $this->seedOrder($companyBuyer, $mangrove, $companyEmission, $auditor, [
            'order_number' => 'DEMO-ORD-2026-001',
            'quantity' => 2,
            'status' => 'completed',
            'certificate_number' => 'CAMAR-DEMO-2026-001',
            'days_ago' => 21,
        ]);

        $this->seedOrder($companyBuyer, $communityForest, $companyEmission, $auditor, [
            'order_number' => 'DEMO-ORD-2026-002',
            'quantity' => 1,
            'status' => 'verified',
            'days_ago' => 12,
        ]);

        $this->seedOrder($companyBuyer, $biogas, $companyEmission, $auditor, [
            'order_number' => 'DEMO-ORD-2026-003',
            'quantity' => 1,
            'status' => 'pending',
            'days_ago' => 3,
        ]);

        $this->seedOrder($personalBuyer, $solarRoof, $personalEmission, $auditor, [
            'order_number' => 'DEMO-ORD-2026-004',
            'quantity' => 1,
            'status' => 'paid',
            'days_ago' => 5,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seedUser(array $attributes): User
    {
        return User::updateOrCreate(
            ['email' => $attributes['email']],
            array_merge($attributes, [
                'password' => Hash::make(self::PASSWORD),
                'status' => 'verified',
                'verified_at' => now(),
            ])
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seedProject(array $attributes): Project
    {
        return Project::updateOrCreate(
            ['name' => $attributes['name']],
            $attributes
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seedEmission(User $buyer, array $attributes): EmissionCalculation
    {
        return EmissionCalculation::updateOrCreate(
            ['user_id' => $buyer->id],
            array_merge($attributes, [
                'estimated_cost' => $attributes['total_ton'] * 150000,
                'price_per_ton' => 150000,
                'is_offset' => false,
            ])
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seedOrder(
        User $buyer,
        Project $project,
        EmissionCalculation $emission,
        User $auditor,
        array $attributes
    ): Order {
        $quantity = (int) $attributes['quantity'];
        $subtotal = $quantity * (float) $project->price_per_ton;
        $tax = round($subtotal * 0.11);
        $status = (string) $attributes['status'];
        $reviewed = in_array($status, ['verified', 'completed'], true);
        $successful = in_array($status, ['paid', 'verified', 'completed'], true);
        $daysAgo = (int) ($attributes['days_ago'] ?? 0);

        return Order::updateOrCreate(
            ['order_number' => $attributes['order_number']],
            [
                'user_id' => $buyer->id,
                'emission_calculation_id' => $emission->id,
                'project_id' => $project->id,
                'quantity' => $quantity,
                'subtotal' => $subtotal,
                'tax' => $tax,
                'total_price' => $subtotal + $tax,
                'payment_method' => $status === 'pending' ? 'qris' : 'simulasi',
                'buyer_name' => $buyer->name,
                'buyer_email' => $buyer->email,
                'buyer_phone' => $buyer->phone ?? '081200000000',
                'status' => $status,
                'status_updated_by' => $reviewed ? $auditor->id : null,
                'status_updated_at' => $successful ? now()->subDays($daysAgo) : null,
                'admin_notes' => null,
                'certificate_number' => $status === 'completed'
                    ? $attributes['certificate_number']
                    : null,
                'certificate_issued_at' => $status === 'completed'
                    ? now()->subDays($daysAgo)
                    : null,
                'certificate_issued_by' => $status === 'completed' ? $auditor->id : null,
            ]
        );
    }
}
