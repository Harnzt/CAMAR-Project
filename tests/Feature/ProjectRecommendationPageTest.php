<?php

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
        'category' => 'Household & Community',
        'country' => 'Peru',
        'location' => 'Peru',
        'standard' => 'Gold Standard',
        'registry' => 'GOLD',
        'registry_status' => 'Gold Standard Certified Project',
        'verification_status' => 'approved',
        'eligible_supply' => 500,
        'price_per_ton_usd' => 10,
        'project_code' => 'PGH-'.Str::upper(Str::random(8)),
    ], $attributes));
}

test('recommendation page shows top five per category with all card fields', function () {
    $buyer = pageTestBuyer();

    foreach (range(1, 7) as $i) {
        pageTestProject([
            'name' => "Proyek Angin Nomor {$i}",
            'category' => 'Renewable Energy',
            'price_per_ton_usd' => 9 + $i,
            'project_code' => 'PGH-WIN-'.$i,
        ]);
    }
    pageTestProject([
        'name' => 'Proyek Komunitas Air',
        'category' => 'Household & Community',
        'project_code' => 'PGH-WTR-1',
    ]);

    $this->actingAs($buyer)
        ->get(route('projects.index', ['category' => 'Renewable Energy']))
        ->assertOk()
        ->assertSee('Rekomendasi Proyek untuk Anda')
        ->assertSee('Proyek Angin Nomor 1')
        ->assertSee('ID: PGH-WIN-1', false)
        ->assertSee('Kategori: Renewable Energy')
        ->assertSee('Negara: Peru')
        ->assertSee('Standar: Gold Standard')
        ->assertSee('Supply:')
        ->assertSee('SAW 0,')
        ->assertSee('#1')
        // Maksimal 5 per kategori + filter kategori dicek pada data view:
        // katalog di bawah rekomendasi memang menampilkan proyek eligible
        // lain (termasuk Angin 6-7 dan proyek air), jadi tidak bisa
        // mengandalkan assertDontSee di seluruh halaman.
        ->assertViewHas('recommendedProjects', function ($projects) {
            $names = $projects->pluck('name');

            return $names->contains('Proyek Angin Nomor 1')
                && ! $names->contains('Proyek Angin Nomor 6')
                && ! $names->contains('Proyek Angin Nomor 7')
                && ! $names->contains('Proyek Komunitas Air');
        });
});

test('recommendation page renders without any project images', function () {
    $buyer = pageTestBuyer();
    pageTestProject([
        'name' => 'Proyek Tanpa Gambar Halaman',
        'image' => 'proyek1.jpg',
        'stock_available' => 50,
        'price_per_ton' => 150000,
    ]);

    $index = $this->actingAs($buyer)->get(route('projects.index'))->getContent();
    $detail = $this->actingAs($buyer)
        ->get(route('projects.show', Project::first()->id))
        ->getContent();

    foreach ([$index, $detail] as $html) {
        // Tidak ada tag <img> yang mereferensikan gambar proyek/placeholder
        expect($html)->not->toContain('placeholder-project.jpg')
            ->not->toContain('project-card__image')
            ->not->toContain('project-gallery')
            ->not->toContain('heroImg')
            ->and(preg_match_all('/<img[^>]*src="[^"]*(proyek|placeholder)[^"]*"/i', $html))->toBe(0);
    }
});

test('guest sees call to action instead of the personalized panel', function () {
    pageTestProject([
        'name' => 'Proyek Uji Tamu',
        'stock_available' => 50,
        'price_per_ton' => 150000,
    ]);

    $this->get(route('projects.index'))
        ->assertOk()
        ->assertSee('Rekomendasi Proyek untuk Anda')
        ->assertDontSee('Preferensi Kriteria (skala 1–5)')
        ->assertSee('sebagai buyer untuk melihat rekomendasi')
        ->assertSee('Proyek Uji Tamu');
});

test('project detail shows the SAW context panel for an eligible buyer project', function () {
    $buyer = pageTestBuyer();
    $project = pageTestProject(['name' => 'Proyek Detail SAW']);

    $this->actingAs($buyer)
        ->get(route('projects.show', $project->id))
        ->assertOk()
        ->assertSee('Posisi Proyek Ini untuk Anda')
        ->assertSee('Skor SAW')
        ->assertSee('Peringkat #1');
});

test('project detail hides the SAW context panel for non-eligible projects', function () {
    $buyer = pageTestBuyer();
    $project = pageTestProject(['name' => 'Proyek Detail Habis', 'eligible_supply' => 0]);

    $this->actingAs($buyer)
        ->get(route('projects.show', $project->id))
        ->assertOk()
        ->assertDontSee('Posisi Proyek Ini untuk Anda');
});

test('imported dataset style projects show their open USD price on the detail page', function () {
    $buyer = pageTestBuyer();
    $project = pageTestProject([
        'name' => 'Proyek Harga USD',
        'price_per_ton' => null,
        'price_per_ton_usd' => 12.5,
        'price_source' => 'Gold Standard Marketplace',
        'stock_available' => 0,
    ]);

    $this->actingAs($buyer)
        ->get(route('projects.show', $project->id))
        ->assertOk()
        ->assertSee('Harga Terbuka per Ton')
        ->assertSee('Gold Standard Marketplace');
});
