<?php

namespace App\Http\Controllers;

use App\Http\Requests\Chatbot\SendMessageRequest;
use App\Models\Project;
use App\Models\User;
use App\Services\CarbonCalculationService;
use App\Services\ChatbotInformationService;
use App\Services\ChatbotProjectQueryService;
use App\Services\ChatbotResultService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class ChatbotController extends Controller
{
    public function __construct(
        private readonly ChatbotResultService $resultService,
        private readonly ChatbotProjectQueryService $projectQueryService,
        private readonly ChatbotInformationService $informationService,
        private readonly CarbonCalculationService $calculationService
    ) {}

    public function send(SendMessageRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $userMessage = trim($validated['message']);

        // Mendukung Auth standar Laravel session maupun Sanctum dengan aman
        $user = auth()->user() ?? auth('sanctum')->user() ?? $request->user();

        try {
            // Query terkait proyek dapat diakses oleh guest maupun user login[cite: 26]
            $projectAnswer = $this->projectQueryService->answer($userMessage, $user);
            if ($projectAnswer !== null) {
                return response()->json([
                    'status' => 'success',
                    'reply' => $projectAnswer['text'] ?? '',
                    'data' => [$projectAnswer],
                ]);
            }
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'status' => 'success',
                'reply' => 'Informasi proyek belum dapat ditampilkan. Silakan coba kembali.',
                'data' => [[
                    'text' => 'Informasi proyek belum dapat ditampilkan. Silakan coba kembali.',
                    'custom' => ['type' => 'project_catalog_error'],
                ]],
            ]);
        }

        if ($this->isOffsetSimulationRequest($userMessage)) {
            $answer = $this->completeInformationRequest(
                [],
                ['type' => 'offset_simulation_request', 'query' => $userMessage],
                $user,
                $userMessage
            );

            return response()->json([
                'status' => 'success',
                'reply' => $answer['text'] ?? '',
                'data' => [$answer],
            ]);
        }

        if ($this->isRecommendationRequest($userMessage)) {
            $rec = $this->completeRecommendation(
                ['custom' => ['type' => 'project_recommendation_request']],
                $user
            );

            return response()->json([
                'status' => 'success',
                'reply' => $rec['text'] ?? '',
                'data' => [$rec],
            ]);
            Log::info('Data Rekomendasi Guest:', ['count' => $projects->count(), 'data' => $recommendations]);
        }

        $conversationId = $validated['conversation_id'] ?? $validated['session_id'] ?? null;
        $senderId = $user ? 'user_'.$user->id : 'guest_'.session()->getId();
        if (! empty($conversationId)) {
            $senderId .= '_'.$conversationId;
        }

        $webhookUrl = config('services.rasa.webhook_url');
        if (! is_string($webhookUrl) || trim($webhookUrl) === '') {
            return response()->json([
                'status' => 'error',
                'message' => 'Chatbot belum dapat dihubungi. Silakan coba lagi sebentar.',
            ], 503);
        }

        $rasaMessage = $this->normalizeUserCalculationInput($userMessage);

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->connectTimeout(3)
                ->timeout(20)
                ->post($webhookUrl, [
                    'sender' => $senderId,
                    'message' => $rasaMessage,
                    'metadata' => [
                        'authenticated' => (bool) $user,
                        'role' => $user?->role,
                        'account_type' => $user?->account_category ?? 'guest',
                    ],
                ]);

            if ($response->successful()) {
                $messages = $response->json();
                if (! is_array($messages)) {
                    throw new \UnexpectedValueException('Format respons Rasa tidak valid.');
                }

                $responseData = $this->completeResponses($messages, $user, $userMessage);

                return response()->json([
                    'status' => 'success',
                    'data' => $responseData,
                ]);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal terhubung ke Rasa server.',
            ], 500);

        } catch (ConnectionException $exception) {
            Log::warning('Permintaan ke Rasa gagal.', [
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Chatbot belum dapat dihubungi. Silakan coba lagi sebentar.',
            ], 503);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'status' => 'error',
                'message' => 'Chatbot sedang mengalami kendala. Silakan coba lagi sebentar.',
            ], 500);
        }
    }

    private function completeResponses(array $messages, ?User $user, string $userMessage): array
    {
        $hasCalculation = collect($messages)->contains(
            fn ($message) => is_array($message)
                && ($message['custom']['type'] ?? null) === 'calculation_request'
        );

        return collect($messages)
            ->reject(fn ($message) => $hasCalculation
                && is_array($message)
                && ($message['text'] ?? null) === 'Data aktivitas sudah lengkap dan siap dihitung oleh CAMAR.')
            ->map(function ($message) use ($user, $userMessage) {
                if (is_array($message)) {
                    $message = $this->normalizePromptButtons($message);
                }

                $custom = is_array($message) ? ($message['custom'] ?? null) : null;
                if (is_array($custom) && ($custom['type'] ?? null) === 'project_recommendation_request') {
                    return $this->completeRecommendation($message, $user);
                }

                $informationTypes = [
                    'emission_explanation_request',
                    'carbon_balance_request',
                    'offset_simulation_request',
                    'project_information_request',
                    'project_verification_request',
                    'recommendation_explanation_request',
                    'project_comparison_request',
                    'purchase_disclosure_request',
                    'personal_action_plan_request',
                ];
                if (is_array($custom) && in_array($custom['type'] ?? null, $informationTypes, true)) {
                    return $this->completeInformationRequest(
                        $message,
                        $custom,
                        $user,
                        $userMessage
                    );
                }

                if (! is_array($custom) || ($custom['type'] ?? null) !== 'calculation_request') {
                    return $message;
                }

                if (! is_array($custom['data'] ?? null)) {
                    $message['text'] = 'Data perhitungan tidak valid.';
                    $message['custom'] = ['type' => 'calculation_error'];

                    return $message;
                }

                try {
                    if ($user) {
                        $this->assertCalculationPayloadMatchesAccount($custom['data'], $custom, $user);
                    }

                    if (! $user) {
                        $tempResult = $this->calculateTemporaryEmission($custom['data']);
                        session(['guest_emission_result' => $tempResult]);

                        $message['text'] = "Hasil estimasi emisi sementara (Sesi Tamu):\n"
                            .'Total: '.$this->formatNumber($tempResult['total_kg']).' kg CO2e '
                            .'('.$this->formatNumber($tempResult['total_ton'], 6)." ton).\n"
                            .'Masuk (login) ke akun CAMAR untuk menyimpan hasil ini secara permanen ke database.';
                        $message['custom'] = array_merge(
                            ['type' => 'calculation_result'],
                            $tempResult
                        );

                        return $message;
                    }

                    // Jika sudah login, simpan ke database seperti biasa
                    $result = $this->resultService->process($user, $custom['data']);
                    $message['text'] = $this->resultText($result);
                    $message['custom'] = array_merge(
                        ['type' => 'calculation_result'],
                        $result
                    );
                } catch (InvalidArgumentException $exception) {
                    $message['text'] = $exception->getMessage();
                    $message['custom'] = ['type' => 'calculation_error'];
                } catch (Throwable $exception) {
                    report($exception);
                    $message['text'] = 'Hasil belum dapat disimpan. Silakan coba kembali.';
                    $message['custom'] = ['type' => 'calculation_error'];
                }

                return $message;
            })->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $custom
     */
    private function assertCalculationPayloadMatchesAccount(array $data, array $custom, User $user): void
    {
        $declaredAccountType = $custom['account_type'] ?? null;
        if (is_string($declaredAccountType)
            && in_array($declaredAccountType, ['personal', 'company'], true)
            && $declaredAccountType !== $user->account_category) {
            throw new InvalidArgumentException('Jenis formulir aktivitas tidak sesuai dengan tipe akun.');
        }

        $companyKeys = [
            'stationary_fuel', 'stationary_qty', 'mobile_fuel', 'mobile_fuel_qty',
            'mobile_distance_fuel', 'mobile_km', 'flight_class', 'flight_origin',
            'flight_destination', 'flight_km', 'flight_pax', 'hotel_nights',
            'hotel_rooms', 'train_class', 'train_km',
        ];
        $personalKeys = [
            'energy_fuel', 'energy_qty', 'vehicle_type', 'vehicle_fuel', 'vehicle_km',
            'transit_mode', 'transit_class', 'transit_km', 'transit_pax',
            'food_type', 'food_kg', 'water_m3', 'waste_kg',
        ];

        $hasCompanyData = array_intersect_key($data, array_flip($companyKeys)) !== [];
        $hasPersonalData = array_intersect_key($data, array_flip($personalKeys)) !== [];

        if ($user->isCompany() && $hasPersonalData) {
            throw new InvalidArgumentException('Data aktivitas tidak sesuai dengan tipe akun perusahaan.');
        }

        if (! $user->isCompany() && $hasCompanyData) {
            throw new InvalidArgumentException('Data aktivitas tidak sesuai dengan tipe akun individu.');
        }
    }

    private function calculateTemporaryEmission(array $data): array
    {
        $mode = $data['mode'] ?? 'personal';

        if (isset($data['total_kg']) && is_numeric($data['total_kg'])) {
            $totalKg = (float) $data['total_kg'];

            return [
                'calculation_id' => 'guest_session',
                'mode' => $mode,
                'scope1_kg' => (float) ($data['scope1_kg'] ?? 0),
                'scope2_kg' => (float) ($data['scope2_kg'] ?? 0),
                'scope3_kg' => (float) ($data['scope3_kg'] ?? 0),
                'total_kg' => $totalKg,
                'total_ton' => round($totalKg / 1000, 3),
                'estimated_cost' => round(($totalKg / 1000) * 150000),
                'recommendations' => [],
            ];
        }

        $guestUser = new User(['role' => 'buyer', 'account_category' => $mode]);
        $result = $this->calculationService->calculate($guestUser, $data);
        $totalKg = $result['total_kg'];

        return [
            'calculation_id' => 'guest_session',
            'mode' => $result['mode'],
            'scope1_kg' => $result['scope1_kg'],
            'scope2_kg' => $result['scope2_kg'],
            'scope3_kg' => $result['scope3_kg'],
            'total_kg' => $totalKg,
            'total_ton' => round($totalKg / 1000, 3),
            'estimated_cost' => round(($totalKg / 1000) * 150000),
            'recommendations' => [],
        ];
    }

    private function completeRecommendation(array $message, ?User $user): array
    {
        if ($user && $user->isBuyer()) {
            try {
                $result = $this->resultService->recommendExisting($user);
                $text = ($result['source'] ?? '') === 'latest_emission'
                    ? 'Berdasarkan hasil emisi terakhirmu sebesar '
                        .$this->formatNumber($result['total_kg'] ?? 0).' kg CO2e/tahun, berikut proyek yang sesuai:'
                    : 'Kamu belum memiliki hasil emisi tersimpan. Berikut pilihan proyek awal yang tersedia.';

                $message['text'] = $text;
                $message['custom'] = array_merge(['type' => 'project_recommendation_result'], $result);

                return $message;
            } catch (Throwable $exception) {
                report($exception);

                $message['text'] = 'Rekomendasi proyek belum dapat dimuat. Silakan coba kembali.';
                $message['custom'] = ['type' => 'project_recommendation_error'];

                return $message;
            }
        }

        $guestEmission = session('guest_emission_result');
        if ($guestEmission && isset($guestEmission['total_kg'])) {
            $totalKg = (float) $guestEmission['total_kg'];
            $requiredTon = (int) ceil($totalKg / 1000);

            $projects = Project::query()
                ->approved()
                ->where('stock_available', '>', 0)
                ->limit(3)
                ->get();

            $recommendations = $projects->map(function (Project $project) use ($requiredTon): array {
                $pricePerTon = (float) $project->price_per_ton;

                return [
                    'id' => $project->id,
                    'name' => $project->name,
                    'company_name' => $project->company_name,
                    'category' => $project->category,
                    'location' => $project->location,
                    'price_per_ton' => $pricePerTon,
                    'stock_available' => (int) $project->stock_available,
                    'required_ton' => $requiredTon,
                    'total_offset_cost' => $requiredTon * $pricePerTon,
                    'url' => route('projects.show', $project->id),
                ];
            })->all();

            $message['text'] = 'Berdasarkan hasil estimasi emisi sementara ('.$this->formatNumber($totalKg).' kg CO2e) pada sesi ini, berikut proyek yang tersedia untuk dieksplorasi:';
            $message['custom'] = [
                'type' => 'project_recommendation_result',
                'source' => 'guest_calculation',
                'total_kg' => $totalKg,
                'recommendations' => $recommendations,
            ];

            return $message;
        }

        // Jika guest dan BELUM PERNAH menghitung emisi sama sekali, tampilkan katalog umum
        $projects = Project::query()
            ->approved()
            ->where('stock_available', '>', 0)
            ->limit(3)
            ->get();

        $recommendations = $projects->map(fn (Project $project): array => [
            'id' => $project->id,
            'name' => $project->name,
            'company_name' => $project->company_name,
            'category' => $project->category,
            'location' => $project->location,
            'price_per_ton' => (float) $project->price_per_ton,
            'stock_available' => (int) $project->stock_available,
            'url' => route('projects.show', $project->id),
        ])->all();

        $message['text'] = 'Berikut adalah beberapa pilihan proyek awal CAMAR yang tersedia untuk dieksplorasi. Silakan hitung emisi terlebih dahulu atau masuk sebagai buyer untuk rekomendasi personal.';

        $message['custom'] = [
            'type' => 'project_recommendation_result',
            'source' => 'guest_catalog',
            'recommendations' => $recommendations,
        ];

        return $message;
    }

    private function normalizePromptButtons(array $message): array
    {
        $text = trim((string) ($message['text'] ?? ''));
        if ($text === '') {
            return $message;
        }

        if (str_contains($text, 'pilih bahan bakar untuk pembakaran stasioner perusahaan')) {
            $message['buttons'] = [
                ['title' => 'Minyak Solar CN53', 'payload' => 'Minyak Solar CN53'],
                ['title' => 'Minyak Solar CN51', 'payload' => 'Minyak Solar CN51'],
                ['title' => 'Minyak Solar CN48', 'payload' => 'Minyak Solar CN48'],
                ['title' => 'Minyak Diesel', 'payload' => 'Minyak Diesel'],
                ['title' => 'Minyak Bakar (MFO/HFO)', 'payload' => 'Minyak Bakar (MFO/HFO)'],
                ['title' => 'Bensin RON98', 'payload' => 'Bensin RON98'],
                ['title' => 'Bensin RON92', 'payload' => 'Bensin RON92'],
                ['title' => 'Bensin RON90', 'payload' => 'Bensin RON90'],
                ['title' => 'Bensin RON88', 'payload' => 'Bensin RON88'],
                ['title' => 'Minyak Tanah', 'payload' => 'Minyak Tanah'],
                ['title' => 'LPG (Liquid Petroleum Gas)', 'payload' => 'LPG (Liquid Petroleum Gas)'],
                ['title' => 'Gas Alam', 'payload' => 'Gas Alam'],
                ['title' => 'CNG (Compressed Natural Gas)', 'payload' => 'CNG (Compressed Natural Gas)'],
                ['title' => 'Batubara (Coal)', 'payload' => 'Batubara (Coal)'],
                ['title' => 'Tidak ada', 'payload' => 'Tidak ada'],
            ];
        } elseif (str_contains($text, 'bagaimana kendaraan operasional akan dihitung')) {
            $message['buttons'] = [
                ['title' => 'Berdasarkan BBM', 'payload' => 'Berdasarkan BBM'],
                ['title' => 'Berdasarkan jarak', 'payload' => 'Berdasarkan jarak'],
                ['title' => 'Tidak ada', 'payload' => 'Tidak ada'],
            ];
        } elseif (str_contains($text, 'Pilih bahan bakar kendaraan operasional')) {
            $message['buttons'] = [
                ['title' => 'Minyak Solar CN53', 'payload' => 'Minyak Solar CN53'],
                ['title' => 'Minyak Solar CN51', 'payload' => 'Minyak Solar CN51'],
                ['title' => 'Minyak Solar CN48', 'payload' => 'Minyak Solar CN48'],
                ['title' => 'Minyak Diesel', 'payload' => 'Minyak Diesel'],
                ['title' => 'Bensin RON98', 'payload' => 'Bensin RON98'],
                ['title' => 'Bensin RON92', 'payload' => 'Bensin RON92'],
                ['title' => 'Bensin RON90', 'payload' => 'Bensin RON90'],
                ['title' => 'Bensin RON88', 'payload' => 'Bensin RON88'],
                ['title' => 'Avtur (Jet Kerosene)', 'payload' => 'Avtur (Jet Kerosene)'],
            ];
        } elseif (str_contains($text, 'Untuk perhitungan berdasarkan jarak, pilih jenis bahan bakar kendaraan')) {
            $message['buttons'] = [
                ['title' => 'Minyak Solar CN53', 'payload' => 'Minyak Solar CN53'],
                ['title' => 'Minyak Solar CN51', 'payload' => 'Minyak Solar CN51'],
                ['title' => 'Minyak Solar CN48', 'payload' => 'Minyak Solar CN48'],
                ['title' => 'Minyak Diesel', 'payload' => 'Minyak Diesel'],
                ['title' => 'Bensin RON98', 'payload' => 'Bensin RON98'],
                ['title' => 'Bensin RON92', 'payload' => 'Bensin RON92'],
                ['title' => 'Bensin RON90', 'payload' => 'Bensin RON90'],
                ['title' => 'Bensin RON88', 'payload' => 'Bensin RON88'],
            ];
        } elseif (str_contains($text, 'pilih wilayah jaringan listrik atau tulis nama kota/provinsi perusahaan')) {
            $message['buttons'] = [
                ['title' => 'Jawa-Bali', 'payload' => 'Jawa-Bali'],
                ['title' => 'Sumatera', 'payload' => 'Sumatera'],
                ['title' => 'Kalimantan', 'payload' => 'Kalimantan'],
                ['title' => 'Sulawesi', 'payload' => 'Sulawesi'],
                ['title' => 'Maluku & Papua', 'payload' => 'Papua'],
                ['title' => 'Lainnya', 'payload' => 'Lainnya'],
                ['title' => 'Tidak ada', 'payload' => 'Tidak ada'],
            ];
        } elseif (str_contains($text, 'Bahan bakar memasak atau energi rumah tangga apa yang paling sering kamu gunakan')) {
            $message['buttons'] = [
                ['title' => 'LPG', 'payload' => 'LPG'],
                ['title' => 'CNG / gas pipa', 'payload' => 'CNG'],
                ['title' => 'Minyak tanah', 'payload' => 'Minyak tanah'],
                ['title' => 'Kayu bakar', 'payload' => 'Kayu bakar'],
                ['title' => 'Tidak ada', 'payload' => 'Tidak ada'],
            ];
        } elseif (str_contains($text, 'Pilih transportasi umum yang paling ingin dimasukkan')) {
            $message['buttons'] = [
                ['title' => 'Pesawat domestik', 'payload' => 'Pesawat domestik'],
                ['title' => 'Pesawat internasional pendek', 'payload' => 'Pesawat internasional pendek'],
                ['title' => 'Pesawat internasional panjang', 'payload' => 'Pesawat internasional panjang'],
                ['title' => 'Kereta', 'payload' => 'Kereta'],
                ['title' => 'Bus', 'payload' => 'Bus'],
                ['title' => 'Ojek Online (Ojol)', 'payload' => 'Ojol'],
                ['title' => 'Tidak ada', 'payload' => 'Tidak ada'],
            ];
        } elseif (str_contains($text, 'Pilih kelompok makanan yang paling ingin dimasukkan')) {
            $message['buttons'] = [
                ['title' => 'Beras / Nasi', 'payload' => 'Beras'],
                ['title' => 'Sapi / kambing', 'payload' => 'Sapi'],
                ['title' => 'Ayam', 'payload' => 'Ayam'],
                ['title' => 'Ikan', 'payload' => 'Ikan'],
                ['title' => 'Sayuran', 'payload' => 'Sayuran'],
                ['title' => 'Telur', 'payload' => 'Telur'],
                ['title' => 'Buah-buahan', 'payload' => 'Buah-buahan'],
                ['title' => 'Susu', 'payload' => 'Susu'],
                ['title' => 'Tidak ada', 'payload' => 'Tidak ada'],
            ];
        }

        return $message;
    }

    private function normalizeUserCalculationInput(string $message): string
    {
        $key = mb_strtolower(trim($message));

        $map = [
            'berdasarkan bbm' => 'bbm',
            'berdasarkan pemakaian bbm' => 'bbm',
            'berdasarkan jarak' => 'jarak',
            'berdasarkan jarak tempuh' => 'jarak',
            'minyak solar cn53' => 'solar_cn53',
            'minyak solar cn51' => 'solar_cn51',
            'minyak solar cn48' => 'solar_cn48',
            'minyak diesel' => 'diesel',
            'minyak bakar (mfo/hfo)' => 'minyakbakar',
            'bensin ron98' => 'ron98',
            'bensin ron92' => 'ron92',
            'bensin ron90' => 'ron90',
            'bensin ron88' => 'ron88',
            'minyak tanah' => 'kerosene',
            'lpg (liquid petroleum gas)' => 'lpg',
            'gas alam' => 'natgas',
            'cng (compressed natural gas)' => 'cng',
            'batubara (coal)' => 'coal_bit',
            'avtur (jet kerosene)' => 'avtur',
        ];

        return $map[$key] ?? $message;
    }

    private function completeInformationRequest(
        array $message,
        array $custom,
        ?User $user,
        string $userMessage
    ): array {
        try {
            if (! $user && in_array($custom['type'] ?? '', ['carbon_balance_request', 'emission_explanation_request', 'personal_action_plan_request'], true)) {
                $guestEmission = session('guest_emission_result');
                if (! $guestEmission) {
                    return [
                        'text' => 'Kamu belum melakukan perhitungan emisi pada sesi ini. Silakan ketik "hitung emisi" terlebih dahulu.',
                        'custom' => ['type' => 'auth_required'],
                    ];
                }

                if ($custom['type'] === 'personal_action_plan_request') {
                    $totalKg = $guestEmission['total_kg'] ?? 1250.00;
                    $steps = [
                        [
                            'rank' => 1,
                            'label' => 'Listrik Rumah Tangga (Scope 2)',
                            'emission_kg' => $guestEmission['scope2_kg'] ?? ($totalKg * 0.4),
                            'advice' => 'Kurangi pemakaian alat elektronik berdaya tinggi dan beralihlah ke lampu LED hemat energi.',
                        ],
                        [
                            'rank' => 2,
                            'label' => 'Kendaraan & Transportasi (Scope 1 & 3)',
                            'emission_kg' => $guestEmission['scope1_kg'] ?? ($totalKg * 0.4),
                            'advice' => 'Manfaatkan transportasi umum atau lakukan perjalanan bersama (carpooling) untuk mobilitas harian.',
                        ],
                        [
                            'rank' => 3,
                            'label' => 'Pangan & Limbah (Scope 3)',
                            'emission_kg' => $guestEmission['scope3_kg'] ?? ($totalKg * 0.2),
                            'advice' => 'Kurangi konsumsi makanan tinggi emisi seperti daging merah dan pilah sampah rumah tangga secara rutin.',
                        ],
                    ];

                    $message['text'] = "Berikut adalah rencana prioritas pengurangan emisi Anda berdasarkan estimasi sesi tamu:\n1. Listrik Rumah Tangga\n2. Transportasi\n3. Pangan & Limbah";
                    $message['custom'] = [
                        'type' => 'personal_action_plan_result',
                        'steps' => $steps,
                    ];

                    return $message;
                }

                if ($custom['type'] === 'emission_explanation_request') {
                    return $this->guestEmissionExplanation($message, $guestEmission);
                }

                $message['text'] = "Saldo karbon sementara (Sesi Tamu):\nTotal emisi terhitung: ".number_format($guestEmission['total_kg'], 2, ',', '.')." kg CO2e.\n💡 Masuk (login) untuk menyimpan riwayat dan melakukan transaksi offset nyata.";
                $message['custom'] = [
                    'type' => 'carbon_balance_result',
                    'total_kg' => $guestEmission['total_kg'],
                    'offset_kg' => 0,
                    'remaining_kg' => $guestEmission['total_kg'],
                    'offset_percentage' => 0,
                ];

                return $message;
            }

            if (! $user && ($custom['type'] ?? '') === 'offset_simulation_request') {
                $guestEmission = session('guest_emission_result');
                if (! $guestEmission) {
                    return [
                        'text' => 'Kamu belum melakukan perhitungan emisi pada sesi ini. Silakan ketik "hitung emisi" terlebih dahulu.',
                        'custom' => ['type' => 'auth_required'],
                    ];
                }

                $totalKg = $guestEmission['total_kg'] ?? 1250.00;
                $plannedTon = 1.0;
                $remainingBefore = $totalKg;
                $remainingAfter = max(0, $totalKg - ($plannedTon * 1000));
                $pricePerTon = 150000;

                $message['text'] = "Simulasi pembelian {$plannedTon} ton kredit karbon berhasil:\nSisa emisi sebelum: ".number_format($remainingBefore, 2, ',', '.')." kg\nSisa emisi sesudah: ".number_format($remainingAfter, 2, ',', '.').' kg';
                $message['custom'] = [
                    'type' => 'offset_simulation_result',
                    'planned_ton' => $plannedTon,
                    'remaining_before_kg' => $remainingBefore,
                    'remaining_after_kg' => $remainingAfter,
                    'estimated_total_cost' => $plannedTon * $pricePerTon,
                ];

                return $message;
            }

            // 3. Jika sudah login atau permintaan informasi umum lainnya, teruskan ke InformationService
            $answer = $this->informationService->answer(
                (string) $custom['type'],
                (string) ($custom['query'] ?? $userMessage),
                $user
            );

            return array_merge($message, $answer);
        } catch (Throwable $exception) {
            report($exception);

            $message['text'] = 'Informasi tersebut belum dapat ditampilkan. Silakan coba kembali.';
            $message['custom'] = ['type' => 'information_error'];

            return $message;
        }
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  array<string, mixed>  $guestEmission
     * @return array<string, mixed>
     */
    private function guestEmissionExplanation(array $message, array $guestEmission): array
    {
        $totalKg = (float) ($guestEmission['total_kg'] ?? 0);
        $scopes = [
            'Scope 1' => (float) ($guestEmission['scope1_kg'] ?? 0),
            'Scope 2' => (float) ($guestEmission['scope2_kg'] ?? 0),
            'Scope 3' => (float) ($guestEmission['scope3_kg'] ?? 0),
        ];
        arsort($scopes);
        $dominantScope = (string) array_key_first($scopes);
        $dominantValue = (float) reset($scopes);
        $percentage = $totalKg > 0 ? ($dominantValue / $totalKg) * 100 : 0;

        $message['text'] = "Hasil estimasi emisi sementara (Sesi Tamu):\n"
            .'Total: '.$this->formatNumber($totalKg).' kg CO2e ('
            .$this->formatNumber($totalKg / 1000, 6)." ton).\n"
            .$dominantScope.' merupakan kontribusi terbesar: '
            .$this->formatNumber($dominantValue).' kg CO2e atau sekitar '
            .$this->formatNumber($percentage, 1)."% dari total.\n"
            .'Masuk (login) ke akun CAMAR untuk menyimpan hasil ini secara permanen.';

        $message['custom'] = [
            'type' => 'emission_explanation_result',
            'calculation_id' => 'guest_session',
            'total_kg' => round($totalKg, 2),
            'total_ton' => round($totalKg / 1000, 6),
            'dominant_scope' => Str::lower(str_replace(' ', '', $dominantScope)),
            'dominant_activity' => null,
            'activities' => [],
        ];

        return $message;
    }

    private function isRecommendationRequest(string $message): bool
    {
        $message = Str::lower($message);

        if ($message === '/ask_project_recommendation') {
            return true;
        }

        if (Str::contains($message, ['mengapa', 'kenapa', 'alasan', 'jelaskan'])
            && Str::contains($message, 'rekomendas')) {
            return false;
        }

        return Str::contains($message, 'proyek') && Str::contains($message, [
            'rekomendas', 'carikan', 'cocok', 'sesuai', 'saran', 'pilih', 'relevan',
        ]);
    }

    private function isOffsetSimulationRequest(string $message): bool
    {
        $message = Str::lower($message);

        return Str::contains($message, [
            'simulasi offset',
            'simulasikan pembelian',
            'simulasi beli',
            'simulasi kredit karbon',
            'simulasi pembelian kredit karbon',
        ]);
    }

    private function resultText(array $result): string
    {
        $mode = $result['mode'] === 'company' ? 'perusahaan' : 'individu';

        return "Hasil estimasi emisi akun {$mode}:\n"
            .'Scope 1: '.$this->formatNumber($result['scope1_kg'])." kg CO2e\n"
            .'Scope 2: '.$this->formatNumber($result['scope2_kg'])." kg CO2e\n"
            .'Scope 3: '.$this->formatNumber($result['scope3_kg'])." kg CO2e\n"
            .'Total: '.$this->formatNumber($result['total_kg']).' kg CO2e '
            .'('.$this->formatNumber($result['total_ton'], 6)." ton)\n"
            .'Estimasi biaya offset: Rp '.$this->formatNumber($result['estimated_cost'], 0);
    }

    private function formatNumber(float|int $value, int $decimals = 2): string
    {
        return number_format((float) $value, $decimals, ',', '.');
    }
}
