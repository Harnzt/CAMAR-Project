<?php

use App\Models\EmissionCalculation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function createCatalogTestProject(array $attributes = []): Project
{
    return Project::create(array_merge([
        'name' => 'Proyek Hutan Uji',
        'company_name' => 'PT Hutan Uji',
        'category' => 'Forestry & Nature-Based',
        'location' => 'Kalimantan Tengah',
        'country' => 'Indonesia',
        'duration_months' => 24,
        'price_per_ton' => 150000,
        'stock_available' => 50,
        'eligible_supply' => 50,
        'co2_per_year' => 500,
        'description' => 'Proyek hutan uji untuk katalog.',
        'verification_status' => 'approved',
    ], $attributes));
}

function createCatalogTestBuyer(string $email = 'buyer-catalog@example.test'): User
{
    return User::create([
        'name' => 'Buyer Katalog',
        'email' => $email,
        'password' => 'password',
        'role' => 'buyer',
        'account_category' => 'personal',
        'status' => 'verified',
    ]);
}

function createCatalogTestAdmin(): User
{
    return User::create([
        'name' => 'Admin Katalog',
        'email' => 'admin-catalog@example.test',
        'password' => 'password',
        'role' => 'admin',
        'account_category' => 'personal',
        'status' => 'verified',
    ]);
}

function catalogProjectPayload(array $attributes = []): array
{
    return array_merge([
        'name' => 'Proyek Baru Katalog',
        'company_name' => 'PT Baru Katalog',
        'category' => 'Renewable Energy',
        'location' => 'Jawa Barat',
        'duration_months' => 12,
        'price_per_ton' => 100000,
        'stock_available' => 25,
        'description' => 'Deskripsi proyek baru.',
    ], $attributes);
}

test('project catalog lists the eligible dataset and hides ineligible projects', function () {
    $match = createCatalogTestProject([
        'name' => 'Mangrove Banyuwangi',
        'location' => 'Banyuwangi',
        'category' => 'Blue Carbon',
    ]);

    // Proyek gaya dataset: tanpa stok marketplace, hanya harga terbuka USD
    $dataset = createCatalogTestProject([
        'name' => 'Proyek Dataset USD',
        'location' => 'Banyuwangi',
        'country' => 'Peru',
        'category' => 'Household & Community',
        'project_code' => 'CAT-GS001',
        'standard' => 'Gold Standard',
        'price_per_ton' => null,
        'price_per_ton_usd' => 12,
        'stock_available' => 0,
        'eligible_supply' => 900,
        'vintage_year' => 2021,
    ]);

    $noSupply = createCatalogTestProject([
        'name' => 'Mangrove Habis',
        'location' => 'Banyuwangi',
        'eligible_supply' => 0,
    ]);

    $pending = createCatalogTestProject([
        'name' => 'Mangrove Pending',
        'location' => 'Banyuwangi',
        'verification_status' => 'pending',
    ]);

    $otherLocation = createCatalogTestProject([
        'name' => 'Proyek Sumatra',
        'location' => 'Sumatra',
    ]);

    $this->get(route('projects.index', ['search' => 'Banyuwangi']))
        ->assertOk()
        ->assertSee($match->name)
        ->assertSee($dataset->name)
        ->assertSee('harga terbuka', false)
        ->assertDontSee($noSupply->name)
        ->assertDontSee($pending->name)
        ->assertDontSee($otherLocation->name);
});

test('project catalog sorts by open USD price and leaves null prices last', function () {
    $cheap = createCatalogTestProject([
        'name' => 'Proyek USD Murah',
        'price_per_ton' => null,
        'price_per_ton_usd' => 10,
    ]);
    $expensive = createCatalogTestProject([
        'name' => 'Proyek USD Mahal',
        'price_per_ton' => null,
        'price_per_ton_usd' => 50,
    ]);
    $idrOnly = createCatalogTestProject(['name' => 'Proyek IDR Saja']);

    $this->get(route('projects.index', ['sort' => 'price-low']))
        ->assertOk()
        ->assertSeeInOrder([$cheap->name, $expensive->name, $idrOnly->name]);

    $this->get(route('projects.index', ['sort' => 'price-high']))
        ->assertOk()
        ->assertSeeInOrder([$expensive->name, $cheap->name, $idrOnly->name]);
});

test('project catalog newest sort uses creation date', function () {
    $old = createCatalogTestProject(['name' => 'Proyek Lama Katalog']);
    $old->forceFill(['created_at' => now()->subDay()])->saveQuietly();
    $new = createCatalogTestProject(['name' => 'Proyek Baru Katalog']);

    $this->get(route('projects.index', ['sort' => 'newest']))
        ->assertOk()
        ->assertSeeInOrder([$new->name, $old->name]);
});

test('guest catalog links to public detail without project images', function () {
    $project = createCatalogTestProject(['name' => 'Proyek Tanpa Gambar', 'image' => null]);

    $this->get(route('projects.index'))
        ->assertOk()
        ->assertSee(route('projects.show', $project->id), false)
        ->assertDontSee('images/placeholder-project.jpg', false)
        ->assertDontSee('project-image', false)
        ->assertDontSee('project-card__image', false);

    $this->get(route('projects.show', $project->id))
        ->assertOk()
        ->assertSee($project->name)
        ->assertDontSee('images/placeholder-project.jpg', false)
        ->assertDontSee('project-gallery', false);
});

