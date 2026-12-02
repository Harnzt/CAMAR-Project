<?php

use App\Models\Project;
use App\Models\User;
use App\Models\UserProjectPreference;
use App\Services\SawRecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function sawTestProject(array $attributes = []): Project
{
    return Project::create(array_merge([
        'name' => 'Proyek Uji SAW',
        'company_name' => 'PT Uji SAW',
        'category' => 'IDTBS-RE',
        'location' => 'Jawa Barat',
        'price_per_ton' => 100000,
        'vintage_year' => 2020,
        'verification_status' => 'approved',
        'project_code' => 'SAW-'.Str::upper(Str::random(8)),
    ], $attributes));
}

function sawTestBuyer(?array $importance = null, array $attributes = []): User
{
    $user = User::factory()->create(array_merge([
        'role' => 'buyer',
        'account_category' => 'personal',
        'status' => 'verified',
    ], $attributes));

    if ($importance !== null) {
        UserProjectPreference::create([
            'user_id' => $user->id,
            'importance' => $importance,
        ]);
    }

    return $user;
}

function sawService(): SawRecommendationService
{
    return app(SawRecommendationService::class);
}

test('cost criterion is normalized as min over price', function () {
    $cheap = sawTestProject(['price_per_ton' => 100000, 'vintage_year' => 2020]);
    $expensive = sawTestProject(['price_per_ton' => 200000, 'vintage_year' => 2020]);

    $result = sawService()->scoreProjects(collect([$cheap, $expensive]), ['price' => 1, 'vintage' => 0], 2026);

    expect($result->first()->id)->toBe($cheap->id)
        ->and((float) $result->first()->saw_score)->toEqualWithDelta(1.0, 1e-9)
        ->and((float) $result->last()->saw_score)->toEqualWithDelta(0.5, 1e-9)
        ->and($result->pluck('saw_rank')->all())->toBe([1, 2]);
});

test('benefit criterion is normalized as age over max age', function () {
    // Umur = tahun - vintage + 1; dengan tahun 2026: 2016 -> 11, 2023 -> 4.
    $old = sawTestProject(['name' => 'Lama', 'price_per_ton' => 100000, 'vintage_year' => 2016]);
    $new = sawTestProject(['name' => 'Baru', 'price_per_ton' => 100000, 'vintage_year' => 2023]);

    $result = sawService()->scoreProjects(collect([$old, $new]), ['price' => 0, 'vintage' => 1], 2026);

    expect($result->first()->id)->toBe($old->id)
        ->and((float) $result->firstWhere('id', $old->id)->saw_score)->toEqualWithDelta(1.0, 1e-9)
        ->and((float) $result->firstWhere('id', $new->id)->saw_score)->toEqualWithDelta(4 / 11, 1e-9);
});

test('identical price values give every candidate full price score', function () {
    $first = sawTestProject(['price_per_ton' => 100000, 'vintage_year' => 2020]);
    $second = sawTestProject(['price_per_ton' => 100000, 'vintage_year' => 2020]);

    $result = sawService()->scoreProjects(collect([$first, $second]), ['price' => 1, 'vintage' => 0], 2026);

    expect($result->first()->saw_score)->toEqualWithDelta(1.0, 1e-9)
        ->and($result->last()->saw_score)->toEqualWithDelta(1.0, 1e-9);
});

test('a missing price contributes nothing but never excludes the project', function () {
    $priced = sawTestProject(['price_per_ton' => 100000, 'vintage_year' => 2020]);
    $noPrice = sawTestProject(['price_per_ton' => null, 'vintage_year' => 2020]);

    $result = sawService()->scoreProjects(collect([$priced, $noPrice]), ['price' => 1, 'vintage' => 0], 2026);

    expect($result)->toHaveCount(2)
        ->and($result->first()->id)->toBe($priced->id)
        ->and((float) $result->firstWhere('id', $noPrice->id)->saw_score)->toEqualWithDelta(0.0, 1e-9);
});

test('a column entirely null gives zero contribution for all candidates', function () {
    $first = sawTestProject(['price_per_ton' => null, 'vintage_year' => 2020]);
    $second = sawTestProject(['price_per_ton' => null, 'vintage_year' => 2020]);

    $result = sawService()->scoreProjects(collect([$first, $second]), ['price' => 1, 'vintage' => 0], 2026);

    expect($result->every(fn (Project $p) => (float) $p->saw_score === 0.0))->toBeTrue();
});

test('an empty set yields an empty ranking', function () {
    $result = sawService()->scoreProjects(collect(), ['price' => 1, 'vintage' => 0], 2026);

    expect($result)->toBeEmpty();
});

