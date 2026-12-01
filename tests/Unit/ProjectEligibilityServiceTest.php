<?php

use App\Models\Project;
use App\Services\ProjectEligibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function eligibilityTestProject(array $attributes = []): Project
{
    return Project::create(array_merge([
        'name' => 'Proyek Uji Eligibility',
        'company_name' => 'PT Uji Eligibility',
        'category' => 'Household & Community',
        'country' => 'India',
        'location' => 'India',
        'verification_status' => 'approved',
        'eligible_supply' => 100,
        'price_per_ton_usd' => 12,
        'project_code' => 'ELG-'.Str::upper(Str::random(8)),
    ], $attributes));
}

test('active projects with supply and required attributes are eligible', function () {
    $project = eligibilityTestProject();

    $result = app(ProjectEligibilityService::class)->prepare(collect([$project]));

    expect($result['eligible'])->toHaveCount(1)
        ->and($result['report']['excluded_count'])->toBe(0);
});

test('R1 excludes projects with inactive registry status', function (string $status) {
    $project = eligibilityTestProject(['registry_status' => $status]);

    $result = app(ProjectEligibilityService::class)->prepare(collect([$project]));

    expect($result['eligible'])->toBeEmpty()
        ->and($result['report']['excluded'][0]['reasons'][0])->toContain('R1');
})->with([
    'withdrawn' => 'Withdrawn',
    'terminated' => 'Terminated',
    'canceled' => 'Canceled: Registered',
    'rejected' => 'Rejected by Administrator',
    'on hold' => 'On Hold - see notification letter',
]);

test('R1 keeps projects without registry status (legacy) and active statuses', function (?string $status) {
    $project = eligibilityTestProject(['registry_status' => $status]);

    $result = app(ProjectEligibilityService::class)->prepare(collect([$project]));

    expect($result['eligible'])->toHaveCount(1);
})->with([
    'legacy null' => null,
    'gold certified' => 'Gold Standard Certified Project',
    'vcs issued' => 'Issued',
]);

test('R2 excludes projects without eligible supply', function (mixed $supply) {
    $project = eligibilityTestProject(['eligible_supply' => $supply]);

    $result = app(ProjectEligibilityService::class)->prepare(collect([$project]));

    expect($result['eligible'])->toBeEmpty()
        ->and($result['report']['excluded'][0]['reasons'][0])->toContain('R2');
})->with([
    'null supply' => null,
    'zero supply' => 0,
    'negative supply' => -50,
]);

test('R3 excludes projects missing required attributes', function () {
    // name & category NOT NULL di skema; kasus kosong diuji dengan model
    // in-memory (service hanya membaca atribut, tanpa query).
    $nameless = new Project(['category' => 'Agriculture', 'country' => 'India', 'eligible_supply' => 100]);
    $categoryless = new Project(['name' => 'Tanpa Kategori', 'country' => 'India', 'eligible_supply' => 100]);
    $countryless = new Project(['name' => 'Tanpa Negara', 'category' => 'Agriculture', 'eligible_supply' => 100]);

    $result = app(ProjectEligibilityService::class)->prepare(collect([$nameless, $categoryless, $countryless]));

    expect($result['eligible'])->toBeEmpty()
        ->and($result['report']['excluded_count'])->toBe(3)
        ->and(collect($result['report']['excluded'])->every(
            fn (array $item) => str_contains($item['reasons'][0], 'R3')
        ))->toBeTrue();
});

test('missing optional data (price, certifications) does not exclude a project', function () {
    $project = eligibilityTestProject([
        'price_per_ton_usd' => null,
        'certifications' => null,
        'methodology' => null,
    ]);

    $result = app(ProjectEligibilityService::class)->prepare(collect([$project]));

    expect($result['eligible'])->toHaveCount(1);
});

test('multiple violations are all reported per project', function () {
    $project = new Project([
        'category' => 'Agriculture',
        'country' => 'India',
        'registry_status' => 'Withdrawn',
        'eligible_supply' => 0,
        'name' => null,
    ]);

    $result = app(ProjectEligibilityService::class)->prepare(collect([$project]));

    expect($result['report']['excluded'][0]['reasons'])->toHaveCount(3);
});
