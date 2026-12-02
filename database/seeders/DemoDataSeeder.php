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

        // Demo orders reference the canonical IDTBS dataset (seeded by
        // ProjectSeeder before this seeder). Each lookup is guarded so the
        // seeder is safe to run standalone.
        $geothermal = $this->findDatasetProject('SPE-10-PR-VI-2023-14464');
        $microHydro = $this->findDatasetProject('SPE-10-PR-X-2023-16887');
        $biogas = $this->findDatasetProject('SPE-11-PR-VI-2024-18003');
        $gasPower = $this->findDatasetProject('SPE-11-PR-VI-2024-16141');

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

        if ($geothermal !== null) {
            $this->seedOrder($companyBuyer, $geothermal, $companyEmission, $auditor, [
                'order_number' => 'DEMO-ORD-2026-001',
                'quantity' => 2,
                'status' => 'completed',
                'certificate_number' => 'CAMAR-DEMO-2026-001',
                'days_ago' => 21,
            ]);
        }

        if ($microHydro !== null) {
            $this->seedOrder($companyBuyer, $microHydro, $companyEmission, $auditor, [
                'order_number' => 'DEMO-ORD-2026-002',
                'quantity' => 1,
                'status' => 'verified',
                'days_ago' => 12,
            ]);
        }

        if ($biogas !== null) {
            $this->seedOrder($companyBuyer, $biogas, $companyEmission, $auditor, [
                'order_number' => 'DEMO-ORD-2026-003',
                'quantity' => 1,
                'status' => 'pending',
                'days_ago' => 3,
            ]);
        }

        if ($gasPower !== null) {
            $this->seedOrder($personalBuyer, $gasPower, $personalEmission, $auditor, [
                'order_number' => 'DEMO-ORD-2026-004',
                'quantity' => 1,
                'status' => 'paid',
                'days_ago' => 5,
            ]);
        }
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

    private function findDatasetProject(string $projectCode): ?Project
    {
        return Project::query()->where('project_code', $projectCode)->first();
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
