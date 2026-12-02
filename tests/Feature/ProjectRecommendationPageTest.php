<?php

use App\Models\EmissionCalculation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function pageTestBuyer(string $email = 'page-buyer@example.test'): User
{
    return User::factory()->create([
        'email' => $email,
        'role' => 'buyer',
        'account_category' => 'personal',
        'status' => 'verified',
    ]);
}

function pageTestProject(array $attributes = []): Project
{
    return Project::create(array_merge([
        'name' => 'Proyek Uji Halaman',
        'company_name' => 'PT Uji Halaman',
        'category' => 'IDTBS-RE',
        'location' => 'Jawa Barat',
        'price_per_ton' => 100000,
        'vintage_year' => 2020,
        'description' => 'Deskripsi proyek uji halaman.',
        'verification_status' => 'approved',
        'project_code' => 'PGH-'.Str::upper(Str::random(8)),
    ], $attributes));
}

function pageTestEmission(User $buyer): EmissionCalculation
{
    return EmissionCalculation::create([
        'user_id' => $buyer->id,
        'scope1_kg' => 100,
        'scope2_kg' => 50,
        'scope3_kg' => 25,
        'total_kg' => 175,
        'total_ton' => 0.175,
        'estimated_cost' => 26250,
        'price_per_ton' => 150000,
    ]);
}

test('recommendation page shows ranked projects with SAW score and metadata', function () {
    $buyer = pageTestBuyer();
    pageTestEmission($buyer);

    pageTestProject(['name' => 'Proyek Alpha', 'project_code' => 'REC-ALPHA', 'price_per_ton' => 100000]);
    pageTestProject(['name' => 'Proyek Beta', 'project_code' => 'REC-BETA', 'price_per_ton' => 90000]);

    $this->actingAs($buyer)
        ->get(route('projects.index'))
        ->assertOk()
        ->assertSee('Rekomendasi Proyek untuk Anda')
        ->assertSee('Proyek Alpha')
        ->assertSee('Proyek Beta')
        ->assertSee('ID: REC-ALPHA', false)
        ->assertSee('SAW')
        ->assertViewHas('recommendedProjects', function ($projects) {
            return $projects->count() === 2 && $projects->first()->saw_rank === 1;
        });
});

test('recommendation panel caps results at the default limit', function () {
    $buyer = pageTestBuyer();
    pageTestEmission($buyer);

    foreach (range(1, 8) as $i) {
        pageTestProject([
            'name' => "Proyek {$i}",
            'project_code' => 'REC-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
            'price_per_ton' => 100000 + $i,
        ]);
    }

    $this->actingAs($buyer)
        ->get(route('projects.index'))
        ->assertOk()
        ->assertViewHas('recommendedProjects', fn ($projects) => $projects->count() === 6);
});

test('recommendation panel respects the single kelompok filter', function () {
    $buyer = pageTestBuyer();
    pageTestEmission($buyer);

    pageTestProject(['name' => 'Proyek RE', 'category' => 'IDTBS-RE', 'price_per_ton' => 100000]);
    pageTestProject(['name' => 'Proyek IDTBS', 'category' => 'IDTBS', 'price_per_ton' => 90000]);

    $this->actingAs($buyer)
        ->get(route('projects.index', ['category' => 'IDTBS']))
        ->assertOk()
        ->assertViewHas('recommendedProjects', function ($projects) {
            return $projects->count() === 1 && $projects->first()->category === 'IDTBS';
        });
});

test('recommendation page renders without any project images', function () {
    $buyer = pageTestBuyer();
    pageTestEmission($buyer);
    pageTestProject(['name' => 'Proyek Tanpa Gambar', 'image' => 'proyek1.jpg']);

    $index = $this->actingAs($buyer)->get(route('projects.index'))->getContent();
    $detail = $this->actingAs($buyer)
        ->get(route('projects.show', Project::first()->id))
        ->getContent();

    foreach ([$index, $detail] as $html) {
        expect($html)->not->toContain('placeholder-project.jpg')
            ->not->toContain('project-card__image')
            ->not->toContain('project-gallery')
            ->not->toContain('heroImg')
            ->and(preg_match_all('/<img[^>]*src="[^"]*(proyek|placeholder)[^"]*"/i', $html))->toBe(0);
    }
});

test('guest sees call to action instead of the personalized panel', function () {
    pageTestProject(['name' => 'Proyek Uji Tamu']);

    $this->get(route('projects.index'))
        ->assertOk()
        ->assertSee('Rekomendasi Proyek untuk Anda')
        ->assertDontSee('Preferensi Rekomendasi')
        ->assertSee('sebagai buyer untuk melihat rekomendasi')
        ->assertSee('Proyek Uji Tamu');
});

test('buyer sees the SAW context panel on the detail page of an approved project', function () {
    $buyer = pageTestBuyer();
    $project = pageTestProject(['name' => 'Proyek Detail SAW']);

    $this->actingAs($buyer)
        ->get(route('projects.show', $project->id))
        ->assertOk()
        ->assertSee('Posisi Proyek Ini untuk Anda')
        ->assertSee('Skor SAW')
        ->assertSee('Peringkat #1');
});

test('guest detail page hides the personalized SAW panel', function () {
    $project = pageTestProject(['name' => 'Proyek Tamu Detail']);

    $this->get(route('projects.show', $project->id))
        ->assertOk()
        ->assertDontSee('Posisi Proyek Ini untuk Anda');
});

test('project detail shows IDR price and vintage', function () {
    $buyer = pageTestBuyer();
    $project = pageTestProject([
        'name' => 'Proyek Detail Harga',
        'price_per_ton' => 120000,
        'vintage_year' => 2016,
    ]);

    $this->actingAs($buyer)
        ->get(route('projects.show', $project->id))
        ->assertOk()
        ->assertSee('Rp 120.000')
        ->assertSee('Vintage')
        ->assertSee('2016');
});
