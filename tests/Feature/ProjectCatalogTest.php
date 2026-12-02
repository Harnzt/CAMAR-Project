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
        'name' => 'Proyek Uji Katalog',
        'company_name' => 'PT Uji Katalog',
        'category' => 'IDTBS-RE',
        'location' => 'Banyuwangi, Jawa Timur',
        'price_per_ton' => 150000,
        'vintage_year' => 2021,
        'co2_per_year' => 500,
        'description' => 'Proyek uji untuk katalog.',
        'verification_status' => 'approved',
        'project_code' => 'CAT-'.Str::upper(Str::random(8)),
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
        'category' => 'IDTBS-RE',
        'location' => 'Jawa Barat',
        'duration_months' => 12,
        'price_per_ton' => 100000,
        'vintage_year' => 2021,
        'description' => 'Deskripsi proyek baru.',
    ], $attributes);
}

test('project catalog lists approved projects and supports search', function () {
    $match = createCatalogTestProject([
        'name' => 'Mangrove Banyuwangi',
        'location' => 'Banyuwangi, Jawa Timur',
    ]);

    $pending = createCatalogTestProject([
        'name' => 'Mangrove Pending',
        'location' => 'Banyuwangi',
        'verification_status' => 'pending',
    ]);

    $otherLocation = createCatalogTestProject([
        'name' => 'Proyek Sumatra',
        'location' => 'Medan, Sumatera Utara',
        'category' => 'IDTBS',
    ]);

    $this->get(route('projects.index', ['search' => 'Banyuwangi']))
        ->assertOk()
        ->assertSee('Mangrove Banyuwangi')
        ->assertDontSee('Mangrove Pending')
        ->assertDontSee('Proyek Sumatra');
});

test('project catalog filters by a single kelompok (category)', function () {
    createCatalogTestProject(['name' => 'Proyek RE', 'category' => 'IDTBS-RE']);
    createCatalogTestProject(['name' => 'Proyek IDTBS', 'category' => 'IDTBS']);

    $this->get(route('projects.index', ['category' => 'IDTBS-RE']))
        ->assertOk()
        ->assertSee('Proyek RE')
        ->assertDontSee('Proyek IDTBS');
});

test('project catalog sorts by IDR price and leaves null prices last', function () {
    $cheap = createCatalogTestProject(['name' => 'Proyek Murah', 'price_per_ton' => 50000]);
    $expensive = createCatalogTestProject(['name' => 'Proyek Mahal', 'price_per_ton' => 200000]);
    $noPrice = createCatalogTestProject(['name' => 'Proyek Tanpa Harga', 'price_per_ton' => null]);

    $this->get(route('projects.index', ['sort' => 'price-low']))
        ->assertOk()
        ->assertSeeInOrder([$cheap->name, $expensive->name, $noPrice->name]);

    $this->get(route('projects.index', ['sort' => 'price-high']))
        ->assertOk()
        ->assertSeeInOrder([$expensive->name, $cheap->name, $noPrice->name]);
});

test('project catalog relevance sort shows the newest project first', function () {
    $old = createCatalogTestProject(['name' => 'Proyek Lama Katalog']);
    $old->forceFill(['created_at' => now()->subDay()])->saveQuietly();
    $new = createCatalogTestProject(['name' => 'Proyek Baru Katalog']);

    $this->get(route('projects.index', ['sort' => 'relevance']))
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

test('project detail shows buy controls when IDR price is available', function () {
    $buyer = createCatalogTestBuyer();
    $project = createCatalogTestProject(['price_per_ton' => 120000]);

    $this->actingAs($buyer)
        ->get(route('projects.show', $project->id))
        ->assertOk()
        ->assertSee('Rp 120.000')
        ->assertSee('id="btnBuyNowInstant"', false)
        ->assertSee('id="addToCartBtn"', false)
        ->assertDontSee('Harga per ton belum tersedia');
});

test('project detail shows a price notice when price is unavailable', function () {
    $buyer = createCatalogTestBuyer();
    $project = createCatalogTestProject(['name' => 'Proyek Tanpa Harga Detail', 'price_per_ton' => null]);

    $this->actingAs($buyer)
        ->get(route('projects.show', $project->id))
        ->assertOk()
        ->assertSee('Harga per ton belum tersedia untuk proyek ini')
        ->assertDontSee('id="btnBuyNowInstant"', false)
        ->assertDontSee('id="addToCartBtn"', false);
});

test('project detail shows verified emission reduction and SRN PPI registry without standard', function () {
    $buyer = createCatalogTestBuyer();
    $project = createCatalogTestProject([
        'name' => 'Proyek Dampak Uji',
        'registry' => 'SRN PPI',
        'verified_emission_reduction' => 12345,
    ]);

    $this->actingAs($buyer)
        ->get(route('projects.show', $project->id))
        ->assertOk()
        ->assertSee('Pengurangan Emisi Terverifikasi')
        ->assertSee('12.345', false)
        ->assertSee('SRN PPI')
        ->assertDontSee('Kredit diterbitkan')
        ->assertDontSee('Kredit tersisa')
        ->assertDontSee('Standar:');
});

test('buyer sees personalized SAW recommendations with binary criteria toggles', function () {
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
    createCatalogTestProject(['name' => 'Proyek Rekomendasi Katalog', 'category' => 'IDTBS-RE']);

    $response = $this->actingAs($buyer)
        ->get(route('projects.index'))
        ->assertOk()
        ->assertSee('Rekomendasi Proyek untuk Anda')
        ->assertSee('Harga per Ton')
        ->assertSee('Tahun Vintage')
        ->assertSee('Preferensi Kriteria')
        ->assertSee('Proyek Rekomendasi Katalog');

    // Form preferensi harus POST langsung ke route (route hanya mendaftarkan POST,
    // tidak ada spoofing @method('PATCH') yang akan memicu MethodNotAllowedHttpException).
    $form = $response->getContent();
    expect($form)->not->toContain('_method" value="PATCH"');
});

test('admin project form only accepts canonical categories', function () {
    $admin = createCatalogTestAdmin();

    $this->actingAs($admin)
        ->get(route('admin.projects.create'))
        ->assertOk()
        ->assertSee('IDTBS-RE')
        ->assertSee('IDTBS / IDTBSA')
        ->assertSee('IDTBS');

    $this->actingAs($admin)
        ->post(route('admin.projects.store'), catalogProjectPayload(['category' => 'Kategori Bebas']))
        ->assertSessionHasErrors('category');

    $this->actingAs($admin)
        ->post(route('admin.projects.store'), catalogProjectPayload(['category' => 'IDTBS-RE', 'name' => 'Proyek Kategori Kanonik']))
        ->assertRedirect(route('admin.projects.index'));

    expect(Project::query()->where('name', 'Proyek Kategori Kanonik')->value('category'))
        ->toBe('IDTBS-RE');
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
