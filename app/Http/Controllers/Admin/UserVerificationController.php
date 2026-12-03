<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateDocumentVerificationRequest;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Models\DocumentVerification;
use App\Models\User;
use App\Services\AccountSessionService;
use App\Services\AdminAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserVerificationController extends Controller
{
    public function __construct(
        private readonly AdminAuditService $audit,
        private readonly AccountSessionService $sessions,
    ) {}

    public function index(Request $request)
    {
        $query = User::query()
            ->where('role', 'buyer')
            ->withCount([
                'documentVerifications' => fn ($q) => $q->where('document_type', 'not like', 'project_%'),
                'documentVerifications as pending_documents_count' => fn ($q) => $q
                    ->where('document_type', 'not like', 'project_%')
                    ->where('status', 'pending'),
            ]);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('company_name', 'like', "%{$search}%"));
        }

        $users = $query->latest()->paginate(12)->withQueryString();

        return view('main_page.admin-panel.users.index', compact('users'));
    }

    public function show(User $user)
    {
        $this->authorize('viewBuyer', $user);

        $user->load([
            'documentVerifications' => fn ($query) => $query
                ->where('document_type', 'not like', 'project_%')
                ->with('reviewer'),
        ]);

        return view('main_page.admin-panel.users.show', compact('user'));
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user)
    {
        $this->authorize('updateBuyerStatus', $user);

        $validated = $request->validated();

        if (in_array($validated['status'], ['rejected', 'suspended'], true) && blank($validated['reason'])) {
            return back()->withErrors(['reason' => 'Alasan wajib diisi untuk penolakan atau penonaktifan.']);
        }

        $old = $user->only([
            'status', 'verified_by', 'verified_at', 'rejection_reason',
            'suspended_at', 'suspension_reason',
        ]);

        DB::transaction(function () use ($user, $validated) {
            $user->forceFill([
                'status' => $validated['status'],
                'verified_by' => $validated['status'] === 'verified' ? auth()->id() : $user->verified_by,
                'verified_at' => $validated['status'] === 'verified' ? now() : $user->verified_at,
                'rejection_reason' => $validated['status'] === 'rejected' ? $validated['reason'] : null,
                'suspended_at' => $validated['status'] === 'suspended' ? now() : null,
                'suspension_reason' => $validated['status'] === 'suspended' ? $validated['reason'] : null,
            ])->save();

            $this->syncAccountDocumentsFromDecision(
                $user,
                $validated['status'],
                $validated['reason'] ?? null
            );
        });

        if ($validated['status'] === 'suspended') {
            $this->sessions->terminate($user);
        }

        $this->audit->log(
            'user.status.updated',
            "Status akun {$user->email} diubah menjadi {$validated['status']}.",
            $user,
            $old,
            $user->only(array_keys($old))
        );

        return back()->with('success', 'Status akun berhasil diperbarui.');
    }

    private function syncAccountDocumentsFromDecision(User $user, string $status, ?string $reason): void
    {
        $documentStatus = match ($status) {
            'verified' => 'approved',
            'rejected' => 'rejected',
            'pending' => 'pending',
            default => null,
        };

        if (! $documentStatus) {
            return;
        }

        $this->accountDocuments($user)->update([
            'status' => $documentStatus,
            'reviewed_by' => $status === 'pending' ? null : auth()->id(),
            'reviewed_at' => $status === 'pending' ? null : now(),
            'rejection_reason' => $status === 'rejected' ? $reason : null,
            'notes' => $status === 'rejected' ? $reason : null,
        ]);
    }

    private function accountDocuments(User $user)
    {
        return $user->documentVerifications()
            ->where('document_type', 'not like', 'project_%');
    }

    public function updateDocument(UpdateDocumentVerificationRequest $request, DocumentVerification $document)
    {
        $validated = $request->validated();

        if (in_array($validated['status'], ['rejected', 'revision_required'], true) && blank($validated['notes'])) {
            return back()->withErrors(['notes' => 'Catatan wajib diisi untuk dokumen yang ditolak atau perlu revisi.']);
        }

        $old = [];
        $userStatusChange = null;

        DB::transaction(function () use ($document, $validated, &$old, &$userStatusChange) {
            $document->loadMissing('user');

            $old = $document->only(['status', 'reviewed_by', 'reviewed_at', 'rejection_reason', 'notes']);

            $document->update([
                'status' => $validated['status'],
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
                'rejection_reason' => $validated['status'] === 'rejected' ? $validated['notes'] : null,
                'notes' => $validated['notes'],
            ]);

            $document->refresh()->load('user');
            $userStatusChange = $this->syncUserStatusFromDocuments($document->user);
        });

        $this->audit->log(
            'document.reviewed',
            "Dokumen {$document->document_type} milik {$document->user->email} ditinjau.",
            $document,
            $old,
            $document->only(array_keys($old))
        );

        if ($userStatusChange) {
            $this->audit->log(
                'user.status.synced_from_documents',
                "Status akun {$document->user->email} disesuaikan berdasarkan hasil verifikasi dokumen.",
                $document->user,
                $userStatusChange['old'],
                $userStatusChange['new']
            );
        }

        return back()->with('success', 'Status dokumen berhasil diperbarui.');
    }

    private function syncUserStatusFromDocuments(?User $user): ?array
    {
        if (! $user || $user->isAdministrator() || $user->isSuspended()) {
            return null;
        }

        $documents = $user->documentVerifications()
            ->where('document_type', 'not like', 'project_%')
            ->get(['id', 'status', 'reviewed_at', 'rejection_reason', 'notes', 'updated_at']);

        if ($documents->isEmpty()) {
            return null;
        }

        $nextStatus = null;
        $reason = null;

        if ($documents->contains(fn (DocumentVerification $item) => $item->status === 'rejected')) {
            $latestRejected = $documents
                ->where('status', 'rejected')
                ->sortByDesc(fn (DocumentVerification $item) => $item->reviewed_at?->timestamp ?? $item->updated_at?->timestamp ?? 0)
                ->first();

            $nextStatus = 'rejected';
            $reason = $latestRejected?->rejection_reason ?: $latestRejected?->notes;
        } elseif ($documents->every(fn (DocumentVerification $item) => $item->status === 'approved')) {
            $nextStatus = 'verified';
        } elseif (in_array($user->status, ['verified', 'rejected'], true)) {
            $nextStatus = 'pending';
        }

        if (! $nextStatus || $user->status === $nextStatus) {
            return null;
        }

        $old = $user->only([
            'status', 'verified_by', 'verified_at', 'rejection_reason',
            'suspended_at', 'suspension_reason',
        ]);

        $user->forceFill([
            'status' => $nextStatus,
            'verified_by' => $nextStatus === 'verified' ? auth()->id() : $user->verified_by,
            'verified_at' => $nextStatus === 'verified' ? now() : $user->verified_at,
            'rejection_reason' => $nextStatus === 'rejected' ? $reason : null,
            'suspended_at' => null,
            'suspension_reason' => null,
        ])->save();

        return [
            'old' => $old,
            'new' => $user->only(array_keys($old)),
        ];
    }

    public function download(Request $request, DocumentVerification $document): StreamedResponse
    {
        $this->authorizeDocumentAccess($request, $document);

        return Storage::disk('private')->download(
            $document->document_path,
            basename($document->document_path)
        );
    }

    public function preview(Request $request, DocumentVerification $document): Response
    {
        $this->authorizeDocumentAccess($request, $document);

        $mimeType = $document->preview_mime_type;

        if ($mimeType === null) {
            return response('Format dokumen ini tidak dapat dipratinjau. Silakan unduh dokumen.', 415, [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }

        return Storage::disk('private')->response(
            $document->document_path,
            basename($document->document_path),
            [
                'Content-Type' => $mimeType,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            'inline'
        );
    }

    /**
     * Account documents need account-verification rights; project documents
     * need project rights. documents.verify grants both.
     */
    private function authorizeDocumentAccess(Request $request, DocumentVerification $document): void
    {
        $scopePermission = $document->isProjectDocument() ? 'projects.verify' : 'users.verify';

        abort_unless(
            $request->user()->hasAnyPermission('documents.verify', $scopePermission),
            403,
            'Anda tidak memiliki izin untuk membuka dokumen ini.'
        );

        abort_unless(Storage::disk('private')->exists($document->document_path), 404);
    }
}
