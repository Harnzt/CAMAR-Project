<?php

namespace App\Http\Controllers;

use App\Http\Requests\Project\IndexProjectRequest;
use App\Models\EmissionCalculation;
use App\Models\Project;
use App\Services\ProjectRecommendationService;
use Illuminate\Support\Facades\Auth;

class ProjectController extends Controller
{
    public function __construct(
        private readonly ProjectRecommendationService $recommendationService
    ) {}

    /**
     * Halaman list semua proyek (Katalog Adaptif)
     */
    public function index(IndexProjectRequest $request)
    {
        $validated = $request->validated();

        $user = Auth::user();
        $emission = null;

        if ($user && $user->isBuyer()) {
            // Ambil data kalkulasi terakhir user dari database
            $emission = EmissionCalculation::where('user_id', $user->id)
                ->latest()
                ->first();
        }

        $search = trim((string) ($validated['search'] ?? ''));
        $sort = $validated['sort'] ?? 'relevant';

        $projects = Project::query()
            ->approved()
            ->where('stock_available', '>', 0)
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            }));

        match ($sort) {
            'price-low' => $projects->orderBy('price_per_ton')->orderByDesc('id'),
            'price-high' => $projects->orderByDesc('price_per_ton')->orderByDesc('id'),
            'newest' => $projects->orderByDesc('created_at')->orderByDesc('id'),
            'capacity' => $projects->orderByDesc('stock_available')->orderByDesc('id'),
            default => $projects->latest()->orderByDesc('id'),
        };

        $projects = $projects->paginate(9)->withQueryString();

        // 2. Sediakan wadah kosong untuk rekomendasi proyek agar tidak memicu undefined variable
        $recommendedProjects = collect();

        if ($user?->isBuyer()) {
            $recommendedProjects = $this->recommendationService
                ->recommend($user, $emission, 3);
        }

        // 4. Pastikan memanggil view 'index', bukan 'projects' lagi
        return view('main_page.projects.projects', compact('projects', 'recommendedProjects', 'user', 'emission'));
    }

    /**
     * Halaman detail satu proyek
     */
    public function show($id)
    {
        // 1. Ambil data (pakai find biasa dulu agar tidak langsung 404 kalau kosong)
        $project = Project::approved()->find($id);

        if (! $project) {
            abort(404);
        }

        // 3. Arahkan ke file resources/views/main_page/projects/show.blade.php
        return view('main_page.projects.show', compact('project'));
    }

    // public function boot(): void
    // {
    //     // 🔥 2. TAMBAHKAN BARIS INI AGAR PAGINATION OTOMATIS PAKAI CSS BOOTSTRAP 5
    //     Paginator::useBootstrapFive();
    // }
}
