<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    /**
     * Kelompok proyek IDTBS (dari dataset). Dipakai sebagai filter
     * constraint pada rekomendasi hibrida & dropdown filter katalog.
     */
    public const CATEGORIES = [
        'IDTBS-RE',
        'IDTBS / IDTBSA',
        'IDTBS-RE / IDTBSA-RE',
        'IDTBS',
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
        'duration_months',
        'price_per_ton',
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
        'verified_emission_reduction',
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
        'verified_emission_reduction' => 'integer',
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
     * Umur proyek (tahun): tahun_sekarang - tahun_vintage + 1. Dipakai
     * kriteria "Tahun Vintage" (BENEFIT) pada rekomendasi SAW.
     */
    public function getAgeAttribute(): ?int
    {
        if ($this->vintage_year === null) {
            return null;
        }

        $age = (int) now()->year - (int) $this->vintage_year + 1;

        return $age > 0 ? $age : null;
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
