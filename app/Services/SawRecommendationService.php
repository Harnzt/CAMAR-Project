<?php

namespace App\Services;

use App\Models\EmissionCalculation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Tahap 2-4 dari rekomendasi hibrida: Simple Additive Weighting (SAW)
 * bentuk BINER atas 2 kriteria.
 *
 * Kriteria:
 *  - price   : harga per ton (IDR)   — KOST    -> r_i = min(harga) / harga_i
 *  - vintage : umur proyek (tahun)   — BENEFIT -> r_i = umur_i / max(umur)
 *
 * Umur proyek = tahun_sekarang - tahun_vintage + 1
 * (vintage yang lebih lama terbit = sudah banyak kredit yang terbit).
 *
 * Bobot BINER (0/1) dari 2 toggle preferensi user:
 *  - keduanya aktif  -> w_price = 0.5, w_vintage = 0.5
 *  - hanya satu aktif -> w kriteria aktif = 1.0
 *  - keduanya mati   -> netral 0.5 / 0.5
 *
 * Skor akhir: V_i = w_price * r_i_price + w_vintage * r_i_vintage
 */
class SawRecommendationService
{
    /**
     * Kriteria: type = benefit (semakin besar semakin baik) atau cost
     * (semakin kecil semakin baik).
     *
     * @var array<string, array{label: string, type: string}>
     */
    public const CRITERIA = [
        'price' => [
            'label' => 'Harga per Ton',
            'type' => 'cost',
            'description' => 'Prioritaskan proyek dengan harga per ton yang lebih murah.',
        ],
        'vintage' => [
            'label' => 'Tahun Vintage',
            'type' => 'benefit',
            'description' => 'Prioritaskan proyek dengan vintage lebih tua (umur lebih lama).',
        ],
    ];

    public const DEFAULT_LIMIT = 6;

    /**
     * Normalisasi + perhitungan skor + alasan untuk himpunan proyek.
     * Setiap Project diberi atribut dinamis: saw_score, saw_rank,
     * saw_reasons, saw_weights.
     *
     * @param  Collection<int, Project>  $projects
     * @param  array{price: float, vintage: float}  $weights
     * @return Collection<int, Project> urut skor desc (stabil)
     */
    public function scoreProjects(Collection $projects, array $weights, ?int $year = null): Collection
    {
        $year = $year ?? now()->year;
        $projects = $projects->values();

        if ($projects->isEmpty()) {
            return $projects;
        }

        $price = $this->extractPrice($projects);
        $age = $this->extractAge($projects, $year);
        $minPrice = $this->minPositive($price);
        $maxAge = $this->maxPositive($age);
        $wPrice = (float) ($weights['price'] ?? 0.0);
        $wVintage = (float) ($weights['vintage'] ?? 0.0);

        foreach ($projects as $project) {
            $id = (int) $project->id;
            $priceValue = $price[$id] ?? null;
            $ageValue = $age[$id] ?? null;
            $rPrice = $this->normalizeCost($priceValue, $minPrice);
            $rVintage = $this->normalizeBenefit($ageValue, $maxAge);

            $score = 0.0;
            if ($rPrice !== null) {
                $score += $wPrice * $rPrice;
            }
            if ($rVintage !== null) {
                $score += $wVintage * $rVintage;
            }

            $project->setAttribute('saw_score', $score);
            $project->setAttribute('saw_weights', ['price' => $wPrice, 'vintage' => $wVintage]);
            $project->setAttribute('saw_reasons', $this->buildReasons($project, $priceValue, $ageValue, $rPrice, $rVintage));
        }

        // Sort stabil dua tahap (PHP 8+): urut kode proyek dulu, lalu skor
        // desc -> skor sama diurutkan berdasarkan kode proyek (deterministik).
        $ranked = $projects
            ->sortBy(fn (Project $p): string => (string) ($p->project_code ?? ''))
            ->sortByDesc(fn (Project $p): float => (float) $p->saw_score)
            ->values();
        foreach ($ranked as $index => $project) {
            $project->setAttribute('saw_rank', $index + 1);
        }

        return $ranked;
    }

    /**
     * Skor satu proyek terhadap himpunan seluruh proyek approved (untuk
     * halaman detail / penjelasan chatbot). Menetapkan saw_score, saw_rank,
     * saw_reasons, saw_weights, dan estimated_total_cost pada $project.
     */
    public function scoreProject(Project $project, ?User $user, ?EmissionCalculation $emission = null): Project
    {
        $pool = Project::query()->approved()->get();
        if (! $pool->contains(fn (Project $p): bool => $p->id === $project->id)) {
            return $project;
        }

        $year = now()->year;
        $scored = $this->scoreProjects($pool, $this->weightsForUser($user), $year);
        $match = $scored->first(fn (Project $p): bool => $p->id === $project->id);

        if ($match === null) {
            return $project;
        }

        $project->setAttribute('saw_score', $match->getAttribute('saw_score'));
        $project->setAttribute('saw_rank', $match->getAttribute('saw_rank'));
        $project->setAttribute('saw_reasons', $match->getAttribute('saw_reasons'));
        $project->setAttribute('saw_weights', $match->getAttribute('saw_weights'));

        $price = $project->price_per_ton !== null ? (float) $project->price_per_ton : null;
        $emissionTons = $emission && $emission->total_kg > 0 ? round((float) $emission->total_kg / 1000, 4) : 0.0;
        $project->setAttribute('estimated_total_cost', $this->estimateTotalCost($emissionTons, $price));

        return $project;
    }

