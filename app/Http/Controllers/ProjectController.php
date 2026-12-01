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
        $sort = $validated['sort'] ?? 'relevant';
        $category = $validated['category'] ?? null;

        // Katalog menampilkan himpunan yang sama dengan rekomendasi:
        // seluruh proyek eligible (dataset registry + proyek legacy yang
        // telah dinormalisasi), bukan hanya yang punya stok marketplace.
        $projects = Project::query()
            ->eligible()
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhere('country', 'like', "%{$search}%");
            }));

        match ($sort) {
            // Proyek dengan harga terbuka (USD) diurutkan dulu; harga null
            // (mis. proyek legacy ber-IDR saja) selalu di akhir.
            'price-low' => $projects->orderByRaw('price_per_ton_usd IS NULL')->orderBy('price_per_ton_usd')->orderByDesc('id'),
            'price-high' => $projects->orderByRaw('price_per_ton_usd IS NULL')->orderByDesc('price_per_ton_usd')->orderByDesc('id'),
            'newest' => $projects->orderByDesc('created_at')->orderByDesc('id'),
            'capacity' => $projects->orderByRaw('eligible_supply IS NULL')->orderByDesc('eligible_supply')->orderByDesc('id'),
            default => $projects->latest()->orderByDesc('id'),
        };

        $projects = $projects->paginate(9)->withQueryString();

        // Rekomendasi individual (hanya buyer): rule-based filtering -> SAW
        // -> filter kategori (maksimal 5 per kategori).
        $recommendedProjects = collect();
        $availableCategories = collect();
        $sawWeights = null;
        $preference = null;
        $totalEligible = 0;

        if ($user?->isBuyer()) {
            $preference = $user->projectPreference;
            $eligible = $this->recommendationService->prepare(null)['eligible'];
            $totalEligible = $eligible->count();
            $availableCategories = $eligible
                ->pluck('category')
                ->filter()
                ->unique()
                ->sort()
                ->values();
            $sawWeights = $this->recommendationService->weightsForUser($user);
            $recommendedProjects = $this->recommendationService
                ->recommend($user, $emission, SawRecommendationService::DEFAULT_LIMIT, null, $category);
        }

        return view('main_page.projects.projects', compact(
            'projects',
            'recommendedProjects',
            'availableCategories',
            'sawWeights',
            'preference',
            'totalEligible',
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
