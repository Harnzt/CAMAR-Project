<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pembagian tugas administrator:
 * - Super admin mengelola akun admin.
 * - Admin menjalankan marketplace: verifikasi akun pembeli, kelola proyek, kelola auditor.
 * - Auditor memeriksa proyek sebelum tayang dan memantau transaksi serta audit log.
 *
 * Status pembayaran hanya berasal dari Midtrans dan sertifikat terbit otomatis,
 * sehingga transactions.manage dan certificates.issue diganti transactions.view.
 */
return new class extends Migration
{
    /**
     * @var array<string, array{name: string, description: string}>
     */
    private const ROLES = [
        'admin' => [
            'name' => 'Admin',
            'description' => 'Menjalankan marketplace: verifikasi akun pembeli, mengelola proyek, memantau transaksi, dan mengelola akun auditor.',
        ],
        'auditor' => [
            'name' => 'Auditor Pemerintah',
            'description' => 'Pemeriksa independen: menyetujui proyek sebelum tayang dan memantau transaksi serta audit log.',
        ],
        'super_admin' => [
            'name' => 'Super Admin',
            'description' => 'Pengelola akun admin dan audit administrator',
        ],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const ROLE_PERMISSIONS = [
        'super_admin' => [
            'admin.dashboard',
            'projects.verify',
            'transactions.view',
            'admins.manage',
            'permissions.manage',
            'audit.view',
        ],
        'admin' => [
            'admin.dashboard',
            'users.verify',
            'documents.verify',
            'projects.verify',
            'transactions.view',
            'admins.manage',
        ],
        'auditor' => [
            'admin.dashboard',
            'projects.verify',
            'transactions.view',
            'audit.view',
        ],
    ];

    /**
     * Matriks dari 2026_11_07_000019_seed_roles_and_permissions, dipakai saat rollback.
     *
     * @var array<string, list<string>>
     */
    private const PREVIOUS_ROLE_PERMISSIONS = [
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

    /**
     * @var array<string, array{name: string, description: string}>
     */
    private const PREVIOUS_ROLES = [
        'admin' => ['name' => 'Admin', 'description' => 'Pengelola akun auditor'],
        'auditor' => ['name' => 'Auditor Pemerintah', 'description' => 'Petugas pemerintah untuk verifikasi proyek dan penerbitan sertifikat'],
        'super_admin' => ['name' => 'Super Admin', 'description' => 'Pengelola akun admin dan audit administrator'],
    ];

    private const REMOVED_PERMISSIONS = ['transactions.manage', 'certificates.issue'];

    public function up(): void
    {
        $now = now();

        DB::table('permissions')->updateOrInsert(
            ['slug' => 'transactions.view'],
            [
                'name' => 'Lihat Transaksi & Grafik Penjualan',
                'description' => 'Melihat daftar transaksi dan grafik penjualan tanpa mengubah status',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $removedIds = DB::table('permissions')->whereIn('slug', self::REMOVED_PERMISSIONS)->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $removedIds)->delete();
        DB::table('permissions')->whereIn('id', $removedIds)->delete();

        $this->syncRoles(self::ROLES, self::ROLE_PERMISSIONS);
    }

    public function down(): void
    {
        $now = now();

        DB::table('permissions')->updateOrInsert(
            ['slug' => 'transactions.manage'],
            ['name' => 'Kelola Status Transaksi', 'description' => null, 'created_at' => $now, 'updated_at' => $now]
        );
        DB::table('permissions')->updateOrInsert(
            ['slug' => 'certificates.issue'],
            [
                'name' => 'Terbitkan Sertifikat',
                'description' => 'Memverifikasi transaksi dan menerbitkan sertifikat carbon offset',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $this->syncRoles(self::PREVIOUS_ROLES, self::PREVIOUS_ROLE_PERMISSIONS);

        $viewId = DB::table('permissions')->where('slug', 'transactions.view')->value('id');

        if ($viewId) {
            DB::table('role_permissions')->where('permission_id', $viewId)->delete();
            DB::table('permissions')->where('id', $viewId)->delete();
        }
    }

    /**
     * Menyamakan nama, deskripsi, dan permission setiap role administrator
     * dengan matriks yang diberikan. Aman dijalankan berulang kali.
     *
     * @param  array<string, array{name: string, description: string}>  $roles
     * @param  array<string, list<string>>  $rolePermissions
     */
    private function syncRoles(array $roles, array $rolePermissions): void
    {
        $now = now();

        foreach ($roles as $slug => $attributes) {
            DB::table('roles')->where('slug', $slug)->update([
                ...$attributes,
                'updated_at' => $now,
            ]);
        }

        foreach ($rolePermissions as $roleSlug => $permissionSlugs) {
            $roleId = DB::table('roles')->where('slug', $roleSlug)->value('id');

            if (! $roleId) {
                continue;
            }

            $permissionIds = DB::table('permissions')->whereIn('slug', $permissionSlugs)->pluck('id');

            DB::table('role_permissions')
                ->where('role_id', $roleId)
                ->whereNotIn('permission_id', $permissionIds)
                ->delete();

            foreach ($permissionIds as $permissionId) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }
    }
};
