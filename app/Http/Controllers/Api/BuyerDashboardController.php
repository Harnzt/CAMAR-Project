<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BuyerDashboardService;
use App\Services\ProjectRecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BuyerDashboardController extends Controller
{
    public function __construct(
        private readonly ProjectRecommendationService $recommendationService,
        private readonly BuyerDashboardService $dashboard,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $summary = $this->dashboard->summary($user);
        $emission = $summary['emission'];

        $recommendations = $this->recommendationService
            ->recommend($user, $emission, 3)
            ->map(fn ($project) => [
                'id' => (string) $project->id,
                'title' => $project->name,
                'location' => $project->location,
                'category' => $project->category,
                'price_per_ton' => (float) $project->price_per_ton,
                'image_url' => $project->image_url,
                'recommendation_score' => $project->recommendation_score,
                'recommendation_reasons' => $project->recommendation_reasons,
            ])
            ->values();

        return response()->json([
            'emission' => $emission ? [
                'total_kg' => (float) $emission->total_kg,
                'total_ton' => (float) $emission->total_ton,
                'scope1_kg' => (float) $emission->scope1_kg,
                'scope2_kg' => (float) $emission->scope2_kg,
                'scope3_kg' => (float) $emission->scope3_kg,
            ] : null,
            'summary' => [
                'total_offset_kg' => $summary['total_offset_kg'],
                'total_offset_ton' => $summary['total_offset_ton'],
                'offset_percentage' => round($summary['offset_percentage'], 1),
                'tree_equivalent' => $summary['tree_equivalent'],
                'total_transactions' => $summary['total_transactions'],
                'total_spent' => $summary['total_spent'],
            ],
            'recommended_projects' => $recommendations,
        ]);
    }
}
