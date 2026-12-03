<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FilterAuditLogRequest;
use App\Models\AdminActivityLog;
use App\Models\User;
use App\Services\AdminAuditService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function __construct(private readonly AdminAuditService $audit) {}

    public function index(FilterAuditLogRequest $request): View
    {
        $user = $request->user();
        $filters = $request->filters();

        $logs = AdminActivityLog::with('admin')
            ->visibleTo($user)
            ->filter($filters)
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('main_page.admin-panel.audit.index', [
            'logs' => $logs,
            'filters' => $filters,
            'actors' => $this->actorOptions($user),
            'roleOptions' => $this->roleOptions($user),
            'targetOptions' => AdminActivityLog::TARGET_LABELS,
        ]);
    }

    public function export(FilterAuditLogRequest $request): StreamedResponse
    {
        $filters = $request->filters();

        $query = AdminActivityLog::with('admin')
            ->visibleTo($request->user())
            ->filter($filters)
            ->latest();

        $this->audit->log(
            'audit.exported',
            'Audit log diekspor ke CSV.',
            null,
            [],
            ['filters' => array_filter($filters), 'rows' => (clone $query)->count()]
        );

        $fileName = 'audit-log-camar-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM so Excel renders Indonesian characters correctly.
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Waktu', 'Pelaku', 'Email Pelaku', 'Role Pelaku', 'Tindakan', 'Target',
                'Deskripsi', 'IP Address', 'User Agent',
            ], ';');

            $query->lazy(500)->each(function (AdminActivityLog $log) use ($handle) {
                fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], [
                    $log->created_at?->format('Y-m-d H:i:s'),
                    $log->admin?->name ?? 'Sistem',
                    $log->admin?->email ?? '-',
                    $log->admin?->role_label ?? '-',
                    $log->action,
                    $log->target_label,
                    $log->description,
                    $log->ip_address,
                    $log->user_agent,
                ]), ';');
            });

            fclose($handle);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Prevent spreadsheet formula injection from user-controlled text.
     */
    private function sanitizeCsvCell(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /**
     * @return list<string>
     */
    private function visibleRoles(User $user): array
    {
        return $user->isSuperAdmin() ? array_keys(FilterAuditLogRequest::ROLE_LABELS) : ['auditor'];
    }

    /**
     * @return array<string, string>
     */
    private function roleOptions(User $user): array
    {
        return array_intersect_key(FilterAuditLogRequest::ROLE_LABELS, array_flip($this->visibleRoles($user)));
    }

    /**
     * @return Collection<int, User>
     */
    private function actorOptions(User $user): Collection
    {
        return User::withTrashed()
            ->whereIn('role', $this->visibleRoles($user))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'deleted_at']);
    }
}
