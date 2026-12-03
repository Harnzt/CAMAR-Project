<?php

use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

function accessTestUser(string $role, string $status = 'verified'): User
{
    return User::create([
        'name' => ucfirst(str_replace('_', ' ', $role)).' Akses',
        'email' => "{$role}-{$status}-akses@example.test",
        'password' => 'password',
        'role' => $role,
        'account_category' => 'personal',
        'status' => $status,
    ]);
}

/**
 * @return list<string>
 */
function rolePermissionSlugs(string $roleSlug): array
{
    return Role::where('slug', $roleSlug)->firstOrFail()->permissions()->pluck('slug')->all();
}

test('manual certificate route and permissions no longer exist', function () {
    expect(Route::has('admin.transactions.update'))->toBeFalse()
        ->and(Permission::whereIn('slug', ['certificates.issue', 'transactions.manage'])->exists())->toBeFalse()
        ->and(rolePermissionSlugs('auditor'))->not->toContain('certificates.issue');

    $this->actingAs(accessTestUser('super_admin'))
        ->get(route('admin.roles.index'))
        ->assertOk()
        ->assertDontSee('Terbitkan Sertifikat');
});

test('rolling back the migration restores the previous permission matrix', function () {
    $migration = require database_path('migrations/2026_12_03_000002_align_administrator_roles_and_permissions.php');

    $migration->down();

    expect(rolePermissionSlugs('auditor'))->toContain('certificates.issue', 'users.verify', 'documents.verify')
        ->and(rolePermissionSlugs('super_admin'))->toContain('certificates.issue', 'transactions.manage')
        ->and(rolePermissionSlugs('admin'))->not->toContain('users.verify')
        ->and(Permission::where('slug', 'transactions.view')->exists())->toBeFalse();

    $migration->up();
    $migration->up();

    expect(Permission::whereIn('slug', ['certificates.issue', 'transactions.manage'])->exists())->toBeFalse()
        ->and(rolePermissionSlugs('admin'))->toContain('users.verify', 'documents.verify', 'transactions.view')
        ->and(rolePermissionSlugs('auditor'))->not->toContain('users.verify');
});

test('auditor keeps dashboard, project review, transactions and audit log access', function () {
    $auditor = accessTestUser('auditor');
    $project = Project::create([
        'name' => 'Proyek Menunggu Auditor',
        'company_name' => 'PT Uji',
        'category' => 'IDTBS-RE',
        'location' => 'Jawa Barat',
        'price_per_ton' => 100000,
        'description' => 'Proyek uji akses auditor.',
        'verification_status' => 'pending',
        'submitted_at' => now(),
    ]);

    expect(rolePermissionSlugs('auditor'))->toContain('admin.dashboard', 'projects.verify', 'transactions.view', 'audit.view');

    $this->actingAs($auditor)->get(route('admin.dashboard'))->assertOk()->assertSee('Penjualan 12 bulan terakhir');
    $this->actingAs($auditor)->get(route('admin.projects.index'))->assertOk()->assertSee('Verifikasi Proyek');
    $this->actingAs($auditor)->get(route('admin.projects.show', $project))->assertOk();
    $this->actingAs($auditor)->get(route('admin.transactions.index'))->assertOk();
    $this->actingAs($auditor)->get(route('admin.audit.index'))->assertOk();
    $this->actingAs($auditor)->get(route('admin.audit.export'))->assertOk();
    $this->actingAs($auditor)->get(route('admin.projects.create'))->assertForbidden();
});

test('super admin can still verify buyer accounts and open the add project form', function () {
    $superAdmin = accessTestUser('super_admin');
    $buyer = accessTestUser('buyer', 'pending');

    $this->actingAs($superAdmin)->get(route('admin.users.index'))->assertOk();
    $this->actingAs($superAdmin)->get(route('admin.users.show', $buyer))->assertOk();
    $this->actingAs($superAdmin)->get(route('admin.projects.create'))->assertOk();

    $this->actingAs($superAdmin)
        ->patch(route('admin.users.status', $buyer), ['status' => 'verified'])
        ->assertRedirect();

    expect($buyer->fresh()->status)->toBe('verified');
});
