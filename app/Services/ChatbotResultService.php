<?php

namespace App\Services;

use App\Models\EmissionCalculation;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ChatbotResultService
{
    public function __construct(
        private readonly CarbonCalculationService $calculationService,
        private readonly ProjectRecommendationService $recommendationService,
        private readonly ProjectPurchaseDisclosureService $purchaseDisclosureService
    ) {}

    public function process(User $user, array $data): array
    {
        if (! $user->isBuyer()) {
            throw new InvalidArgumentException('Perhitungan chatbot hanya tersedia untuk akun buyer.');
        }

        $result = $this->calculationService->calculate($user, $data);
        if ($result['total_kg'] <= 0) {
            throw new InvalidArgumentException(
                'Total emisi masih nol. Masukkan setidaknya satu aktivitas.'
            );
        }

        $pricePerTon = 150000;
        $totalTon = $result['total_kg'] / 1000;

        return DB::transaction(function () use ($user, $result, $totalTon, $pricePerTon): array {
            $details = $result['details'];
            $personalFlightKg = $result['mode'] === 'personal'
                ? collect($result['scope_details']['scope3'] ?? [])
                    ->filter(fn (array $item) => ($item['transport_mode'] ?? null) === 'plane'
                        || str_starts_with((string) ($item['transport_mode'] ?? ''), 'flight_')
                        || str_contains(strtolower((string) ($item['activity'] ?? '')), 'pesawat')
                        || str_contains(strtolower((string) ($item['source'] ?? '')), 'penerbangan'))
                    ->sum('value_kg')
                : 0;
            $categoryValues = $result['mode'] === 'company'
                ? [
                    'household_energy_kg' => 0,
                    'private_vehicle_kg' => 0,
                    'electricity_kg' => $details['elec'] ?? 0,
                    'public_transport_kg' => 0,
                    'personal_flight_kg' => 0,
                    'food_kg' => 0,
                    'water_kg' => 0,
                    'waste_kg' => 0,
                    'stationary_combustion_kg' => $details['stat'] ?? 0,
                    'operational_vehicle_kg' => $details['mobile'] ?? 0,
                    'business_flight_kg' => $details['flight'] ?? 0,
                    'hotel_accommodation_kg' => $details['hotel'] ?? 0,
                    'business_train_kg' => $details['train'] ?? 0,
                ]
                : [
                    'household_energy_kg' => $details['energy_rt'] ?? 0,
                    'private_vehicle_kg' => $details['vehicle'] ?? 0,
                    'electricity_kg' => $details['electricity'] ?? 0,
                    'public_transport_kg' => max(0, ($details['transit'] ?? 0) - $personalFlightKg),
                    'personal_flight_kg' => ($details['flight'] ?? 0) + $personalFlightKg,
                    'food_kg' => $details['food'] ?? 0,
                    'water_kg' => $details['water'] ?? 0,
                    'waste_kg' => $details['waste'] ?? 0,
                    'stationary_combustion_kg' => 0,
                    'operational_vehicle_kg' => 0,
                    'business_flight_kg' => 0,
                    'hotel_accommodation_kg' => 0,
                    'business_train_kg' => 0,
                ];

            $calculation = EmissionCalculation::create([
                'user_id' => $user->id,
                'calculation_mode' => $result['mode'],
                'scope1_kg' => $result['scope1_kg'],
                'scope2_kg' => $result['scope2_kg'],
                'scope3_kg' => $result['scope3_kg'],
                'scope_details' => $result['scope_details'],
                ...$categoryValues,
                'total_kg' => $result['total_kg'],
                'total_ton' => $totalTon,
                'estimated_cost' => $totalTon * $pricePerTon,
                'price_per_ton' => $pricePerTon,
            ]);

            $recommendations = $this->formatRecommendations(
                $this->recommendationService->recommend($user, $calculation, 3),
                max(1, (int) ceil($totalTon))
            );

            return [
                'calculation_id' => $calculation->id,
                'mode' => $result['mode'],
                'scope1_kg' => round($result['scope1_kg'], 2),
                'scope2_kg' => round($result['scope2_kg'], 2),
                'scope3_kg' => round($result['scope3_kg'], 2),
                'total_kg' => round($result['total_kg'], 2),
                'total_ton' => round($totalTon, 6),
                'estimated_cost' => round($totalTon * $pricePerTon),
                'recommendations' => $recommendations,
            ];
        });
    }

    public function recommendExisting(User $user): array
    {
        if (! $user->isBuyer()) {
            throw new InvalidArgumentException('Rekomendasi proyek hanya tersedia untuk akun buyer.');
        }

        $calculation = EmissionCalculation::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        return [
            'source' => $calculation ? 'latest_emission' : 'profile',
            'calculation_id' => $calculation?->id,
            'total_kg' => $calculation ? round((float) $calculation->total_kg, 2) : null,
            'recommendations' => $this->formatRecommendations(
                $this->recommendationService->recommend($user, $calculation, 3),
                max(1, (int) ceil(((float) ($calculation?->total_kg ?? 0)) / 1000))
            ),
        ];
    }

    private function formatRecommendations(Collection $projects, int $requiredTon = 1): array
    {
        return $projects
            ->map(fn ($project) => [
                'id' => $project->id,
                'name' => $project->name,
                'company_name' => $project->company_name,
                'category' => $project->category,
                'location' => $project->location,
                'standard' => $project->standard,
                'verified_year' => $project->verified_year,
                'project_code' => $project->project_code,
                'vintage_year' => $project->vintage_year,
                'eligible_supply' => $project->eligible_supply !== null
                    ? (float) $project->eligible_supply
                    : null,
                'price_per_ton' => $project->price_per_ton !== null
                    ? (float) $project->price_per_ton
                    : null,
                'price_per_ton_usd' => $project->price_per_ton_usd !== null
                    ? (float) $project->price_per_ton_usd
                    : null,
                'stock_available' => (int) $project->stock_available,
                'score' => $project->getAttribute('saw_score') !== null
                    ? round((float) $project->saw_score, 4)
                    : null,
                'rank' => $project->getAttribute('saw_rank'),
                'reasons' => $project->saw_reasons ?? null,
                'saw_weights' => $project->getAttribute('saw_weights'),
                'required_ton' => $requiredTon,
                'total_offset_cost' => $project->price_per_ton !== null
                    ? $requiredTon * (float) $project->price_per_ton
                    : null,
                'purchase_disclosure' => $project->price_per_ton !== null
                    ? $this->purchaseDisclosureService->forProject($project, $requiredTon)
                    : null,
                'url' => route('projects.show', $project->id),
            ])
            ->values()
            ->all();
    }
}
