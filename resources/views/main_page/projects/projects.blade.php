@extends('main_page.layout.app')

@section('title', 'Proyek Carbon Offset')
@section('description', 'Rekomendasi proyek carbon offset personal berdasarkan preferensi Anda (SAW)')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/projects.css') }}">
@endpush

@push('scripts')
<script src="{{ asset('js/projects.js') }}"></script>
@endpush

@section('content')
    {{-- SECTION: HERO --}}
    <section class="projects-hero" id="projects">
        <div class="projects-hero-bg">
            <picture>
                <source type="image/webp" srcset="{{ asset('images/pabrik0-960.webp') }} 960w, {{ asset('images/pabrik0-1920.webp') }} 1920w" sizes="100vw">
                <img src="{{ asset('images/pabrik0.png') }}" alt="" width="2816" height="1536" fetchpriority="high" decoding="async">
            </picture>
        </div>
        <div class="container">
            <div class="projects-hero-content">
                <h1 class="projects-hero-title">Proyek Carbon Offset</h1>
                <p class="projects-hero-description">
                    Rekomendasi proyek carbon offset dipilih secara personal untuk Anda:
                    proyek disaring berdasarkan kelompok, lalu di-rank dengan
                    Simple Additive Weighting (SAW) memakai preferensi kriteria Anda.
                </p>
            </div>
        </div>
    </section>

    <main class="projects-page">
        <div class="container">

            {{-- SECTION: EMISSION STATS (Khusus Buyer, hasil kalkulasi tersimpan) --}}
            @auth
                @if(Auth::user()->isBuyer())
                    <section class="emission-stats">
                        <div class="stats-card">
                            <div class="stats-icon">
                                <svg viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M19,3H5C3.9,3,3,3.9,3,5v14c0,1.1,0.9,2,2,2h14c1.1,0,2-0.9,2-2V5C21,3.9,20.1,3,19,3z M9,17H7v-7h2V17z M13,17h-2V7h2V17z M17,17h-2v-4h2V17z"/>
                                </svg>
                            </div>
                            <div class="stats-content">
                                <div class="stats-label">Total Emisi Anda</div>
                                <div class="stats-value" id="total-emissions">0</div>
                                <div class="stats-unit">kg CO₂</div>
                            </div>
                        </div>

                        <div class="stats-card">
                            <div class="stats-icon">
                                <svg viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M12,2C8.13,2,5,5.13,5,9c0,5.25,7,13,7,13s7-7.75,7-13C19,5.13,15.87,2,12,2z M12,11.5c-1.38,0-2.5-1.12-2.5-2.5 s1.12-2.5,2.5-2.5s2.5,1.12,2.5,2.5S13.38,11.5,12,11.5z"/>
                                </svg>
                            </div>
                            <div class="stats-content">
                                <div class="stats-label">Ekuivalen</div>
                                <div class="stats-value" id="tree-equivalent">0</div>
                                <div class="stats-unit">Pohon</div>
                            </div>
                        </div>

                        <div class="stats-card stats-card-highlight">
                            <div class="stats-icon">
                                <svg viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M17,8C8,10,5.9,16.17,3.82,21.34L5.71,22L6.66,19.7C7.14,19.87,7.64,20,8,20C19,20,22,3,22,3C21,5,14,5.25,9,6.25C4,7.25,2,11.5,2,13.5C2,15.5,3.75,17.25,3.75,17.25C7,8,17,8,17,8Z"/>
                                </svg>
                            </div>
                            <div class="stats-content">
                                <div class="stats-label">Offset Dibutuhkan</div>
                                <div class="stats-value" id="offset-needed">0</div>
                                <div class="stats-unit">ton CO₂</div>
                            </div>
                        </div>
                    </section>
                @endif
            @endauth

            {{-- ===================================================== --}}
            {{-- SECTION: REKOMENDASI PERSONAL (Constraint + SAW biner) --}}
            {{-- ===================================================== --}}
            <section class="recommended-section mb-5" id="rekomendasi">
                <div class="recommended-header">
                    <h2 class="recommended-title">Rekomendasi Proyek untuk Anda</h2>
                    <p class="recommended-subtitle">
                        Dari {{ number_format($totalApproved) }} proyek yang disetujui, proyek di bawah ini
                        di-rank secara personal memakai Simple Additive Weighting (SAW) berdasarkan
                        preferensi kriteria Anda.
                    </p>
                </div>

                @auth
                    @if(Auth::user()->isBuyer())
                        @if(session('preference_updated'))
                            <div class="preference-flash" role="status">
                                Preferensi tersimpan — ranking di bawah sudah diperbarui dengan bobot baru Anda.
                            </div>
                        @endif

                        <div class="preference-layout">
                            {{-- Panel Preferensi Kriteria SAW (bobot biner 0/1) --}}
                            <form method="POST" action="{{ route('recommendation.preferences.update', $category ? ['category' => $category] : []) }}" class="preference-panel">
                                @csrf
                                @method('PATCH')
                                {{-- Nilai default 0 agar kriteria yang tidak dicentang tetap terkirim sebagai 0 --}}
                                <input type="hidden" name="importance[price]" value="0">
                                <input type="hidden" name="importance[vintage]" value="0">
                                <h3 class="preference-panel__title">Preferensi Kriteria (SAW)</h3>
                                <p class="preference-panel__hint">
                                    Aktifkan kriteria yang ingin Anda prioritaskan. Kriteria yang aktif
                                    diberi bobot 1, yang tidak aktif 0. Jika tidak ada yang aktif, bobot
                                    dibagi rata.
                                </p>

                                @foreach(\App\Services\SawRecommendationService::CRITERIA as $key => $criterion)
                                    @php
                                        $isEnabled = ($preference?->importance[$key] ?? 1) == 1;
                                        $weight = $sawWeights[$key] ?? null;
                                    @endphp
                                    <div class="preference-row">
                                        <div class="preference-row__label">
                                            <label for="pref-{{ $key }}">{{ $criterion['label'] }}</label>
                                            <small>{{ $criterion['description'] }}</small>
                                        </div>
                                        <label class="preference-toggle">
                                            <input type="checkbox" id="pref-{{ $key }}"
                                                   name="importance[{{ $key }}]" value="1"
                                                   @checked($isEnabled)>
                                            <span class="preference-toggle__track"><span class="preference-toggle__thumb"></span></span>
                                            <span class="preference-toggle__state">{{ $isEnabled ? 'Aktif' : 'Nonaktif' }}</span>
                                        </label>
                                        @if($weight !== null)
                                            <span class="preference-row__weight">bobot {{ number_format($weight * 100, 1) }}%</span>
                                        @endif
                                    </div>
                                @endforeach

                                <button type="submit" class="btn-action btn-action--primary preference-submit">
                                    Simpan Preferensi
                                </button>
                            </form>

                            {{-- Filter Kelompok (pilih 1): menyaring katalog & rekomendasi --}}
                            <form method="GET" action="{{ route('projects.index') }}" class="category-filter-panel">
                                @if($search)
                                    <input type="hidden" name="search" value="{{ $search }}">
                                @endif
                                <label for="category-filter">Kelompok Proyek</label>
                                <div class="category-filter-panel__row">
                                    <select id="category-filter" name="category">
                                        <option value="">Semua Kelompok</option>
                                        @foreach($availableCategories as $availableCategory)
                                            <option value="{{ $availableCategory }}" @selected($category === $availableCategory)>
                                                {{ $availableCategory }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn-action btn-action--secondary">Terapkan</button>
                                </div>
                                <p class="category-filter-panel__hint">
                                    Pilih satu kelompok untuk menyaring proyek. Jika lebih dari satu
                                    kelompok yang relevan, biarkan "Semua Kelompok".
                                </p>
                            </form>
                        </div>

                        {{-- Kartu Rekomendasi --}}
                        <ol class="recommendation-list">
                            @forelse($recommendedProjects as $project)
                                @php
                                    $sawScore = $project->getAttribute('saw_score');
                                @endphp
                                <li class="recommendation-item">
                                    <div class="recommendation-item__rank" aria-label="Peringkat {{ $project->saw_rank }}">
                                        #{{ $project->saw_rank }}
                                    </div>
                                    <div class="recommendation-item__body">
                                        <div class="recommendation-item__head">
                                            <h3 class="recommendation-item__title">{{ $project->name }}</h3>
                                            <span class="recommendation-item__score" title="Skor SAW (0–1)">
                                                SAW {{ $sawScore !== null ? number_format((float) $sawScore, 3, ',', '.') : '-' }}
                                            </span>
                                        </div>

                                        <div class="recommendation-item__facts">
                                            @if($project->project_code)
                                                <span>ID: {{ $project->project_code }}</span>
                                            @endif
                                            <span>Kelompok: {{ $project->category }}</span>
                                            <span>
                                                Lokasi: {{ $project->location ?? '-' }}
                                            </span>
                                            <span>Standar: {{ $project->standard ?? '-' }}</span>
                                            <span>Vintage: {{ $project->vintage_year ?? '-' }}</span>
                                        </div>

                                        @if(!empty($project->saw_reasons))
                                            <ul class="recommendation-reasons">
                                                @foreach($project->saw_reasons as $reason)
                                                    <li>{{ $reason }}</li>
                                                @endforeach
                                            </ul>
                                        @endif

                                        <div class="recommendation-item__footer">
                                            <a href="{{ route('projects.show', $project->id) }}" class="btn-action btn-action--primary">
                                                Detail Proyek
                                            </a>
                                            @if($project->price_per_ton !== null)
                                                <span class="recommendation-item__price">
                                                    Rp {{ number_format((float) $project->price_per_ton, 0, ',', '.') }} / ton CO₂
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </li>
                            @empty
                                <li class="recommendation-empty">
                                    Belum ada proyek yang layak direkomendasikan
                                    @if($category) untuk kelompok "{{ $category }}" @endif
                                    saat ini.
                                </li>
                            @endforelse
                        </ol>
                    @else
                        <div class="recommendation-cta">
                            <p>
                                Masuk sebagai <strong>buyer</strong> untuk melihat rekomendasi proyek
                                yang dipersonalisasi berdasarkan preferensi Anda.
                            </p>
                            <a href="{{ route('login') }}" class="btn-action btn-action--secondary">Masuk</a>
                        </div>
                    @endif
                @endauth

                @guest
                    <div class="recommendation-cta">
                        <p>
                            <a href="{{ route('login') }}">Masuk</a> sebagai buyer untuk melihat rekomendasi
                            proyek yang dipersonalisasi berdasarkan preferensi Anda.
                        </p>
                    </div>
                @endguest
            </section>

            {{-- SECTION: SEARCH & SORT (Katalog) --}}
            <form method="GET" action="{{ route('projects.index') }}" class="search-sort-section" role="search">
                <div class="search-box">
                    <svg class="search-icon" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M15.5,14H14.71L14.43,13.73C15.41,12.59,16,11.11,16,9.5C16,5.91,13.09,3,9.5,3S3,5.91,3,9.5S5.91,16,9.5,16 C11.11,16,12.59,15.41,13.73,14.43L14,14.71V15.5L19,20.49L20.49,19L15.5,14z M9.5,14C7.01,14,5,11.99,5,9.5S7.01,5,9.5,5 S14,7.01,14,9.5S11.99,14,9.5,14z"/>
                    </svg>
                    <input type="search" class="search-input" id="search-input" name="search"
                           value="{{ request('search') }}"
                           placeholder="Cari proyek berdasarkan nama, lokasi, atau kategori...">
                </div>
                <div class="sort-box">
                    <select class="sort-select" id="sort-select" name="sort" aria-label="Urutkan proyek">
                        <option value="relevance" @selected(request('sort', 'relevance') === 'relevance')>Relevansi</option>
                        <option value="price-low" @selected(request('sort') === 'price-low')>Harga Terendah</option>
                        <option value="price-high" @selected(request('sort') === 'price-high')>Harga Tertinggi</option>
                        <option value="vintage" @selected(request('sort') === 'vintage')>Vintage Terbaru</option>
                    </select>
                </div>
                @if($category)
                    <input type="hidden" name="category" value="{{ $category }}">
                @endif
                <button type="submit" class="btn-action btn-action--primary search-submit">Cari</button>
            </form>

            {{-- SECTION: KATALOG PROYEK UTAMA --}}
            <section class="projects-grid-section all-projects-section">
                <div class="recommended-header">
                    <h2 class="recommended-title">
                        Semua Proyek Carbon Offset
                    </h2>
                    <p class="recommended-subtitle">
                        Jelajahi proyek carbon offset (IDTBS) untuk menyeimbangkan emisi karbon Anda.
                    </p>
                </div>

                <div class="projects-grid row g-4" id="projects-grid">
                    @forelse($projects as $project)
                        <div class="col-md-6 col-lg-4" data-project-id="{{ $project->id }}">
                            <div class="project-card">

                                <div class="project-card__headband">
                                    <span class="project-card__category">{{ $project->category }}</span>
                                    @if($project->project_code)
                                        <span class="project-card__code">{{ $project->project_code }}</span>
                                    @endif
                                </div>

                                <div class="project-card__body">
                                    <div class="project-card__company">{{ $project->company_name ?? 'CAMAR' }}</div>

                                    <h3 class="project-card__title" line-clamp-2>{{ $project->name }}</h3>

                                    <div class="project-location">
                                        <i class="fas fa-map-marker-alt"></i>
                                        {{ $project->location ?? $project->country ?? '-' }}
                                    </div>

                                    <p class="project-card__description">{{ Str::limit($project->description, 100) }}</p>

                                    <div class="project-card__meta">
                                        <div class="project-duration-wrapper">
                                            <span class="duration-icon">📅 </span>
                                            @if($project->vintage_year)
                                                <span class="project-duration">Vintage {{ $project->vintage_year }}</span>
                                            @else
                                                <span class="project-duration">-</span>
                                            @endif
                                        </div>
                                        @if($project->standard)
                                            <span class="project-card__standard">{{ $project->standard }}</span>
                                        @endif
                                    </div>

                                    <div class="project-card__meta">
                                        <span class="project-card__capacity">
                                            Umur: {{ number_format($project->age, 1) }} tahun
                                        </span>
                                    </div>

                                    <div class="project-card__meta">
                                        @if($project->price_per_ton !== null)
                                            <span class="project-card__price">Rp {{ number_format((float) $project->price_per_ton, 0, ',', '.') }} / ton</span>
                                        @else
                                            <span class="project-card__price project-card__price--open">Harga belum tersedia</span>
                                        @endif
                                    </div>
                                </div>

                                <div class="project-card__footer">
                                    @guest
                                        <a href="{{ route('projects.show', $project->id) }}" class="btn-action btn-action--guest">Detail</a>
                                    @else
                                        @if(Auth::user()->isBuyer())
                                            @if($project->price_per_ton !== null)
                                                <a href="{{ route('projects.show', $project->id) }}" class="btn-action btn-action--primary">Pilih Paket</a>
                                            @else
                                                <a href="{{ route('projects.show', $project->id) }}" class="btn-action btn-action--secondary">Lihat Detail</a>
                                            @endif
                                        @endif
                                    @endif
                                    @if($project->price_per_ton !== null)
                                        <span class="project-card__status project-card__status--market">Tersedia</span>
                                    @else
                                        <span class="project-card__status project-card__status--registry">Segera</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="col-12 text-center py-5">
                            <div class="projects-empty"><p>Belum ada proyek yang tersedia saat ini.</p></div>
                        </div>
                    @endforelse
                </div>
            </section>

            {{-- SECTION: PAGINATION --}}
            <section class="pagination-section">
                {{ $projects->links() }}
            </section>

        </div>
    </main>
@endsection

@push('styles')
<style>
    .preference-toggle {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        user-select: none;
    }
    .preference-toggle input { position: absolute; opacity: 0; width: 0; height: 0; }
    .preference-toggle__track {
        width: 42px; height: 24px;
        background: #cbd5e1; border-radius: 999px;
        position: relative; transition: background .2s ease; flex: 0 0 auto;
    }
    .preference-toggle__thumb {
        position: absolute; top: 3px; left: 3px;
        width: 18px; height: 18px; background: #fff;
        border-radius: 50%; transition: transform .2s ease;
        box-shadow: 0 1px 2px rgba(0,0,0,.2);
    }
    .preference-toggle input:checked + .preference-toggle__track { background: var(--green-600, #1a7f4b); }
    .preference-toggle input:checked + .preference-toggle__track .preference-toggle__thumb { transform: translateX(18px); }
    .preference-toggle__state { font-size: 12px; color: #6b7280; min-width: 60px; }
    .preference-row { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 14px; }
    .preference-row__label { display: flex; flex-direction: column; gap: 2px; }
    .preference-row__weight { font-size: 12px; color: #6b7280; white-space: nowrap; }
</style>
@endpush
