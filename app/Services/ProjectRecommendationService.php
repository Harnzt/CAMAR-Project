<?php

namespace App\Services;

use App\Models\EmissionCalculation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Rekomendasi hibrida: Constraint-Based Filtering + SAW bentuk biner.
 *
 *   Tahap 1  Constraint-Based Filtering -> mempersempit berdasarkan
 *            KATEGORI/Kelompok proyek:
 *              - tepat 1 kelompok dipilih  -> filter kategori = kelompok tsb
 *              - 0 atau >1 kelompok dipilih -> seluruh proyek lolos
 *   Tahap 2-4  SAW 2 kriteria (harga + tahun vintage), bobot biner
 *            (lihat SawRecommendationService).
 *
 * Semua proyek disetujui dianggap dapat dibeli (tidak ada pembatasan stok),
 * sehingga estimasi total biaya = total emisi (ton) x harga per ton (IDR).
 */
class ProjectRecommendationService
{
    public function __construct(private readonly SawRecommendationService $saw) {}

    /**
     * @param  array<int, string>  $categories  daftar kelompok yang dipilih user
     * @return Collection<int, Project> proyek terpilih urut skor desc
     */
    public function recommend(
        ?User $user,
        ?EmissionCalculation $emission = null,
        int $limit = SawRecommendationService::DEFAULT_LIMIT,
        ?string $search = null,
        array $categories = [],
    ): Collection {
        $search = $search !== null ? trim($search) : null;
        $categories = $this->cleanCategories($categories);
        $emissionTons = $emission && $emission->total_kg > 0 ? round((float) $emission->total_kg / 1000, 4) : 0.0;

        // Tahap 1: constraint-based filtering (kelompok kategori).
        $query = Project::query()->approved();
        if ($search !== null && $search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%");
            });
        }
        if (count($categories) === 1) {
            $query->where('category', $categories[0]);
        }

        $weights = $this->weightsForUser($user);
        $year = now()->year;

        return $this->saw
            ->scoreProjects($query->get(), $weights, $year)
            ->take($limit)
            ->values()
            ->map(function (Project $project) use ($emissionTons): Project {
                $price = $project->price_per_ton !== null ? (float) $project->price_per_ton : null;
                $project->setAttribute('estimated_total_cost', $this->saw->estimateTotalCost($emissionTons, $price));

                return $project;
            });
    }

    /**
     * Skor proyek (untuk halaman detail / penjelasan chatbot). Menetapkan
     * saw_score, saw_rank, saw_reasons, saw_weights, estimated_total_cost.
     */
    public function scoreProject(Project $project, ?User $user, ?EmissionCalculation $emission = null): Project
    {
        return $this->saw->scoreProject($project, $user, $emission);
    }

    /**
     * Bobot biner dari preferensi user.
     *
     * @return array{price: float, vintage: float}
     */
    public function weightsForUser(?User $user): array
    {
        return $this->saw->weightsForUser($user);
    }

    /**
     * @param  array<int, string>  $categories
     * @return array<int, string>
     */
    private function cleanCategories(array $categories): array
    {
        return array_values(array_filter(
            array_map(static fn ($value): string => trim((string) $value), $categories),
            static fn (string $value): bool => $value !== '',
        ));
    }
}
