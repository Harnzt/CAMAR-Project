<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'country',
        'province',
        'regency',
        'district',
        'postal_code',
        'address',
        'company_name',
        'industry',
        'position',
        'job_title',
        'role',
        'account_category',
        'status',
        'verified_by',
        'verified_at',
        'rejection_reason',
        'suspended_at',
        'suspension_reason',
        'documents',
        'profile_photo',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'documents' => 'array',
        'verified_at' => 'datetime',
        'suspended_at' => 'datetime',
    ];

    // =========================================================
    // ACCESSORS
    // =========================================================
    public function getProfilePhotoUrlAttribute(): string
    {
        if ($this->profile_photo && Storage::disk('public')->exists($this->profile_photo)) {
            return url('/storage/'.ltrim($this->profile_photo, '/'));
        }

        return 'https://ui-avatars.com/api/?name='.urlencode($this->name).'&background=67C090&color=fff&size=200';
    }

    public function getDocumentPath(string $type): ?string
    {
        if (is_array($this->documents) && isset($this->documents[$type])) {
            return $this->documents[$type];
        }

        return null;
    }

    public function hasDocument(string $type): bool
    {
        return $this->getDocumentPath($type) !== null;
    }

    // =========================================================
    // STATUS HELPERS
    // =========================================================
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    // =========================================================
    // ROLE HELPERS
    // =========================================================
    public function isBuyer(): bool
    {
        return $this->role === 'buyer';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isAuditor(): bool
    {
        return $this->role === 'auditor';
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isAdministrator(): bool
    {
        return in_array($this->role, ['admin', 'auditor', 'super_admin'], true);
    }

    public function isCompany(): bool
    {
        return $this->account_category === 'company';
    }

    public function isPersonal(): bool
    {
        return $this->account_category === 'personal';
    }

    public function getRoleLabelAttribute(): string
    {
        return match ($this->role) {
            'buyer' => 'Buyer',
            'auditor' => 'Auditor Pemerintah',
            'admin' => 'Admin',
            'super_admin' => 'Super Admin',
            default => 'User',
        };
    }

    public function getCategoryLabelAttribute(): string
    {
        return match ($this->account_category) {
            'company' => 'Perusahaan',
            'personal' => 'Individu',
            default => '-',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'Menunggu Verifikasi',
            'verified' => 'Terverifikasi',
            'rejected' => 'Ditolak',
            'suspended' => 'Dinonaktifkan',
            default => '-',
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'warning',
            'verified' => 'success',
            'rejected' => 'danger',
            'suspended' => 'dark',
            default => 'secondary',
        };
    }

    // =========================================================
    // RELATIONS (RELASI MODEL BARU)
    // =========================================================

    /**
     * User sebagai Buyer memiliki banyak pesanan/pembelian (Order)
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'user_id', 'id');
    }

    /**
     * Riwayat kalkulasi emisi milik buyer.
     */
    public function emissionCalculations(): HasMany
    {
        return $this->hasMany(EmissionCalculation::class, 'user_id', 'id');
    }

    /**
     * Preferensi kriteria SAW milik buyer (maksimal satu baris per user).
     */
    public function projectPreference(): HasOne
    {
        return $this->hasOne(UserProjectPreference::class);
    }

    public function hasEmissionCalculation(): bool
    {
        return $this->emissionCalculations()->exists();
    }

    public function documentVerifications(): HasMany
    {
        return $this->hasMany(DocumentVerification::class);
    }

    public function reviewedDocuments(): HasMany
    {
        return $this->hasMany(DocumentVerification::class, 'reviewed_by');
    }

    public function adminActivityLogs(): HasMany
    {
        return $this->hasMany(AdminActivityLog::class, 'admin_id');
    }

    public function adminLoginLogs(): HasMany
    {
        return $this->hasMany(AdminLoginLog::class, 'admin_id');
    }

    public function latestAdminLogin()
    {
        return $this->hasOne(AdminLoginLog::class, 'admin_id')->latestOfMany('logged_in_at');
    }

    public function hasPermission(string $permission): bool
    {
        return Permission::query()
            ->where('slug', $permission)
            ->whereHas('roles', fn ($query) => $query->where('slug', $this->role))
            ->exists();
    }
}