    /**
     * Bobot biner dari preferensi user: w_j = b_j / Σb (b_j ∈ {0,1}).
     * Bila Σb = 0 (keduanya tidak dipilih) -> bobot netral 0.5 / 0.5.
     *
     * @return array{price: float, vintage: float}
     */
    public function weightsForUser(?User $user): array
    {
        $importance = $user?->projectPreference?->importance;

        return $this->weightsForImportance(is_array($importance) ? $importance : null);
    }

    /**
     * @param  array<string, mixed>|null  $importance  {price: 0|1, vintage: 0|1}
     * @return array{price: float, vintage: float}
     */
    public function weightsForImportance(?array $importance): array
    {
        $price = $this->toBinary($importance['price'] ?? 0);
        $vintage = $this->toBinary($importance['vintage'] ?? 0);
        $total = $price + $vintage;

        if ($total <= 0) {
            return ['price' => 0.5, 'vintage' => 0.5];
        }

        return ['price' => $price / $total, 'vintage' => $vintage / $total];
    }

    /**
     * Umur proyek (tahun): tahun_sekarang - tahun_vintage + 1.
     */
    public function projectAge(?int $vintageYear, int $currentYear): ?int
    {
        if ($vintageYear === null || $vintageYear <= 0) {
            return null;
        }

        $age = $currentYear - $vintageYear + 1;

        return $age > 0 ? $age : null;
    }

    /**
     * Estimasi total biaya: total emisi (ton) x harga per ton (IDR).
     */
    public function estimateTotalCost(float $emissionTons, ?float $pricePerTon): ?float
    {
        if ($pricePerTon === null || $emissionTons <= 0) {
            return null;
        }

        return round($emissionTons * $pricePerTon, 2);
    }

    /**
     * @param  array<int, ?float>  $values
     */
    private function minPositive(array $values): ?float
    {
        $valid = array_values(array_filter($values, fn ($v): bool => $v !== null && $v > 0));

        return $valid === [] ? null : min($valid);
    }

    /**
     * @param  array<int, ?int>  $values
     */
    private function maxPositive(array $values): ?int
    {
        $valid = array_values(array_filter($values, fn ($v): bool => $v !== null && $v > 0));

        return $valid === [] ? null : max($valid);
    }

    private function normalizeCost(?float $value, ?float $min): ?float
    {
        if ($value === null || $value <= 0 || $min === null || $min <= 0) {
            return null;
        }

        return $min / $value;
    }

    private function normalizeBenefit(?float $value, ?int $max): ?float
    {
        if ($value === null || $value <= 0 || $max === null || $max <= 0) {
            return null;
        }

        return $value / $max;
    }

    private function extractPrice(Collection $projects): array
    {
        return $projects->mapWithKeys(function (Project $project): array {
            $value = $project->price_per_ton;

            return [(int) $project->id => $value !== null ? (float) $value : null];
        })->all();
    }

    private function extractAge(Collection $projects, int $year): array
    {
        return $projects->mapWithKeys(function (Project $project) use ($year): array {
            $vintage = $project->vintage_year !== null ? (int) $project->vintage_year : null;

            return [(int) $project->id => $this->projectAge($vintage, $year)];
        })->all();
    }

    /**
     * @return array<int, string>
     */
    private function buildReasons(Project $project, ?float $price, ?int $age, ?float $rPrice, ?float $rVintage): array
    {
        $reasons = [];

        if ($rPrice !== null && $rPrice >= 0.9) {
            $reasons[] = 'Harga termurah di antara proyek yang direkomendasikan.';
        } elseif ($price !== null) {
            $reasons[] = 'Harga Rp '.number_format($price, 0).' per ton CO2e.';
        }

        if ($age !== null) {
            if ($rVintage !== null && $rVintage >= 0.9) {
                $reasons[] = 'Vintage terlama: '.(int) $age.' tahun (vintage '.$project->vintage_year.').';
            } else {
                $reasons[] = 'Vintage '.$project->vintage_year.' (umur '.(int) $age.' tahun).';
            }
        }

        if ($reasons === []) {
            $reasons[] = 'Dipilih karena keseimbangan harga dan tahun vintage.';
        }

        return $reasons;
    }

    private function toBinary(mixed $value): int
    {
        $value = (int) round((float) $value);

        return $value > 0 ? 1 : 0;
    }
}
