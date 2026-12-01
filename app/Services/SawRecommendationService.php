<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Personalized SAW (Simple Additive Weighting) untuk rekomendasi proyek
 * carbon offset.
 *
 * Kriteria (dibangun dari audit dataset "Sheet1" - 193 proyek Gold
 * Standard; SEMUA kriteria didukung data yang benar-benar tersedia):
 *
 * - quality  : kualitas & sertifikasi (ordinal dari kolom Certifications)
 * - standard : standar proyek / registry (ordinal dari Voluntary Registry)
 * - price    : harga per ton USD (KOST, dari harga Gold Standard Marketplace)
 * - location : kesesuaian lokasi proyek dengan alamat user (0/1 token match)
 * - supply   : ketersediaan kredit eligible supply vintage 2021+ (BENEFIT)
 *
 * Scope/kategori TIDAK menjadi kriteria bobot (digunakan sebagai filter
 * kategori hasil rekomendasi, sesuai desain sistem).
 *
 * Bobot: w_j = p_j / SUM(p_j), p_j = prioritas user 1-5 (tersimpan di
 * user_project_preferences). Tanpa preferensi tersimpan -> bobot setara.
 * Bobot dihitung per user dan tidak pernah dirata-ratakan antar user.
 *
 * Normalisasi SAW:
 * - benefit: r_ij = x_ij / max(x_j)
 * - cost   : r_ij = min(x_j) / x_ij
 * - nilai identik (max = min > 0): semua r = 1 (tidak ada diskriminasi)
 * - kolom semua <= 0: semua r = 0 (terdokumentasi, defensif)
 * - nilai null (data hilang): r = 0.5 (NETRAL — tidak menguntungkan dan
 *   tidak merugikan; proyek tidak dieliminasi hanya karena data hilang)
 * - kolom seluruhnya null: semua r = 0.5
 *
 * Skor: V_i = SUM_j (w_j * r_ij). Ranking: V desc, lalu eligible_supply
 * desc (tie-break), lalu project_code asc, lalu id asc (deterministik).
 *
 * Filter kategori diterapkan SETELAH ranking (bobot & normalisasi tetap
 * dihitung pada seluruh proyek eligible), sehingga skor antar kategori
 * tetap konsisten.
 */
class SawRecommendationService
{
    public const IMPORTANCE_MIN = 1;

    public const IMPORTANCE_MAX = 5;

    public const DEFAULT_IMPORTANCE = 3;

    public const DEFAULT_LIMIT = 5;

    /**
     * Definisi kriteria SAW.
     *
     * @var array<string, array{label: string, type: 'benefit'|'cost'}>
     */
    public const CRITERIA = [
        'quality' => ['label' => 'Kualitas & Sertifikasi', 'type' => 'benefit'],
        'standard' => ['label' => 'Standar Proyek (Registry)', 'type' => 'benefit'],
        'price' => ['label' => 'Harga per Ton', 'type' => 'cost'],
        'location' => ['label' => 'Kesesuaian Lokasi', 'type' => 'benefit'],
        'supply' => ['label' => 'Ketersediaan Kredit (Supply)', 'type' => 'benefit'],
    ];

    /**
     * Tier ordinal registry (semakin tinggi semakin diakui secara global).
     *
     * @var array<string, int>
     */
    private const REGISTRY_TIERS = [
        'GOLD' => 4,
        'VCS' => 3,
        'CAR' => 2,
        'ACR' => 2,
        'ISO' => 1,
        'ART' => 1,
    ];

    /**
     * Token stop saat mencocokkan lokasi.
     *
     * @var array<int, string>
     */
    private const LOCATION_STOPWORDS = [
        'the', 'dan', 'di', 'ke', 'dari', 'untuk',
        'provinsi', 'kabupaten', 'kota', 'kecamatan',
        'state', 'region', 'country',
    ];

