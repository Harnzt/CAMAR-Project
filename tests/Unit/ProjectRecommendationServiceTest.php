<?php

use App\Models\EmissionCalculation;
use App\Models\Project;
use App\Models\User;
use App\Models\UserProjectPreference;
use App\Services\ProjectRecommendationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-01-01 00:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function facadeTestProject(array $attributes = []): Project
{
    return Project::create(array_merge([
        'name' => 'Proyek Uji Facade',
        'company_name' => 'PT Uji Facade',
        'category' => 'IDTBS-RE',
        'location' => 'Jawa Barat',
        'price_per_ton' => 100000,
        'vintage_year' => 2020,
        'verification_status' => 'approved',
        'project_code' => 'FAC-'.Str::upper(Str::random(8)),
    ], $attributes));
}

function facadeTestBuyer(?array $importance = null): User
{
    $user = User::factory()->create([
        'role' => 'buyer',
        'account_category' => 'personal',
        'status' => 'verified',
    ]);

    if ($importance !== null) {
        UserProjectPreference::create([
            'user_id' => $user->id,
            'importance' => $importance,
        ]);
    }

    return $user;
}

test('recommend returns SAW ranked approved projects with attributes attached', function () {
    $user = facadeTestBuyer();
    facadeTestProject(['name' => 'Proyek Pertama', 'category' => 'IDTBS-RE']);
    facadeTestProject(['name' => 'Proyek Kedua', 'category' => 'IDTBS']);
    facadeTestProject(['name' => 'Proyek Belum Disetujui', 'verification_status' => 'pending']);

    $result = app(ProjectRecommendationService::class)->recommend($user, null, 6);

    expect($result)->toHaveCount(2)
        ->and($result->every(fn (Project $p) => $p->getAttribute('saw_score') !== null
            && $p->getAttribute('saw_rank') !== null
            && $p->getAttribute('saw_reasons') !== null))->toBeTrue()
        ->and($result->pluck('saw_rank')->all())->toBe([1, 2]);
});

test('recommend applies the category constraint and caps at the limit', function () {
    $user = facadeTestBuyer();

    foreach (range(1, 8) as $i) {
        facadeTestProject([
            'name' => "Angin {$i}",
            'category' => 'IDTBS-RE',
            'price_per_ton' => 78000 + $i,
        ]);
    }
    facadeTestProject(['name' => 'Biogas', 'category' => 'IDTBS', 'price_per_ton' => 120000]);

    $service = app(ProjectRecommendationService::class);

    // Tanpa filter kelompok: semua 9 approved masuk, dipotong ke limit 6.
    $all = $service->recommend($user, null, 6);
    expect($all)->toHaveCount(6);

    // Tepat satu kelompok dipilih -> hanya kategori itu yang lolos.
    $filtered = $service->recommend($user, null, 6, null, categories: ['IDTBS']);
    expect($filtered)->toHaveCount(1)
        ->and($filtered->first()->name)->toBe('Biogas')
        ->and($filtered->first()->category)->toBe('IDTBS');

    // Lebih dari satu kelompok -> constraint dilewati, semua lolos.
    $multi = $service->recommend($user, null, 20, null, categories: ['IDTBS-RE', 'IDTBS']);
    expect($multi)->toHaveCount(9);
});

test('recommend limits total cost by emission and price', function () {
    $user = facadeTestBuyer(['price' => 1, 'vintage' => 0]);
    $project = facadeTestProject(['price_per_ton' => 100000, 'vintage_year' => 2020]);

    $emission = EmissionCalculation::create([
        'user_id' => $user->id,
        'total_kg' => 1500,
        'total_ton' => 1.5,
    ]);

    $result = app(ProjectRecommendationService::class)->recommend($user, $emission, 6);

    expect((float) $result->first()->getAttribute('estimated_total_cost'))->toBe(150000.0);
});

test('scoreProject ranks within the full approved set and leaves non-approved projects untouched', function () {
    $user = facadeTestBuyer();
    $approved = facadeTestProject(['name' => 'Proyek Approved']);
    $pending = facadeTestProject(['name' => 'Proyek Pending', 'verification_status' => 'pending']);

    $service = app(ProjectRecommendationService::class);

    $scored = $service->scoreProject($approved, $user);
    expect($scored->getAttribute('saw_rank'))->toBe(1);

    $untouched = $service->scoreProject($pending, $user);
    expect($untouched->getAttribute('saw_score'))->toBeNull();
});

test('weightsForUser is individual per user and sums to one', function () {
    $a = facadeTestBuyer(['price' => 1, 'vintage' => 0]);
    $b = facadeTestBuyer(['price' => 0, 'vintage' => 1]);
    $c = facadeTestBuyer();

    $service = app(ProjectRecommendationService::class);

    expect($service->weightsForUser($a))->toEqual(['price' => 1.0, 'vintage' => 0.0])
        ->and($service->weightsForUser($b))->toEqual(['price' => 0.0, 'vintage' => 1.0])
        ->and(array_sum($service->weightsForUser($c)))->toEqualWithDelta(1.0, 1e-9);
});

test('a category filter only narrows results without changing global SAW scores', function () {
    // A dan B: IDTBS-RE. C: IDTBS (termurah + terlama, jadi memengaruhi
    // normalisasi global). Filter hanya kategori A/B tidak boleh mengubah skor.
    $buyer = facadeTestBuyer(['price' => 1, 'vintage' => 1]);

    $a = facadeTestProject(['name' => 'Proyek A', 'category' => 'IDTBS-RE', 'price_per_ton' => 100000, 'vintage_year' => 2020]);
    $b = facadeTestProject(['name' => 'Proyek B', 'category' => 'IDTBS-RE', 'price_per_ton' => 90000, 'vintage_year' => 2020]);
    facadeTestProject(['name' => 'Proyek C', 'category' => 'IDTBS', 'price_per_ton' => 50000, 'vintage_year' => 2010]);

    $service = app(ProjectRecommendationService::class);
    $all = $service->recommend($buyer, null, 20);
    $filtered = $service->recommend($buyer, null, 20, null, ['IDTBS-RE']);

    // Hanya dua proyek IDTBS-RE yang tampil saat difilter.
    expect($filtered->pluck('id')->sort()->values()->all())
        ->toBe(collect([$a->id, $b->id])->sort()->values()->all());

    // Skor & peringkat global identik dengan hasil tanpa filter (C ikut
    // menghitung min harga / max umur global, tapi tidak mengubah skor A,B).
    foreach (['a' => $a, 'b' => $b] as $key => $project) {
        expect((float) $filtered->firstWhere('id', $project->id)->saw_score)
            ->toEqualWithDelta((float) $all->firstWhere('id', $project->id)->saw_score, 1e-9)
            ->and($filtered->firstWhere('id', $project->id)->saw_rank)
            ->toBe($all->firstWhere('id', $project->id)->saw_rank);
    }

    // C termurah + terlama -> menang rank global 1; A/B tidak pernah rank 1
    // walau di tampilan kategori IDTBS-RE A/B tampil sebagai "paling atas".
    $c = $all->firstWhere('category', 'IDTBS');
    expect($c->saw_rank)->toBe(1)
        ->and($filtered->first()->saw_rank)->not->toBe(1)
        ->and($filtered->pluck('saw_rank')->sort()->values()->all())
        ->toBe($all->filter(fn ($p) => $p->category === 'IDTBS-RE')->pluck('saw_rank')->sort()->values()->all());
});
