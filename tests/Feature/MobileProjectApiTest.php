<?php

use App\Models\DocumentVerification;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createMobileApiProject(array $attributes = []): Project
{
    return Project::create(array_merge([
        'name' => 'Proyek Mangrove Mobile',
        'company_name' => 'PT Hijau Mobile',
        'category' => 'Blue Carbon',
        'location' => 'Banyuwangi',
        'duration_months' => 24,
        'price_per_ton' => 150000,
        'vintage_year' => 2021,
        'co2_per_year' => 1200,
        'description' => 'Restorasi mangrove untuk penyerapan karbon.',
        'verification_status' => 'approved',
    ], $attributes));
}

test('project catalog only returns approved projects and supports search', function () {
    $approved = createMobileApiProject();
    createMobileApiProject([
        'name' => 'Proyek Belum Disetujui',
        'verification_status' => 'pending',
    ]);

    $this->getJson('/api/v1/projects?search=Mangrove')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id', (string) $approved->id)
        ->assertJsonPath('0.title', 'Proyek Mangrove Mobile')
        ->assertJsonPath('0.duration_months', 24)
        ->assertJsonPath('0.price_per_ton', 150000);
});

test('home api returns latest approved projects and aggregate stats', function () {
    $partner = User::factory()->create([
        'role' => 'buyer',
        'account_category' => 'company',
        'status' => 'verified',
    ]);

    createMobileApiProject([
        'owner_id' => $partner->id,
        'name' => 'Proyek Lama',
        'created_at' => now()->subDay(),
    ]);
    $latest = createMobileApiProject([
        'owner_id' => $partner->id,
        'name' => 'Proyek Terbaru',
        'created_at' => now(),
    ]);
    createMobileApiProject([
        'verification_status' => 'pending',
    ]);

    $this->getJson('/api/v1/home')
        ->assertOk()
        ->assertJsonPath('stats.project_count', 2)
        // carbon_available_ton = total produksi CO2e/tahun proyek approved (1200 + 1200)
        ->assertJsonPath('stats.carbon_available_ton', 2400)
        ->assertJsonPath('stats.partner_count', 1)
        ->assertJsonPath('latest_projects.0.id', (string) $latest->id)
        ->assertJsonCount(2, 'latest_projects');
});

test('home api counts distinct project companies as partners', function () {
    createMobileApiProject(['company_name' => 'PT Satu']);
    createMobileApiProject(['company_name' => 'PT Satu']);
    createMobileApiProject(['company_name' => 'PT Dua']);

    $this->getJson('/api/v1/home')
        ->assertOk()
        ->assertJsonPath('stats.partner_count', 2);
});

test('project detail resolves supporting documents through the project owner', function () {
    $owner = User::factory()->create([
        'role' => 'buyer',
        'account_category' => 'company',
        'status' => 'verified',
    ]);
    $project = createMobileApiProject(['owner_id' => $owner->id]);

    DocumentVerification::create([
        'user_id' => $owner->id,
        'document_type' => "project_{$project->id}_verification_certificate",
        'document_path' => "project-documents/{$owner->id}/{$project->id}/certificate.pdf",
        'status' => 'pending',
    ]);

    $this->getJson("/api/v1/projects/{$project->id}")
        ->assertOk()
        ->assertJsonPath('supporting_documents.verification_certificate.status', 'pending')
        ->assertJsonPath(
            'supporting_documents.verification_certificate.file_name',
            'certificate.pdf',
        );
});
