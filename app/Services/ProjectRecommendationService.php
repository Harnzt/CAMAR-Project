<?php

namespace App\Services;

use App\Models\EmissionCalculation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Rekomendasi proyek: SAW biner 2 kriteria (harga + tahun vintage) dengan
 * SKOR GLOBAL, lalu disaring untuk penyajian.
 *
 *   Tahap 1  SAW: skor & peringkat dihitung terhadap SELURUH proyek approved
 *            (lihat SawRecommendationService). Skor bersifat global sehingga
 *            konsisten antara katalog, dashboard, API, dan halaman detail.
 *   Tahap 2  Penyajian: hasil diurutkan lalu disaring berdasarkan Kelompok
 *            (kategori) dan/atau kata kunci pencarian, diambil N teratas.
 *            Kelompok & pencarian HANYA memfilter tampilan — TIDAK mengubah
 *            skor/ranking (setiap proyek punya kelompok, jadi kategori bukan
 *            kriteria penilaian).
 *
 * Semua proyek disetujui dianggap dapat dibeli (tanpa pembatasan stok),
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
        $search = trim((string) ($search ?? ''));
        $categories = $this->cleanCategories($categories);
        $emissionTons = $emission && $emission->total_kg > 0 ? round((float) $emission->total_kg / 1000, 4) : 0.0;

        // TAHAP 1 — SAW: skor & peringkat dihitung terhadap SELURUH proyek
        // approved (global), sehingga hasil konsisten di semua konteks.
        $scored = $this->saw->scoreProjects(
            Project::query()->approved()->get(),
            $this->weightsForUser($user),
            now()->year,
        );

        // TAHAP 2 — Penyajian: kelompok & kata kunci hanya memfilter hasil
        // (tanpa mengubah skor), lalu ambil N teratas.
        return $scored
            ->filter(function (Project $project) use ($search, $categories): bool {
                if ($search !== '' && ! $this->matchesSearch($project, $search)) {
                    return false;
                }

                if (count($categories) === 1 && $project->category !== $categories[0]) {
                    return false;
                }

                return true;
            })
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

    /**
     * Pencarian bebas pada nama, lokasi, dan perusahaan (tidak case-sensitive).
     */
    private function matchesSearch(Project $project, string $search): bool
    {
        $needle = mb_strtolower($search);

        foreach ([$project->name, $project->location, $project->company_name] as $field) {
            if ($field !== null && str_contains(mb_strtolower((string) $field), $needle)) {
                return true;
            }
        }

        return false;
    }
}
