<?php

use App\Models\Project;
use App\Models\User;
use App\Models\UserProjectPreference;
use App\Services\ProjectRecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function facadeTestProject(array $attributes = []): Project
{
    return Project::create(array_merge([
        'name' => 'Proyek Uji Facade',
        'company_name' => 'PT Uji Facade',
        'category' => 'Household & Community',
        'country' => 'Peru',
        'location' => 'Peru',
        'standard' => 'Gold Standard',
        'registry' => 'GOLD',
        'registry_status' => 'Gold Standard Certified Project',
        'verification_status' => 'approved',
        'eligible_supply' => 1000,
        'price_per_ton_usd' => 10,
        'stock_available' => 0,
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

test('recommend returns SAW ranked eligible projects with attributes attached', function () {
    $user = facadeTestBuyer();
    facadeTestProject(['name' => 'Proyek Pertama']);
    facadeTestProject(['name' => 'Proyek Kedua']);
    facadeTestProject([
        'name' => 'Proyek Belum Disetujui',
        'verification_status' => 'pending',
    ]);
    facadeTestProject([
        'name' => 'Proyek Habis Supply',
        'eligible_supply' => 0,
    ]);

    $result = app(ProjectRecommendationService::class)->recommend($user, null, 5);

    expect($result)->toHaveCount(2)
        ->and($result->every(fn (Project $p) => $p->getAttribute('saw_score') !== null
            && $p->getAttribute('saw_rank') !== null
            && $p->getAttribute('saw_reasons') !== null))->toBeTrue()
        ->and($result->pluck('saw_rank')->all())->toBe([1, 2]);
});

test('recommend caps results at five per category and honors the category filter', function () {
    $user = facadeTestBuyer();

    foreach (range(1, 7) as $i) {
        facadeTestProject([
            'name' => "Angin {$i}",
            'category' => 'Renewable Energy',
            'price_per_ton_usd' => 9 + $i,
        ]);
    }
    facadeTestProject([
        'name' => 'Biomassa',
        'category' => 'Agriculture',
        'price_per_ton_usd' => 20, // termahal: di bobot setara tetap di luar top-5
    ]);

    $service = app(ProjectRecommendationService::class);

    $all = $service->recommend($user, null, 5);
    expect($all)->toHaveCount(5)
        ->and($all->every(fn (Project $p) => $p->category === 'Renewable Energy'))->toBeTrue();

    $agriculture = $service->recommend($user, null, 5, null, 'Agriculture');
    expect($agriculture)->toHaveCount(1)
        ->and($agriculture->first()->name)->toBe('Biomassa');
});

test('purchasable mode restricts recommendations to projects with stock and IDR price', function () {
    $user = facadeTestBuyer();
    $purchasable = facadeTestProject([
        'name' => 'Proyek Dapat Dibeli',
        'price_per_ton' => 150000,
        'stock_available' => 50,
    ]);
    facadeTestProject(['name' => 'Proyek Dataset Saja']);

    $result = app(ProjectRecommendationService::class)
        ->recommend($user, null, 5, null, null, true);

    expect($result)->toHaveCount(1)
        ->and($result->first()->id)->toBe($purchasable->id);
});

test('scoreProject ranks within the full eligible set and leaves non-eligible projects untouched', function () {
    $user = facadeTestBuyer();
    $eligible = facadeTestProject(['name' => 'Proyek Eligible']);
    $ineligible = facadeTestProject(['name' => 'Proyek Non Eligible', 'eligible_supply' => 0]);

    $service = app(ProjectRecommendationService::class);

    $scored = $service->scoreProject($eligible, $user);
    // satu-satunya eligible: standard/price/supply unik -> 1.0; quality &
    // location null (user tanpa alamat) -> netral 0.5; V = 0.2*(1+1+1+0.5+0.5)
    expect($scored->getAttribute('saw_score'))->toEqualWithDelta(0.8, 1e-9)
        ->and($scored->getAttribute('saw_rank'))->toBe(1);

    $untouched = $service->scoreProject($ineligible, $user);
    expect($untouched->getAttribute('saw_score'))->toBeNull();
});

test('weightsForUser is individual per user and sums to one', function () {
    $a = facadeTestBuyer(['quality' => 5, 'standard' => 1, 'price' => 1, 'location' => 1, 'supply' => 1]);
    $b = facadeTestBuyer();

    $service = app(ProjectRecommendationService::class);

    $weightsA = $service->weightsForUser($a);
    $weightsB = $service->weightsForUser($b);

    expect(array_sum($weightsA))->toEqualWithDelta(1.0, 1e-9)
        ->and(array_sum($weightsB))->toEqualWithDelta(1.0, 1e-9)
        ->and($weightsA['quality'])->toEqualWithDelta(5 / 9, 1e-9)
        ->and($weightsB['quality'])->toEqualWithDelta(0.2, 1e-9) // user B tanpa preferensi: bobot setara
        ->and($weightsA)->not->toEqual($weightsB);
});

test('prepare exposes the rule-based filtering report', function () {
    facadeTestProject(['name' => 'Layak']);
    facadeTestProject(['name' => 'Supply Nol', 'eligible_supply' => 0]);
    facadeTestProject(['name' => 'Status Mati', 'registry_status' => 'Withdrawn']);

    $report = app(ProjectRecommendationService::class)->prepare(null)['report'];

    expect($report['total'])->toBe(3)
        ->and($report['eligible'])->toBe(1)
        ->and($report['excluded_count'])->toBe(2)
        ->and(collect($report['excluded'])->pluck('name')->all())->toBe(['Supply Nol', 'Status Mati']);
});