test('project detail disables purchase controls when stock is empty', function () {
    $buyer = createCatalogTestBuyer();
    $project = createCatalogTestProject(['stock_available' => 0]);

    $this->actingAs($buyer)
        ->get(route('projects.show', $project->id))
        ->assertOk()
        ->assertSee('Stok kredit proyek ini sedang habis')
        ->assertDontSee('id="btnBuyNowInstant"', false)
        ->assertDontSee('id="addToCartBtn"', false);
});

test('buyer sees a registry info notice instead of a stock message on dataset projects', function () {
    $buyer = createCatalogTestBuyer();
    $dataset = createCatalogTestProject([
        'name' => 'Proyek Dataset Info',
        'project_code' => 'CAT-GS002',
        'price_per_ton' => null,
        'price_per_ton_usd' => 9,
        'stock_available' => 0,
        'eligible_supply' => 1500,
    ]);

    $this->actingAs($buyer)
        ->get(route('projects.show', $dataset->id))
        ->assertOk()
        ->assertSee('Proyek ini berasal dari dataset registry')
        ->assertSee('belum tersedia')
        ->assertDontSee('Stok kredit proyek ini sedang habis')
        ->assertDontSee('id="btnBuyNowInstant"', false)
        ->assertDontSee('id="addToCartBtn"', false);
});

test('buyer sees personalized SAW recommendations with criteria labels', function () {
    $buyer = createCatalogTestBuyer();
    EmissionCalculation::create([
        'user_id' => $buyer->id,
        'scope1_kg' => 100,
        'scope2_kg' => 50,
        'scope3_kg' => 25,
        'total_kg' => 175,
        'total_ton' => 0.175,
        'estimated_cost' => 26250,
        'price_per_ton' => 150000,
    ]);
    createCatalogTestProject([
        'name' => 'Proyek Rekomendasi Katalog',
        'eligible_supply' => 50,
        'country' => 'Indonesia',
        'location' => 'Jawa Barat, Indonesia',
    ]);

    $this->actingAs($buyer)
        ->get(route('projects.index'))
        ->assertOk()
        ->assertSee('Rekomendasi Proyek untuk Anda')
        ->assertSee('Kualitas & Sertifikasi')
        ->assertSee('Kesesuaian Lokasi')
        ->assertSee('Preferensi Kriteria (skala 1–5)')
        ->assertSee('Proyek Rekomendasi Katalog')
        ->assertDontSee('/35')
        ->assertDontSee('Anggaran ');
});

test('admin project form only accepts canonical categories', function () {
    $admin = createCatalogTestAdmin();

    $this->actingAs($admin)
        ->get(route('admin.projects.create'))
        ->assertOk()
        ->assertSee('Household &amp; Community', false)
        ->assertSee('Renewable Energy')
        ->assertSee('Forestry &amp; Land Use', false);

    $this->actingAs($admin)
        ->post(route('admin.projects.store'), catalogProjectPayload(['category' => 'Kategori Bebas']))
        ->assertSessionHasErrors('category');

    $this->actingAs($admin)
        ->post(route('admin.projects.store'), catalogProjectPayload(['category' => 'Renewable Energy', 'name' => 'Proyek Kategori Kanonik']))
        ->assertRedirect(route('admin.projects.index'));

    expect(Project::query()->where('name', 'Proyek Kategori Kanonik')->value('category'))
        ->toBe('Renewable Energy');
});

test('admin replaces and deletes project images from disk', function () {
    $admin = createCatalogTestAdmin();
    $oldFileName = 'catalog-test-old-'.Str::random(10).'.jpg';
    $oldFilePath = public_path('images/'.$oldFileName);
    file_put_contents($oldFilePath, 'old-image');

    $project = createCatalogTestProject([
        'name' => 'Proyek Gambar Katalog',
        'image' => $oldFileName,
    ]);

    $temporaryPath = tempnam(sys_get_temp_dir(), 'camar-catalog-').'.png';
    file_put_contents($temporaryPath, base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
    ));
    $upload = new UploadedFile($temporaryPath, 'new-project.png', 'image/png', null, true);

    $this->actingAs($admin)
        ->put(route('admin.projects.manage.update', $project), catalogProjectPayload([
            'name' => 'Proyek Gambar Katalog',
            'image' => $upload,
        ]))
        ->assertRedirect(route('admin.projects.index'));

    expect(file_exists($oldFilePath))->toBeFalse();

    $project->refresh();
    $newFilePath = public_path('images/'.$project->image);

    expect($project->image)->not->toBe($oldFileName)
        ->and(file_exists($newFilePath))->toBeTrue();

    $this->actingAs($admin)
        ->delete(route('admin.projects.destroy', $project))
        ->assertRedirect(route('admin.projects.index'));

    expect(file_exists($newFilePath))->toBeFalse();
    @unlink($temporaryPath);
});
