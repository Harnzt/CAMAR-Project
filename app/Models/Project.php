<?php

namespace App\Models;

use App\Services\ProjectEligibilityService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    /**
     * Kategori proyek mengikuti klasifikasi dataset
     * (Scope, Voluntary Registry Offsets Database).
     */
    public const CATEGORIES = [
        'Household & Community',
        'Forestry & Land Use',
        'Renewable Energy',
        'Waste Management',
        'Chemical Processes',
        'Industrial & Commercial',
        'Agriculture',
        'Transportation',
        'Engineered Removal',
        'Carbon Capture & Storage',
    ];

    // 1. Definisikan nama tabel (HANYA SEKALI)
    protected $table = 'projects';

    // 2. Kolom yang boleh diisi (Mass Assignment)
    protected $fillable = [
        'owner_id',
        'verification_status',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
        'admin_notes',
        'submitted_at',
        'name',
        'company_name',
        'category',
        'location',
        'standard',
        'duration_months',
        'price_per_ton',
        'stock_available',
        'area_ha',
        'co2_per_year',
        'families_impacted',
        'verified_year',
        'description',
        'methodology',
        'image',
        'project_code',
        'registry',
        'registry_status',
        'project_type',
        'reduction_removal',
        'region',
        'country',
        'credits_issued',
        'credits_retired',
        'credits_remaining',
        'vintage_year',
        'estimated_annual_reductions',
        'certifications',
        'eligible_supply',
        'price_per_ton_usd',
        'price_source',
        'price_notes',
    ];

    // 3. Konversi tipe data otomatis
    protected $casts = [
        'price_per_ton' => 'float',
        'stock_available' => 'integer',
        'area_ha' => 'integer',
        'co2_per_year' => 'integer',
        'families_impacted' => 'integer',
        'duration_months' => 'integer',
        'verified_year' => 'integer',
        'reviewed_at' => 'datetime',
        'submitted_at' => 'datetime',
        'vintage_year' => 'integer',
        'credits_issued' => 'integer',
        'credits_retired' => 'integer',
        'credits_remaining' => 'integer',
        'estimated_annual_reductions' => 'integer',
        'eligible_supply' => 'decimal:3',
        'price_per_ton_usd' => 'decimal:2',
    ];

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'project_id', 'id');
    }

    /**
     * URL gambar — fallback ke placeholder jika kosong (hanya dipakai
     * oleh proyek legacy yang memiliki file gambar).
     */
    protected $appends = ['image_url'];

    public function getImageUrlAttribute(): string
    {
        // Jika kolom 'image' di DB berisi "proyek1.jpg"
        // Maka akan mencari file di: public/images/proyek1.jpg
        if ($this->image && file_exists(public_path('images/'.$this->image))) {
            return asset('images/'.$this->image);
        }

        // Gambar cadangan jika file tidak ditemukan
        return asset('images/placeholder-project.jpg');
    }

    public function hasImage(): bool
    {
        return $this->image !== null
            && $this->image !== ''
            && file_exists(public_path('images/'.$this->image));
    }

    /**
     * Harga dalam format Rupiah (proyek legacy).
     */
    public function getPriceFormattedAttribute(): string
    {
        if ($this->price_per_ton === null) {
            return '-';
        }

        return 'Rp '.number_format($this->price_per_ton, 0, ',', '.');
    }

    /**
     * Harga dataset dalam format USD.
     */
    public function getPriceUsdFormattedAttribute(): ?string
    {
        if ($this->price_per_ton_usd === null) {
            return null;
        }

        return '$'.number_format((float) $this->price_per_ton_usd, 0, '.', ' ').'/ton';
    }

    /**
     * CO2 per tahun dalam ribuan (contoh: 125K)
     */
    public function getCo2KAttribute(): string
    {
        if (! $this->co2_per_year) {
            return '-';
        }

        return number_format($this->co2_per_year / 1000, 0).'K';
    }

    public function scopeApproved($query)
    {
        return $query->where('verification_status', 'approved');
    }

    /**
     * Proyek yang layak direkomendasikan (Rule-Based Filtering R1-R3,
     * lihat ProjectEligibilityService). Dipakai katalog & rekomendasi
     * agar konsisten dengan hasil service.
     */
    public function scopeEligible($query)
    {
        return $query
            ->where(fn ($q) => $q
                ->whereNull('registry_status')
                ->orWhereNotIn('registry_status', ProjectEligibilityService::INACTIVE_STATUSES))
            ->where(fn ($q) => $q
                ->whereNull('verification_status')
                ->orWhere('verification_status', 'approved'))
            ->where('eligible_supply', '>', 0)
            ->where('name', '!=', '')
            ->where('category', '!=', '')
            ->where('country', '!=', '');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
