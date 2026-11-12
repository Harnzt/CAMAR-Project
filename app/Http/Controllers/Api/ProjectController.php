<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\IndexProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\EmissionCalculation;
use App\Models\Project;
use App\Services\ProjectRecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function index(IndexProjectRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $projects = Project::query()
            ->approved()
            ->when(
                $validated['category'] ?? null,
                fn ($query, $category) => $query->where('category', $category),
            )
            ->when(
                $validated['search'] ?? null,
                fn ($query, $search) => $query->where(function ($nested) use ($search) {
                    $nested
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('location', 'like', "%{$search}%")
                        ->orWhere('company_name', 'like', "%{$search}%");
                }),
            )
            ->latest()
            ->orderByDesc('id')
            ->get();

        return response()->json(
            ProjectResource::collection($projects)->resolve(),
        );
    }

    public function show(Project $project): JsonResponse
    {
        abort_unless($project->verification_status === 'approved', 404);

        return response()->json(
            ProjectResource::make($project)->resolve(),
        );
    }

    public function recommendations(Request $request, ProjectRecommendationService $recommendationService): JsonResponse
    {
        $user = $request->user();
        $emission = EmissionCalculation::query()
            ->where('user_id', $user->id)
            ->latest()
            ->first();

        $recommendations = $recommendationService->recommend($user, $emission, 3);

        return response()->json(
            ProjectResource::collection($recommendations)->resolve()
        );
    }
}
