<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminRequest;
use App\Http\Requests\Admin\UpdateAdminPasswordRequest;
use App\Http\Requests\Admin\UpdateAdminRequest;
use App\Http\Requests\Admin\UpdateAdminStatusRequest;
use App\Models\User;
use App\Services\AccountSessionService;
use App\Services\AdminAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminManagementController extends Controller
{
    public function __construct(
        private readonly AdminAuditService $audit,
        private readonly AccountSessionService $sessions,
    ) {}

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search'));

        $admins = User::query()
            ->whereIn('role', $this->manageableRoles())
            ->when($search, function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('role', 'like', "%{$search}%");
                });
            })
            ->with('latestAdminLogin')
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('main_page.admin-panel.admins.index', [
            'admins' => $admins,
            'managedAccountLabel' => $this->managedAccountLabel(),
            'managedRoleOptions' => $this->managedRoleOptions(),
        ]);
    }

    public function store(StoreAdminRequest $request)
    {
        $validated = $request->validated();

        $admin = User::create([
            ...$validated,
            'password' => Hash::make($validated['password']),
            'account_category' => 'personal',
            'status' => 'verified',
            'verified_by' => auth()->id(),
            'verified_at' => now(),
        ]);

        $this->audit->log(
            'admin.created',
            "Akun {$admin->role_label} {$admin->email} dibuat.",
            $admin,
            [],
            $admin->only(['name', 'email', 'role', 'status'])
        );

        return back()->with('success', "Akun {$admin->role_label} berhasil dibuat.");
    }

    public function update(UpdateAdminRequest $request, User $admin)
    {
        $this->authorize('manageAdministrator', $admin);

        $validated = $request->validated();

        $old = $admin->only(['name', 'email', 'role']);
        $admin->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
        ]);
        $admin->save();

        $this->audit->log(
            'admin.updated',
            "Akun administrator {$admin->email} diperbarui.",
            $admin,
            $old,
            $admin->only(array_keys($old))
        );

        return back()->with('success', 'Akun administrator berhasil diperbarui.');
    }

    public function updateStatus(UpdateAdminStatusRequest $request, User $admin)
    {
        $this->authorize('manageAdministrator', $admin);

        $validated = $request->validated();

        $old = $admin->only(['status', 'suspended_at', 'suspension_reason']);
        $admin->update([
            'status' => $validated['status'],
            'suspended_at' => $validated['status'] === 'suspended' ? now() : null,
            'suspension_reason' => $validated['status'] === 'suspended'
                ? 'Dinonaktifkan oleh '.$request->user()->role_label.' '.$request->user()->name.'.'
                : null,
        ]);

        if ($validated['status'] === 'suspended') {
            $this->sessions->terminate($admin);
        }

        $this->audit->log(
            'admin.status.updated',
            "Status akun {$admin->email} diubah menjadi {$validated['status']}.",
            $admin,
            $old,
            $admin->only(array_keys($old))
        );

        return back()->with('success', 'Status administrator berhasil diperbarui.');
    }

    public function updatePassword(UpdateAdminPasswordRequest $request, User $admin)
    {
        $this->authorize('manageAdministrator', $admin);

        $validated = $request->validated();

        $admin->update(['password' => Hash::make($validated['password'])]);
        $this->sessions->terminate($admin);

        $this->audit->log(
            'admin.password.updated',
            "Password akun {$admin->email} diperbarui.",
            $admin
        );

        return back()->with('success', 'Password administrator berhasil diperbarui.');
    }

    public function loginLogs(User $admin): JsonResponse
    {
        $this->authorize('manageAdministrator', $admin);

        $logs = $admin->adminLoginLogs()
            ->latest('logged_in_at')
            ->paginate(10)
            ->through(fn ($log) => [
                'id' => $log->id,
                'logged_in_at' => $log->logged_in_at?->format('d M Y H:i:s'),
                'logged_out_at' => $log->logged_out_at?->format('d M Y H:i:s'),
                'ip_address' => $log->ip_address ?: '-',
                'device' => $this->deviceLabel($log->user_agent),
            ]);

        return response()->json([
            'admin' => $admin->only(['id', 'name', 'email']),
            'logs' => $logs,
        ]);
    }

    public function destroy(User $admin)
    {
        if ($admin->is(auth()->user())) {
            return back()->withErrors([
                'delete' => 'Anda tidak dapat menghapus akun sendiri.',
            ]);
        }

        $this->authorize('manageAdministrator', $admin);

        $snapshot = $admin->only(['name', 'email', 'role', 'status']);
        $this->audit->log(
            'admin.deleted',
            "Akun administrator {$admin->email} dihapus.",
            $admin,
            $snapshot
        );
        $this->sessions->terminate($admin);
        $admin->delete();

        return back()->with('success', 'Akun administrator berhasil dihapus.');
    }

    /**
     * @return list<string>
     */
    private function manageableRoles(): array
    {
        return auth()->user()?->manageableAdministratorRoles() ?? [];
    }

    private function managedRoleOptions(): array
    {
        return collect($this->manageableRoles())
            ->mapWithKeys(fn (string $role) => [$role => match ($role) {
                'admin' => 'Admin',
                'auditor' => 'Auditor',
                default => ucfirst(str_replace('_', ' ', $role)),
            }])
            ->all();
    }

    private function managedAccountLabel(): string
    {
        return auth()->user()?->isSuperAdmin() ? 'Admin' : 'Auditor';
    }

    private function deviceLabel(?string $userAgent): string
    {
        if (! $userAgent) {
            return '-';
        }

        $browser = str_contains($userAgent, 'Edg/') ? 'Microsoft Edge'
            : (str_contains($userAgent, 'Chrome/') ? 'Google Chrome'
            : (str_contains($userAgent, 'Firefox/') ? 'Mozilla Firefox'
            : (str_contains($userAgent, 'Safari/') ? 'Safari' : 'Browser lain')));

        $platform = str_contains($userAgent, 'Windows') ? 'Windows'
            : (str_contains($userAgent, 'Android') ? 'Android'
            : (str_contains($userAgent, 'iPhone') || str_contains($userAgent, 'iPad') ? 'iOS'
            : (str_contains($userAgent, 'Macintosh') ? 'macOS' : 'Perangkat lain')));

        return "{$browser} · {$platform}";
    }
}