    /**
     * Nilai kriteria mentah per proyek (null = data tidak tersedia).
     *
     * @return array<string, float|null>
     */
    public function criteriaValues(Project $project, ?User $user = null): array
    {
        return [
            'quality' => $this->certificationTier($project->certifications),
            'standard' => $this->standardTier($project),
            'price' => $project->price_per_ton_usd !== null && is_numeric($project->price_per_ton_usd)
                ? (float) $project->price_per_ton_usd
                : null,
            'location' => $this->locationValue($project, $user),
            'supply' => $project->eligible_supply !== null && is_numeric($project->eligible_supply)
                ? (float) $project->eligible_supply
                : null,
        ];
    }

    /**
     * Tier ordinal dari kolom Certifications.
     *
     * Mapping (base 1, +1 per sinyal kualitas, maksimum 4):
     * - 1: hanya label dasar ('Emission Reduction' / 'Emission Removal')
     * - 2: + CORSIA (pilot 2021-2023) / Article 6 / DEBS / SD VISta / CCBS
     * - 3: + ICVCM CCP
     * - 4: + CORSIA 2024-2026 (First Phase)
     * null/empty -> null (netral pada normalisasi).
     */
    public function certificationTier(?string $certifications): ?float
    {
        if (blank($certifications)) {
            return null;
        }

        $text = Str::lower($certifications);

        $points = 0;
        $points += str_contains($text, 'icvcm ccp') ? 1 : 0;
        $points += str_contains($text, 'corsia 2024-2026') ? 1 : 0;
        $points += str_contains($text, 'corsia') ? 1 : 0;
        $points += (str_contains($text, 'article six') || str_contains($text, 'article 6')) ? 1 : 0;
        $points += str_contains($text, 'debs') ? 1 : 0;
        $points += str_contains($text, 'sd vista') ? 1 : 0;
        $points += str_contains($text, 'ccbs') ? 1 : 0;

        return (float) min(4, 1 + $points);
    }

    /**
     * Tier ordinal standar proyek. Registry kode dipakai bila tersedia
     * (dataset import); proyek legacy dipetakan dari label `standard`.
     */
    public function standardTier(Project $project): ?float
    {
        if (! blank($project->registry)) {
            $code = Str::upper(trim((string) $project->registry));

            return $this->REGISTRY_TIERS[$code] ?? 1.0;
        }

        if (blank($project->standard)) {
            return null;
        }

        $text = Str::lower($project->standard);

        return match (true) {
            str_contains($text, 'gold standard') => 4.0,
            str_contains($text, 'vcs') || str_contains($text, 'verra') => 3.0,
            str_contains($text, 'acr') => 2.0,
            str_contains($text, 'plan vivo') => 2.0,
            str_contains($text, 'car') => 2.0,
            str_contains($text, 'iso') => 1.0,
            default => 1.0,
        };
    }

    /**
     * Kesesuaian lokasi: 1.0 bila token alamat user cocok dengan token
     * lokasi proyek, 0.0 bila tidak. null bila user tidak memiliki data
     * lokasi (kriteria menjadi netral untuk semua proyek).
     */
    public function locationValue(Project $project, ?User $user): ?float
    {
        if ($user === null) {
            return null;
        }

        $userTokens = $this->locationTokens($user->country, $user->province, $user->regency, $user->district, $user->address);

        if ($userTokens === []) {
            return null;
        }

        $projectTokens = $this->locationTokens(
            $project->country,
            $project->location,
            $project->region,
        );

        return collect($userTokens)
            ->intersect($projectTokens)
            ->isNotEmpty() ? 1.0 : 0.0;
    }

    /**
     * @param  array<int, string>  $userTokens
     * @param  array<int, string>  $projectTokens
     * @return array<int, string>
     */
    private function locationTokens(...$fields): array
    {
        $tokens = [];

        foreach ($fields as $field) {
            if (blank($field)) {
                continue;
            }

            foreach (preg_split('/[^a-z0-9]+/i', Str::lower((string) $field)) ?: [] as $token) {
                if ($token !== '' && strlen($token) >= 3 && ! in_array($token, self::LOCATION_STOPWORDS, true)) {
                    $tokens[] = $token;
                }
            }
        }

        return array_values(array_unique($tokens));
    }