test('weightsForImportance converts binary flags to normalized weights', function () {
    $service = sawService();

    expect($service->weightsForImportance(null))
        ->toEqual(['price' => 0.5, 'vintage' => 0.5])
        ->and($service->weightsForImportance([]))
        ->toEqual(['price' => 0.5, 'vintage' => 0.5]);

    $priceOnly = $service->weightsForImportance(['price' => 1, 'vintage' => 0]);
    $vintageOnly = $service->weightsForImportance(['price' => 0, 'vintage' => 1]);
    $both = $service->weightsForImportance(['price' => 1, 'vintage' => 1]);

    expect($priceOnly)->toEqual(['price' => 1.0, 'vintage' => 0.0])
        ->and($vintageOnly)->toEqual(['price' => 0.0, 'vintage' => 1.0])
        ->and($both)->toEqual(['price' => 0.5, 'vintage' => 0.5])
        ->and(array_sum($both))->toEqualWithDelta(1.0, 1e-9);
});

test('weightsForImportance coerces non-binary values to 0 or 1', function () {
    $service = sawService();

    // String / angka >1 dianggap aktif (1), 0 dianggap tidak dipilih.
    expect($service->weightsForImportance(['price' => '1', 'vintage' => 0]))
        ->toEqual(['price' => 1.0, 'vintage' => 0.0])
        ->and($service->weightsForImportance(['price' => 2, 'vintage' => 3]))
        ->toEqual(['price' => 0.5, 'vintage' => 0.5]);
});

test('personalization: price-focused and vintage-focused buyers rank differently', function () {
    // Murah tapi vintage baru vs mahal tapi vintage lama.
    $cheapNew = sawTestProject(['name' => 'Murah Baru', 'price_per_ton' => 78000, 'vintage_year' => 2023]);
    $expensiveOld = sawTestProject(['name' => 'Mahal Lama', 'price_per_ton' => 120000, 'vintage_year' => 2016]);

    $candidates = collect([$cheapNew, $expensiveOld]);
    $priceHawk = sawTestBuyer(['price' => 1, 'vintage' => 0]);
    $vintageHawk = sawTestBuyer(['price' => 0, 'vintage' => 1]);

    $rankedByPrice = sawService()->scoreProjects($candidates, sawService()->weightsForUser($priceHawk), 2026);
    $rankedByVintage = sawService()->scoreProjects($candidates, sawService()->weightsForUser($vintageHawk), 2026);

    expect($rankedByPrice->first()->id)->toBe($cheapNew->id)
        ->and($rankedByVintage->first()->id)->toBe($expensiveOld->id);
});

test('scoreProject scores a project against the full approved set', function () {
    $a = sawTestProject(['project_code' => 'AA-1', 'price_per_ton' => 100000, 'vintage_year' => 2016]);
    $b = sawTestProject(['project_code' => 'BB-2', 'price_per_ton' => 200000, 'vintage_year' => 2023]);
    $user = sawTestBuyer(['price' => 1, 'vintage' => 0]);

    $scored = sawService()->scoreProject($a, $user);

    expect($scored->getAttribute('saw_rank'))->toBe(1)
        ->and((float) $scored->getAttribute('saw_score'))->toEqualWithDelta(1.0, 1e-9)
        ->and($scored->getAttribute('estimated_total_cost'))->toBeNull();
});

test('ties are broken deterministically by project code', function () {
    $alpha = sawTestProject(['project_code' => 'AA-1', 'price_per_ton' => 100000, 'vintage_year' => 2020]);
    $beta = sawTestProject(['project_code' => 'BB-2', 'price_per_ton' => 100000, 'vintage_year' => 2020]);

    $result = sawService()->scoreProjects(collect([$beta, $alpha]), ['price' => 1, 'vintage' => 0], 2026);

    expect($result->first()->project_code)->toBe('AA-1')
        ->and($result->last()->project_code)->toBe('BB-2');
});

test('estimateTotalCost multiplies emission by price and guards invalid input', function () {
    $service = sawService();

    expect($service->estimateTotalCost(1.5, 100000.0))->toBe(150000.0)
        ->and($service->estimateTotalCost(0, 100000.0))->toBeNull()
        ->and($service->estimateTotalCost(1.5, null))->toBeNull();
});

test('projectAge returns years since vintage or null when unavailable', function () {
    $service = sawService();

    expect($service->projectAge(2020, 2026))->toBe(7)
        ->and($service->projectAge(2026, 2026))->toBe(1)
        ->and($service->projectAge(null, 2026))->toBeNull()
        ->and($service->projectAge(0, 2026))->toBeNull()
        ->and($service->projectAge(2030, 2026))->toBeNull();
});
