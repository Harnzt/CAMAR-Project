<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProjectRequest;
use App\Http\Requests\Admin\UpdateProjectRequest;
use App\Models\Project;
use App\Services\AdminAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectManagementController extends Controller
{
    /**
     * Fields that change what a buyer's certificate certifies. Editing one of
     * these on an approved project sends it back to the auditor.
     */
    private const INTEGRITY_FIELDS = [
        'methodology',
        'verified_year',
        'vintage_year',
        'co2_per_year',
        'verified_emission_reduction',
        'project_code',
    ];

    public function __construct(private readonly AdminAuditService $audit) {}

    public function create(): View
    {
        return view('main_page.admin-panel.projects.form', ['project' => new Project]);
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $this->authorize('manage', Project::class);

        $validated = $request->validated();
        // Proyek baru tidak langsung tayang: auditor memeriksanya lebih dulu.
        $validated['verification_status'] = 'pending';
        $validated['submitted_at'] = now();
        $validated['image'] = $this->storeImage($request);

        $project = Project::create($validated);
        $this->audit->log('project.created', "Admin membuat proyek {$project->name} dan mengajukannya ke auditor.", $project, [], $project->only([
            'name', 'company_name', 'category', 'location', 'price_per_ton', 'verification_status',
        ]));

        return redirect()->route('admin.projects.index')
            ->with('success', 'Proyek berhasil ditambahkan dan dikirim ke auditor untuk diverifikasi. Proyek akan tayang setelah disetujui.');
    }

    public function edit(Project $project): View
    {
        return view('main_page.admin-panel.projects.form', compact('project'));
    }

    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $this->authorize('manage', Project::class);

        $validated = $request->validated();
        $oldValues = $project->only(array_keys($validated));
        $oldImage = $project->image;
        $image = $this->storeImage($request);
        if ($image !== null) {
            $validated['image'] = $image;
        } else {
            unset($validated['image']);
        }

        $reviewReason = $this->reviewReason($project, $validated);
        if ($reviewReason !== null) {
            $oldValues['verification_status'] = $project->verification_status;
            $validated['verification_status'] = 'pending';
            $validated['submitted_at'] = now();
        }

        $project->update($validated);

        if ($image !== null) {
            $this->deleteImageIfUnused($oldImage);
        }

        $this->audit->log(
            'project.updated',
            "Admin memperbarui proyek {$project->name}.".($reviewReason ? " Dikirim ulang ke auditor: {$reviewReason}." : ''),
            $project,
            $oldValues,
            $project->only(array_keys($validated))
        );

        return redirect()->route('admin.projects.index')->with(
            'success',
            $reviewReason
                ? "Proyek diperbarui dan dikirim ulang ke auditor ({$reviewReason}). Proyek tidak tayang sampai disetujui."
                : 'Proyek berhasil diperbarui.'
        );
    }

    /**
     * Why an update needs a new auditor decision, or null when it does not.
     * Editing price, description, or image keeps the project live.
     *
     * @param  array<string, mixed>  $validated
     */
    private function reviewReason(Project $project, array $validated): ?string
    {
        if (in_array($project->verification_status, ['rejected', 'revision_required'], true)) {
            return 'perbaikan setelah catatan auditor';
        }

        if ($project->verification_status !== 'approved') {
            return null;
        }

        foreach (self::INTEGRITY_FIELDS as $field) {
            if (! array_key_exists($field, $validated)) {
                continue;
            }

            if ($this->integrityValue($field, $validated[$field]) !== $this->integrityValue($field, $project->{$field})) {
                return 'data metodologi/verifikasi berubah';
            }
        }

        return null;
    }

    /**
     * Comparable form of an integrity field, so re-saving the form unchanged
     * (CRLF from textareas, "5" vs 5, the form showing an empty reduction as 0)
     * is not mistaken for an edit.
     */
    private function integrityValue(string $field, mixed $value): string
    {
        if ($field === 'verified_emission_reduction') {
            $value ??= 0;
        }

        if (is_numeric($value)) {
            return (string) (0 + $value);
        }

        return trim(str_replace("\r\n", "\n", (string) ($value ?? '')));
    }

    public function destroy(Project $project): RedirectResponse
    {
        $this->authorize('manage', Project::class);

        if ($project->orders()->exists()) {
            return redirect()->route('admin.projects.index')
                ->with('error', 'Proyek yang sudah memiliki transaksi tidak dapat dihapus.');
        }

        $name = $project->name;
        $image = $project->image;
        $oldValues = $project->only(['name', 'company_name', 'category', 'verification_status']);
        $project->delete();
        $this->deleteImageIfUnused($image);
        $this->audit->log('project.deleted', "Admin menghapus proyek {$name}.", $project, $oldValues);

        return redirect()->route('admin.projects.index')->with('success', 'Proyek berhasil dihapus.');
    }

    private function storeImage(Request $request): ?string
    {
        if (! $request->hasFile('image')) {
            return null;
        }

        $image = $request->file('image');
        $fileName = uniqid('project_', true).'.'.$image->extension();
        $image->move(public_path('images'), $fileName);

        return $fileName;
    }

    private function deleteImageIfUnused(?string $fileName): void
    {
        if (blank($fileName)) {
            return;
        }

        if (Project::query()->where('image', $fileName)->exists()) {
            return;
        }

        $path = public_path('images/'.$fileName);

        if (is_file($path)) {
            unlink($path);
        }
    }
}
