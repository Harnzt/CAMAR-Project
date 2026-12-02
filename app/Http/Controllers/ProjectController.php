<?php

namespace App\Http\Controllers;

use App\Http\Requests\Project\IndexProjectRequest;
use App\Models\EmissionCalculation;
use App\Models\Project;
use App\Services\ProjectRecommendationService;
use App\Services\SawRecommendationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProjectController extends Controller
{
    public function __construct(
        private readonly ProjectRecommendationService $recommendationService
    ) {}

    /**
     * Halaman proyek: katalog (dataset yang sama dengan rekomendasi,
     * rule-based filtering) + rekomendasi individual berbasis personalized
     * SAW (rule-based filtering -> SAW -> filter kategori, maksimal 5 per
     * kategori).
     */
    public function index(IndexProjectRequest $request)
    {
        $validated = $request->validated();

        $user = Auth::user();
        $emission = null;

        if ($user && $user->isBuyer()) {
            // Reuse hasil kalkulasi emisi tersimpan (yang terakhir)
            $emission = EmissionCalculation::where('user_id', $user->id)
                ->latest()
                ->first();
        }

        $search = trim((string) ($validated['search'] ?? ''));
        $sort = $validated['sort'] ?? 'relevance';
        $category = $validated['category'] ?? null;
        $category = $category && in_array($category, Project::CATEGORIES, true) ? $category : null;

        // Katalog menampilkan seluruh proyek yang disetujui, bisa dicari dan
        // disaring berdasarkan satu kelompok.
        $projects = Project::query()
            ->approved()
            ->when($category !== null, fn ($query) => $query->where('category', $category))
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            }));

        match ($sort) {
            // Urutkan berdasarkan harga/vintage; proyek tanpa nilai diletakkan di akhir
            // (orderByRaw 'kolom IS NULL' menghasilkan 0 untuk baris bernilai, 1 untuk NULL).
            'price-low' => $projects->orderByRaw('price_per_ton IS NULL')->orderBy('price_per_ton')->orderBy('id'),
            'price-high' => $projects->orderByRaw('price_per_ton IS NULL')->orderByDesc('price_per_ton')->orderByDesc('id'),
            'vintage' => $projects->orderByRaw('vintage_year IS NULL')->orderByDesc('vintage_year')->orderByDesc('id'),
            default => $projects->latest()->orderByDesc('id'),
        };

        $projects = $projects->paginate(9)->withQueryString();

        // Rekomendasi individual (hanya buyer): filter kelompok (constraint,
        // maksimal 1) lalu SAW biner 2 kriteria (harga + tahun vintage).
        $recommendedProjects = collect();
        $availableCategories = Project::query()->approved()->distinct()->orderBy('category')->pluck('category');
        $sawWeights = null;
        $preference = null;
        $totalApproved = Project::query()->approved()->count();

        if ($user?->isBuyer()) {
            $preference = $user->projectPreference;
            $sawWeights = $this->recommendationService->weightsForUser($user);
            $recommendedProjects = $this->recommendationService
                ->recommend($user, $emission, SawRecommendationService::DEFAULT_LIMIT, $search !== '' ? $search : null, $category ? [$category] : []);
        }

        return view('main_page.projects.projects', compact(
            'projects',
            'recommendedProjects',
            'availableCategories',
            'sawWeights',
            'preference',
            'totalApproved',
            'user',
            'emission',
            'category',
            'search',
        ));
    }

    /**
     * Halaman detail satu proyek
     */
    public function show(Request $request, $id)
    {
        // 1. Ambil data (pakai find biasa dulu agar tidak langsung 404 kalau kosong)
        $project = Project::approved()->find($id);

        if (! $project) {
            abort(404);
        }

        // Konteks SAW bila proyek termasuk himpunan eligible (untuk buyer)
        $sawContext = null;
        $user = $request->user();

        if ($user?->isBuyer()) {
            $sawContext = $this->recommendationService->scoreProject($project, $user);

            if ($sawContext->getAttribute('saw_score') === null) {
                $sawContext = null;
            }
        }

        return view('main_page.projects.show', compact('project', 'sawContext'));
    }
}
