<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * @var array<int, array{slug: string, name: string, description: string}>
     */
    private const ROLES = [
        ['slug' => 'buyer', 'name' => 'Buyer', 'description' => 'Pembeli kredit karbon'],
        ['slug' => 'admin', 'name' => 'Admin', 'description' => 'Pengelola akun auditor'],
        ['slug' => 'super_admin', 'name' => 'Super Admin', 'description' => 'Pengelola akun admin dan audit administrator'],
        ['slug' => 'auditor', 'name' => 'Auditor Pemerintah', 'description' => 'Petugas pemerintah untuk verifikasi proyek dan penerbitan sertifikat'],
    ];

    /**
     * @var array<int, array{slug: string, name: string, description: string|null}>
     */
    private const PERMISSIONS = [
        ['slug' => 'admin.dashboard', 'name' => 'Lihat Dashboard Admin', 'description' => null],
        ['slug' => 'users.verify', 'name' => 'Verifikasi Akun', 'description' => null],
        ['slug' => 'documents.verify', 'name' => 'Verifikasi Dokumen', 'description' => null],
        ['slug' => 'projects.verify', 'name' => 'Verifikasi Proyek', 'description' => null],
        ['slug' => 'transactions.manage', 'name' => 'Kelola Status Transaksi', 'description' => null],
        ['slug' => 'admins.manage', 'name' => 'Kelola Admin', 'description' => null],
        ['slug' => 'permissions.manage', 'name' => 'Kelola Role dan Permission', 'description' => null],
        ['slug' => 'audit.view', 'name' => 'Lihat Audit Log', 'description' => null],
        ['slug' => 'certificates.issue', 'name' => 'Terbitkan Sertifikat', 'description' => 'Memverifikasi transaksi dan menerbitkan sertifikat carbon offset'],
    ];

    /**
     * @var array<string, array<int, string>>
     */
    private const ROLE_PERMISSIONS = [
        'admin' => [
            'admin.dashboard',
            'projects.verify',
            'admins.manage',
        ],
        'super_admin' => [
            'admin.dashboard',
            'projects.verify',
            'transactions.manage',
            'admins.manage',
            'permissions.manage',
            'audit.view',
            'certificates.issue',
        ],
        'auditor' => [
            'admin.dashboard',
            'users.verify',
            'documents.verify',
            'projects.verify',
            'audit.view',
            'certificates.issue',
        ],
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::ROLES as $role) {
            DB::table('roles')->updateOrInsert(
                ['slug' => $role['slug']],
                [
                    'name' => $role['name'],
                    'description' => $role['description'],
                    'is_system' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        foreach (self::PERMISSIONS as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['slug' => $permission['slug']],
                [
                    'name' => $permission['name'],
                    'description' => $permission['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        $roleIds = DB::table('roles')->whereIn('slug', array_keys(self::ROLE_PERMISSIONS))->pluck('id', 'slug');
        $permissionIds = DB::table('permissions')->whereIn('slug', self::allPermissionSlugs())->pluck('id', 'slug');

        foreach (self::ROLE_PERMISSIONS as $roleSlug => $permissionSlugs) {
            $roleId = $roleIds[$roleSlug] ?? null;

            if ($roleId === null) {
                continue;
            }

            foreach ($permissionSlugs as $permissionSlug) {
                $permissionId = $permissionIds[$permissionSlug] ?? null;

                if ($permissionId === null) {
                    continue;
                }

                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }
    }

    public function down(): void
    {
        $roleIds = DB::table('roles')->whereIn('slug', array_keys(self::ROLE_PERMISSIONS))->pluck('id');
        $permissionIds = DB::table('permissions')->whereIn('slug', self::allPermissionSlugs())->pluck('id');

        DB::table('role_permissions')
            ->whereIn('role_id', $roleIds)
            ->whereIn('permission_id', $permissionIds)
            ->delete();

        DB::table('permissions')->whereIn('slug', self::allPermissionSlugs())->delete();
        DB::table('roles')->whereIn('slug', array_keys(self::ROLE_PERMISSIONS))->delete();
    }

    /**
     * @return array<int, string>
     */
    private static function allPermissionSlugs(): array
    {
        return array_column(self::PERMISSIONS, 'slug');
    }
};
