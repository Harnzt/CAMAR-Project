<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateProjectVerificationRequest;
use App\Models\DocumentVerification;
use App\Models\Project;
use App\Services\AdminAuditService;
use Illuminate\Http\Request;

class ProjectVerificationController extends Controller
{
    private const PROJECT_DOCUMENT_LABELS = [
        'methodology_document' => 'Dokumen Metodologi',
        'verification_certificate' => 'Sertifikat Verifikasi',
        'location_map' => 'Peta Lokasi',
        'mrv_report' => 'Laporan MRV',
    ];

    public function __construct(private readonly AdminAuditService $audit) {}

    public function index(Request $request)
    {
        $query = Project::query();

        if ($request->filled('status')) {
            $query->where('verification_status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('company_name', 'like', "%{$search}%")
                ->orWhere('category', 'like', "%{$search}%"));
        }

        $projects = $query->latest()->paginate(12)->withQueryString();

        return view('main_page.admin-panel.projects.index', compact('projects'));
    }

    public function show(Project $project)
    {
        $project->load(['reviewer']);

        $documents = DocumentVerification::query()
            ->with('reviewer')
            ->whereIn('document_type', $this->projectDocumentTypes($project->id))
            ->latest()
            ->get()
            ->map(function (DocumentVerification $document) use ($project) {
                $field = preg_replace("/^project_{$project->id}_/", '', $document->document_type);
                $document->display_type = self::PROJECT_DOCUMENT_LABELS[$field]
                    ?? strtoupper(str_replace('_', ' ', $field));

                return $document;
            });

        return view('main_page.admin-panel.projects.show', compact('project', 'documents'));
    }

    private function projectDocumentTypes(int $projectId): array
    {
        return collect(array_keys(self::PROJECT_DOCUMENT_LABELS))
            ->map(fn (string $field) => "project_{$projectId}_{$field}")
            ->all();
    }

    public function update(UpdateProjectVerificationRequest $request, Project $project)
    {
        $this->authorize('verify', Project::class);

        $validated = $request->validated();

        if (in_array($validated['verification_status'], ['rejected', 'revision_required'], true)
            && blank($validated['notes'] ?? null)) {
            return back()->withErrors(['notes' => 'Alasan wajib diisi untuk penolakan atau permintaan revisi.']);
        }

        $old = $project->only([
            'verification_status', 'reviewed_by', 'reviewed_at',
            'rejection_reason', 'admin_notes',
        ]);

        $project->update([
            'verification_status' => $validated['verification_status'],
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'rejection_reason' => $validated['verification_status'] === 'rejected'
                ? $validated['notes'] ?? null
                : null,
            'admin_notes' => $validated['notes'] ?? null,
        ]);

        $this->audit->log(
            'project.reviewed',
            "Proyek {$project->name} ditinjau dengan status {$validated['verification_status']}.",
            $project,
            $old,
            $project->only(array_keys($old))
        );

        return back()->with('success', 'Status verifikasi proyek berhasil diperbarui.');
    }
}
