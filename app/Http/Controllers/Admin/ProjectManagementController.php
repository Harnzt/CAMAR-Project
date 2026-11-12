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
    public function __construct(private readonly AdminAuditService $audit) {}

    public function create(): View
    {
        return view('main_page.admin-panel.projects.form', ['project' => new Project]);
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $this->authorize('manage', Project::class);

        $validated = $request->validated();
        $validated['verification_status'] = 'approved';
        $validated['reviewed_by'] = $request->user()->id;
        $validated['reviewed_at'] = now();
        $validated['submitted_at'] = now();
        $validated['image'] = $this->storeImage($request);

        $project = Project::create($validated);
        $this->audit->log('project.created', "Admin membuat proyek {$project->name}.", $project, [], $project->only([
            'name', 'company_name', 'category', 'location', 'price_per_ton', 'stock_available',
        ]));

        return redirect()->route('admin.projects.index')->with('success', 'Proyek berhasil ditambahkan.');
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

        $project->update($validated);

        if ($image !== null) {
            $this->deleteImageIfUnused($oldImage);
        }

        $this->audit->log('project.updated', "Admin memperbarui proyek {$project->name}.", $project, $oldValues, $project->only(array_keys($validated)));

        return redirect()->route('admin.projects.index')->with('success', 'Proyek berhasil diperbarui.');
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