    /**
     * Bobot kriteria dari preferensi user (w_j = p_j / SUM p_j).
     * Prioritas di-clamp 1-5; kriteria yang hilang dari data tersimpan
     * memakai nilai default 3; tanpa preferensi -> bobot setara.
     *
     * @return array<string, float>
     */
    public function weightsForUser(?User $user): array
    {
        $importance = $user?->projectPreference?->importance;

        return $this->weightsForImportance(is_array($importance) ? $importance : null);
    }

    /**
     * @param  array<string, mixed>|null  $importance
     * @return array<string, float>
     */
    public function weightsForImportance(?array $importance): array
    {
        $keys = array_keys(self::CRITERIA);

        if ($importance === null) {
            return array_fill_keys($keys, 1.0 / count($keys));
        }

        $clamped = [];
        $sum = 0.0;

        foreach ($keys as $key) {
            $value = $importance[$key] ?? self::DEFAULT_IMPORTANCE;
            $value = is_numeric($value) ? (int) round((float) $value) : self::DEFAULT_IMPORTANCE;
            $clamped[$key] = max(self::IMPORTANCE_MIN, min(self::IMPORTANCE_MAX, $value));
            $sum += $clamped[$key];
        }

        if ($sum <= 0) {
            return array_fill_keys($keys, 1.0 / count($keys));
        }

        $weights = [];

        foreach ($clamped as $key => $value) {
            $weights[$key] = $value / $sum;
        }

        return $weights;
    }

    /**
     * Hitung ranking SAW individual.
     *
     * @param  Collection<int, Project>|null  $eligible  Proyek hasil rule-based filtering
     * @return array{rankings: Collection<int, Project>, weights: array<string, float>, total_ranked: int}
     */
    public function recommend(
        User $user,
        ?Collection $eligible = null,
        ?string $category = null,
        int $limit = self::DEFAULT_LIMIT
    ): array {
        $eligible ??= (new ProjectEligibilityService)->prepare(null)['eligible'];
        $weights = $this->weightsForUser($user);

        if ($eligible->isEmpty()) {
            return ['rankings' => new Collection, 'weights' => $weights, 'total_ranked' => 0];
        }

        // 1. Nilai mentah per proyek
        $values = [];

        foreach ($eligible as $project) {
            $values[$project->id] = $this->criteriaValues($project, $user);
        }

        // 2. Normalisasi per kriteria pada SELURUH set eligible
        $normalized = [];

        foreach (array_keys(self::CRITERIA) as $key) {
            $raws = collect($values)
                ->map(fn (array $v) => $v[$key])
                ->filter(fn (?float $v) => $v !== null)
                ->values();

            foreach ($values as $projectId => $v) {
                $normalized[$projectId][$key] = ($v[$key] === null || $raws->isEmpty())
                    ? 0.5
                    : $this->normalizeValue($v[$key], $raws, self::CRITERIA[$key]['type']);
            }
        }

        // 3. Skor SAW + kontribusi per kriteria
        $scores = [];
        $contributions = [];

        foreach ($eligible as $project) {
            $score = 0.0;
            $contrib = [];

            foreach ($weights as $key => $weight) {
                $contrib[$key] = $weight * $normalized[$project->id][$key];
                $score += $contrib[$key];
            }

            $scores[$project->id] = round($score, 6);
            $contributions[$project->id] = $contrib;
        }

        // 4. Ranking deterministik: skor desc -> supply desc -> project_code asc -> id asc
        $ranked = $eligible->values()->sort(function (Project $a, Project $b) use ($scores): int {
            if ($scores[$b->id] !== $scores[$a->id]) {
                return $scores[$b->id] <=> $scores[$a->id];
            }

            $supplyA = (float) ($a->eligible_supply ?? 0);
            $supplyB = (float) ($b->eligible_supply ?? 0);

            if ($supplyB !== $supplyA) {
                return $supplyB <=> $supplyA;
            }

            $codeA = $a->project_code;
            $codeB = $b->project_code;

            if ($codeA !== null && $codeB !== null) {
                return strcmp($codeA, $codeB);
            }

            if ($codeA === null && $codeB === null) {
                return $a->id <=> $b->id;
            }

            return $codeA === null ? 1 : -1;
        })->values();

        // 5. Lampirkan detail SAW ke model (atribut, bukan kolom)
        $ranked->each(function (Project $project, int $index) use ($scores, $values, $normalized, $contributions, $weights): void {
            $project->setAttribute('saw_score', $scores[$project->id]);
            $project->setAttribute('saw_rank', $index + 1);
            $project->setAttribute('saw_criteria_values', $values[$project->id]);
            $project->setAttribute('saw_normalized_values', $normalized[$project->id]);
            $project->setAttribute('saw_contributions', $contributions[$project->id]);
            $project->setAttribute('saw_weights', $weights);
            $project->setAttribute('saw_reasons', $this->buildReasons($project, $values[$project->id], $contributions[$project->id]));
        });

        // 6. Filter kategori (setelah ranking, bobot tetap sama) + batas hasil
        $filtered = $ranked->when(
            $category !== null && $category !== '',
            fn (Collection $c) => $c->where('category', $category)
        );

        return [
            'rankings' => $filtered->take($limit)->values(),
            'weights' => $weights,
            'total_ranked' => $ranked->count(),
        ];
    }

