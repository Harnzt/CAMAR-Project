<?php

namespace App\Http\Controllers;

use App\Http\Requests\Calculator\StoreCalculationRequest;
use App\Models\EmissionCalculation;
use App\Services\AirportService;
use App\Services\ProjectRecommendationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CalculatorController extends Controller
{
    public function __construct(
        private readonly ProjectRecommendationService $recommendationService,
        private readonly AirportService $airports,
    ) {}

    public function show()
    {
        return view('main_page.calculator.calculator');
    }

    public function airports(Request $request)
    {
        if (! $this->airports->hasData()) {
            return response()->json([]);
        }

        $search = trim((string) $request->query('search', ''));
        $limit = min(max((int) $request->query('limit', 12), 1), 20);

        if (mb_strlen($search) < 2) {
            return response()->json([]);
        }

        return response()->json($this->airports->search($search, $limit));
    }

    public function store(StoreCalculationRequest $request)
    {
        try {
            $user = $request->user();
            $validated = $request->validated();

            $mode = $validated['mode'] ?? 'personal';
            $details = collect($validated['details'])
                ->map(fn ($value) => (float) ($value ?? 0));

            if ($mode === 'company') {
                $scope1Kg = $details->only(['stat', 'mobile'])->sum();
                $scope2Kg = $details->get('elec', 0);
                $scope3Kg = $details->only(['flight', 'hotel', 'train'])->sum();
                $scopeDetails = [
                    'scope1' => [
                        ['label' => 'Pembakaran stasioner', 'value_kg' => $details->get('stat', 0)],
                        ['label' => 'Kendaraan operasional', 'value_kg' => $details->get('mobile', 0)],
                    ],
                    'scope2' => [
                        ['label' => 'Konsumsi listrik', 'value_kg' => $details->get('elec', 0)],
                    ],
                    'scope3' => [
                        ['label' => 'Penerbangan Dinas Karyawan', 'value_kg' => $details->get('flight', 0)],
                        ['label' => 'Akomodasi hotel', 'value_kg' => $details->get('hotel', 0)],
                        ['label' => 'Perjalanan kereta', 'value_kg' => $details->get('train', 0)],
                    ],
                ];
            } else {
                $scope1Kg = $details->only(['energy_rt', 'vehicle'])->sum();
                $scope2Kg = $details->get('electricity', 0);
                $scope3Kg = $details->only(['flight', 'transit', 'food', 'water', 'waste'])->sum();
                $scopeDetails = [
                    'scope1' => [
                        ['label' => 'Energi rumah tangga', 'value_kg' => $details->get('energy_rt', 0)],
                        ['label' => 'Kendaraan pribadi', 'value_kg' => $details->get('vehicle', 0)],
                    ],
                    'scope2' => [
                        ['label' => 'Konsumsi listrik', 'value_kg' => $details->get('electricity', 0)],
                    ],
                    'scope3' => [
                        ['label' => 'Transportasi umum & pesawat', 'value_kg' => $details->get('transit', 0) + $details->get('flight', 0)],
                        ['label' => 'Konsumsi makanan', 'value_kg' => $details->get('food', 0)],
                        ['label' => 'Penggunaan air', 'value_kg' => $details->get('water', 0)],
                        ['label' => 'Pengelolaan limbah', 'value_kg' => $details->get('waste', 0)],
                    ],
                ];
            }

            $scopeDetails = $validated['scope_details'] ?? $scopeDetails;
            $personalFlightKg = $mode === 'personal'
                ? collect($scopeDetails['scope3'] ?? [])
                    ->filter(fn (array $item) => ($item['transport_mode'] ?? null) === 'plane'
                        || str_starts_with((string) ($item['transport_mode'] ?? ''), 'flight_')
                        || str_contains(strtolower((string) ($item['activity'] ?? '')), 'pesawat')
                        || str_contains(strtolower((string) ($item['source'] ?? '')), 'penerbangan'))
                    ->sum('value_kg')
                : 0;
            $categoryValues = $mode === 'company'
                ? [
                    'household_energy_kg' => 0,
                    'private_vehicle_kg' => 0,
                    'electricity_kg' => $details->get('elec', 0),
                    'public_transport_kg' => 0,
                    'personal_flight_kg' => 0,
                    'food_kg' => 0,
                    'water_kg' => 0,
                    'waste_kg' => 0,
                    'stationary_combustion_kg' => $details->get('stat', 0),
                    'operational_vehicle_kg' => $details->get('mobile', 0),
                    'business_flight_kg' => $details->get('flight', 0),
                    'hotel_accommodation_kg' => $details->get('hotel', 0),
                    'business_train_kg' => $details->get('train', 0),
                ]
                : [
                    'household_energy_kg' => $details->get('energy_rt', 0),
                    'private_vehicle_kg' => $details->get('vehicle', 0),
                    'electricity_kg' => $details->get('electricity', 0),
                    'public_transport_kg' => max(0, $details->get('transit', 0) - $personalFlightKg),
                    'personal_flight_kg' => $details->get('flight', 0) + $personalFlightKg,
                    'food_kg' => $details->get('food', 0),
                    'water_kg' => $details->get('water', 0),
                    'waste_kg' => $details->get('waste', 0),
                    'stationary_combustion_kg' => 0,
                    'operational_vehicle_kg' => 0,
                    'business_flight_kg' => 0,
                    'hotel_accommodation_kg' => 0,
                    'business_train_kg' => 0,
                ];
            $totalKg = $scope1Kg + $scope2Kg + $scope3Kg;
            $hargaPerTon = 150000;
            $totalTon = $totalKg / 1000;
            $estimasiBiaya = $totalTon * $hargaPerTon;

            $calculation = DB::transaction(function () use (
                $user,
                $mode,
                $scope1Kg,
                $scope2Kg,
                $scope3Kg,
                $totalKg,
                $totalTon,
                $estimasiBiaya,
                $hargaPerTon,
                $scopeDetails,
                $categoryValues
            ) {
                $calculation = EmissionCalculation::create([
                    'user_id' => $user->id,
                    'calculation_mode' => $mode,
                    'scope1_kg' => $scope1Kg,
                    'scope2_kg' => $scope2Kg,
                    'scope3_kg' => $scope3Kg,
                    'scope_details' => $scopeDetails,
                    ...$categoryValues,
                    'total_kg' => $totalKg,
                    'total_ton' => $totalTon,
                    'estimated_cost' => $estimasiBiaya,
                    'price_per_ton' => $hargaPerTon,
                ]);

                return $calculation;
            });

            $recommendedProject = $this->recommendationService
                ->recommend($user, $calculation, 1)
                ->first();
            $namaProyek = $recommendedProject ? $recommendedProject->name : 'Reforestasi Mangrove Pesisir';
            $skorSaw = $recommendedProject && $recommendedProject->getAttribute('saw_score') !== null
                ? round((float) $recommendedProject->saw_score, 4)
                : null;

            // 3. Kirim balik data untuk ditampilkan di halaman
            return response()->json([
                'success' => true,
                'data' => [
                    'total_kg' => number_format($totalKg, 2),
                    'biaya' => 'Rp '.number_format($estimasiBiaya, 0, ',', '.'),
                    'proyek' => $namaProyek,
                    'skor_rekomendasi' => $skorSaw,
                    'alasan_rekomendasi' => $recommendedProject?->saw_reasons ?? [],
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function clear(Request $request)
    {
        try {
            $user = $request->user();

            // Hapus semua data kalkulasi emisi milik user yang sedang login dari database
            EmissionCalculation::where('user_id', $user->id)->delete();

            return response()->json([
                'success' => true,
                'message' => 'Semua riwayat kalkulasi di database berhasil dibersihkan.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus data di server: '.$e->getMessage(),
            ], 500);
        }
    }
}
