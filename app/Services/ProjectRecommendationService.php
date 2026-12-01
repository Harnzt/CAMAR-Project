<?php

namespace App\Services;

use App\Models\EmissionCalculation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Facade rekomendasi proyek berbasis personalized SAW.
 *
 * Urutan kerja:
 * 1. Rule-Based Filtering (ProjectEligibilityService) -> proyek eligible.
 * 2. Personalized SAW (SawRecommendationService) dengan bobot preferensi
 *    user (user_project_preferences) -> ranking individual.
 * 3. Filter kategori (opsional) + batas hasil (default 5).
 *
 * Parameter $emission dipertahankan untuk kompatibilitas pemanggil lama
 * (controller & chatbot); konteks kalkulasi emisi tidak mengubah bobot
 * SAW — bobot sepenuhnya berasal dari preferensi user.
 */
class ProjectRecommendationService
{
    public function __construct(
        private readonly ProjectEligibilityService $eligibility,
        private readonly SawRecommendationService $saw,
    ) {}

    /**
     * @return Collection<int, Project> Proyek ter-ranking (atribut saw_* terpasang)
     */
    public function recommend(
        User $user,
        ?EmissionCalculation $emission = null,
        int $limit = 5,
        ?Collection $projects = null,
        ?string $category = null,
        bool $purchasable = false
    ): Collection {
        $eligible = $this->eligibleProjects($projects, $purchasable);

        return $this->saw->recommend($user, $eligible, $category, $limit)['rankings'];
    }

    /**
     * Skoring satu proyek dalam konteks seluruh set eligible (dipakai
     * chatbot untuk menjelaskan mengapa suatu proyek direkomendasikan).
     */
    public function scoreProject(
        Project $project,
        User $user,
        ?EmissionCalculation $emission = null,
        ?Collection $candidates = null
    ): Project {
        $eligible = $this->eligibleProjects($candidates);

        if (! $eligible->contains(fn (Project $candidate) => $candidate->id === $project->id)) {
            return $project;
        }

        $rankings = $this->saw->recommend($user, $eligible, null, $eligible->count())['rankings'];

        return $rankings->firstWhere('id', $project->id) ?? $project;
    }

    /**
     * @return array{eligible: Collection<int, Project>, report: array<string, mixed>}
     */
    public function prepare(?Collection $projects = null): array
    {
        return $this->eligibility->prepare($projects);
    }

    /**
     * Bobot SAW per kriteria untuk user (w_j = p_j / SUM p_j).
     *
     * @return array<string, float>
     */
    public function weightsForUser(User $user): array
    {
        return $this->saw->weightsForUser($user);
    }

    /**
     * @param  Collection<int, Project>|null  $projects
     */
    private function eligibleProjects(?Collection $projects = null, bool $purchasable = false): Collection
    {
        $eligible = $this->eligibility->prepare($projects)['eligible'];

        if (! $purchasable) {
            return $eligible;
        }

        // Alur pembelian hanya boleh memakai proyek dengan harga & stok
        // yang bisa dipesan langsung di CAMAR.
        return $eligible->filter(
            fn (Project $project) => $project->stock_available > 0
                && $project->price_per_ton !== null
        )->values();
    }
}
