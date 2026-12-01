<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Collection;

/**
 * Rule-Based Filtering: menentukan proyek yang layak direkomendasikan.
 *
 * Aturan (didesain dari audit dataset "Eligible Supply 2021+" 193 proyek
 * Gold Standard, sheet "Sheet1"):
 *
 * R1 — Status aktif:
 *      registry_status tidak boleh termasuk status non-aktif
 *      (Withdrawn, Terminated, Canceled, Rejected, On Hold);
 *      dan verification_status (bila ada) harus 'approved'.
 *      Nilai null (proyek legacy yang belum punya data tersebut) tetap lolos.
 *
 * R2 — Supply tersedia:
 *      eligible_supply (tCO2e, vintage 2021+) harus > 0.
 *
 * R3 — Atribut wajib valid:
 *      name, category, dan country harus terisi.
 *
 * Catatan desain:
 * - Harga BUKAN aturan hard filter (hanya 193/3513 proyek di dataset penuh
 *   yang memiliki harga; pada subset yang diimport semuanya punya harga,
 *   tetapi aturan tetap defensif untuk impor lanjutan).
 * - Aturan hanya menyaring kelayakan; nilai preferensi yang hilang
 *   ditangani pada tahap SAW (netral), bukan dengan eliminasi proyek.
 */
class ProjectEligibilityService
{
    public const INACTIVE_STATUSES = [
        'Withdrawn',
        'Terminated',
        'Canceled: Registered',
        'Rejected by Administrator',
        'On Hold - see notification letter',
    ];

    /**
     * @return array{eligible: Collection<int, Project>, report: array<string, mixed>}
     */
    public function prepare(?Collection $projects = null): array
    {
        $projects ??= Project::query()->get();

        $eligible = new Collection;
        $excluded = [];
        $excludedIds = [];

        foreach ($projects as $project) {
            $reasons = $this->violationReasons($project);

            if ($reasons === []) {
                $eligible->push($project);

                continue;
            }

            $excluded[] = [
                'project_id' => $project->id,
                'name' => $project->name,
                'reasons' => $reasons,
            ];
            $excludedIds[] = $project->id;
        }

        return [
            'eligible' => $eligible->values(),
            'report' => [
                'total' => $projects->count(),
                'eligible' => $eligible->count(),
                'excluded_count' => count($excluded),
                'excluded' => $excluded,
                'eligible_project_ids' => $eligible->pluck('id')->values()->all(),
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function violationReasons(Project $project): array
    {
        $reasons = [];

        // R1 — status registry & verifikasi aktif
        $status = $project->registry_status;
        if ($status !== null && in_array($status, self::INACTIVE_STATUSES, true)) {
            $reasons[] = 'R1 — status registry proyek tidak aktif ('.$status.').';
        }

        if ($project->verification_status !== null && $project->verification_status !== 'approved') {
            $reasons[] = 'R1 — status verifikasi proyek bukan approved ('.$project->verification_status.').';
        }

        // R2 — supply tersedia
        $supply = $project->eligible_supply;
        if ($supply === null || ! is_numeric($supply) || (float) $supply <= 0) {
            $reasons[] = 'R2 — eligible supply (tCO2e, vintage 2021+) tidak tersedia atau <= 0.';
        }

        // R3 — atribut wajib valid
        if (blank($project->name)) {
            $reasons[] = 'R3 — nama proyek tidak terisi.';
        }
        if (blank($project->category)) {
            $reasons[] = 'R3 — kategori (scope) proyek tidak terisi.';
        }
        if (blank($project->country) && blank($project->location)) {
            $reasons[] = 'R3 — negara/lokasi proyek tidak terisi.';
        }

        return $reasons;
    }
}