    /**
     * Normalisasi satu nilai berdasarkan kolom kriteria.
     */
    private function normalizeValue(float $value, Collection $raws, string $type): float
    {
        $max = (float) $raws->max();
        $min = (float) $raws->min();

        if ($type === 'cost') {
            if ($min <= 0) {
                return 0.0;
            }

            if ($max === $min) {
                return 1.0;
            }

            return $value > 0 ? $min / $value : 0.0;
        }

        // benefit
        if ($max <= 0) {
            return 0.0;
        }

        if ($max === $min) {
            return 1.0;
        }

        return $value / $max;
    }

    /**
     * Ringkasan alasan rekomendasi (maksimal 4), berbasis kriteria yang
     * benar-benar memiliki nilai pada dataset.
     *
     * @param  array<string, float|null>  $values
     * @param  array<string, float>  $contributions
     * @return array<int, string>
     */
    private function buildReasons(Project $project, array $values, array $contributions): array
    {
        $reasons = [];

        if ($values['location'] === 1.0) {
            $reasons[] = 'Lokasi proyek sesuai dengan wilayah Anda ('.$project->country.').';
        }

        if ($values['quality'] !== null && $values['quality'] >= 3) {
            $reasons[] = 'Tersertifikasi lanjutan: '.Str::limit((string) $project->certifications, 70, '').
            ' (tier kualitas '.(int) $values['quality'].' dari 4).';
        }

        if ($values['price'] !== null) {
            $reasons[] = 'Harga terbuka $'.number_format($values['price'], 0, '.', ' ').' per ton CO2e.';
        }

        if ($values['supply'] !== null && $values['supply'] > 0) {
            $reasons[] = 'Ketersediaan kredit '.number_format($values['supply'], 0, ',', '.').' ton CO2e (vintage 2021+).';
        }

        // Lengkapi dari kriteria berkontribusi tertinggi bila masih kurang
        if (count($reasons) < 3) {
            $top = collect($contributions)
                ->sortDesc()
                ->keys()
                ->take(3)
                ->all();

            foreach ($top as $key) {
                if (count($reasons) >= 3) {
                    break;
                }

                $sentence = match ($key) {
                    'quality' => 'Nilai sertifikasi/kualitas proyek termasuk yang tertinggi di antara proyek eligible.',
                    'standard' => 'Dikelola di bawah registry yang diakui ('.($project->registry ?? $project->standard).').',
                    'supply' => 'Menyediakan volume kredit yang besar untuk kebutuhan offset.',
                    'price' => 'Harga per ton termasuk kompetitif di antara proyek eligible.',
                    'location' => 'Lokasi proyek relevan dengan profil Anda.',
                    default => null,
                };

                if ($sentence !== null) {
                    $reasons[] = $sentence;
                }
            }
        }

        return array_slice($reasons, 0, 4);
    }
}
