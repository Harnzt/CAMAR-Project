<?php

namespace App\Http\Controllers;

use App\Models\EmissionCalculation;
use App\Models\Project;
use App\Services\ProjectRecommendationService;
use Illuminate\Support\Facades\Auth;

class LandingController extends Controller
{
    public function __construct(private readonly ProjectRecommendationService $recommendationService) {}

    public function index()
    {
        $user = Auth::user();
        $project = Project::approved()->latest()->paginate(9);
        $lastTransaction = $user?->isBuyer() ? $user->orders()->latest()->first() : null;

        // "Smart Matching" untuk buyer: 6 proyek teratas dari ranking SAW global.
        $recommendedProjects = collect();
        if ($user?->isBuyer()) {
            $emission = EmissionCalculation::where('user_id', $user->id)->latest()->first();
            $recommendedProjects = $this->recommendationService->recommend($user, $emission, 6);
        }
        $greetingName = $user?->company_name ?: ($user ? explode(' ', $user->name)[0] : '');
        $treeEquivalent = 0;
        $totalOffsetKg = 0;
        $offsetPercentage = 0;
        $totalOffsetTon = 0;

        return view('main_page.landing.landing', compact(
            'project',
            'lastTransaction',
            'recommendedProjects',
            'greetingName',
            'treeEquivalent',
            'totalOffsetTon',
            'totalOffsetKg',
            'offsetPercentage',
            'user',
        ));
    }

    public function Education()
    {
        return view('main_page.edukasi.edukasi');
    }

    public function AboutUs()
    {
        return view('main_page.tentang.tentang');
    }
}
