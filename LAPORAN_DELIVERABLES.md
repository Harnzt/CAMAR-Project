# Laporan Deliverables — Sistem Rekomendasi Proyek Carbon Offset Individual (SAW)

**Proyek:** CAMAR — Carbon Marketplace
**Tanggal:** 27 November 2026
**Status:** Selesai — seluruh suite test hijau (180 test / 791 assertion)

---

## Ringkasan arah baru

Alur sistem: **Carbon Calculator → hasil emisi tersimpan → preferensi kriteria per user (skala 1–5) → Rule-Based Filtering → Personalized SAW → Filter kategori (maks. 5 per kategori) → UI rekomendasi (tanpa gambar proyek).**

Tidak ada agregasi batch, tidak ada procurement/alokasi, tidak ada ranking global.

---

## 21 Poin Deliverables

### 1. Sistem rekomendasi individual terimplementasi end-to-end
Pipeline lengkap sesuai arah baru berjalan: kalkulator emisi (hasil tersimpan) → panel preferensi 5 kriteria (slider 1–5) → rule-based filtering → SAW personal per user → filter kategori (maks. 5 per kategori) → daftar rekomendasi top-5 di halaman `/proyek` dan konteks SAW di halaman detail `/projects/{id}`.

### 2. Sistem pengadaan batch lama disidel dengan bersih
Implementasi batch tersimpan utuh sebagai `git stash` (`stash@{0}` — "implementasi model dengan sistem batch"); 5 tabel `procurement_*` di-drop dari database dev; 2 izin pengadaan (id 10–11, bahasa Indonesia) beserta 5 link `role_permissions` dihapus. Tidak ada sisa kode batch di codebase aktif.

### 3. Dataset proyek diidentifikasi dan diaudit
Sumber: `Sheet1` workbook `CAMAR_Eligible_Supply_2021plus_harga.xlsx` — **193 proyek Gold Standard Certified Project**, seluruhnya memiliki harga terbuka ($8–$52 per ton CO₂e). Audit kolom: 5 scope hadir (Household & Community 175, Renewable Energy 12, Forestry & Land Use 3, Waste Management 2, Agriculture 1); kolom State/Site Location/Verifier/Website 100% null sehingga kriteria lokasi efektif level negara; 10% methodology dan 5% certifications null (ditangani netral di SAW).

### 4. File impor SQL memenuhi seluruh ketentuan
`database/imports/projects_dataset.sql` (±0,23 MB — jauh di bawah limit upload phpMyAdmin):
- **UTF-8** (`SET NAMES utf8mb4`), teks seperti `Türkiye` utuh (tertest);
- Escaping MySQL: backslash digandakan, tanda kutip tunggal digandakan, newline/tab diratakan;
- Kolom null ditulis `NULL` eksplisit (methodology, certifications, dll.);
- **Project ID unik** → kolom `project_code` ber-UINDEX;
- **Re-import aman (idempoten)**: `INSERT IGNORE` ber-key `project_code` — test membuktikan import 2× tetap 193 baris;
- Batch 100 baris per statement; `CURRENT_TIMESTAMP` (valid MySQL & SQLite);
- File hanya berisi **data** — struktur dibuat lewat migration (poin 5), tanpa entri manual.

### 5. Migration struktur lengkap
- `2026_11_27_000001_add_recommendation_columns_to_projects_table.php` — ekstensi tabel `projects` (bukan tabel duplikat): `project_code` (unique nullable), `registry`, `registry_status`, `project_type`, `reduction_removal`, `region`, `country`, `credits_issued/retired/remaining`, `vintage_year`, `estimated_annual_reductions`, `certifications`, `eligible_supply` (16,3), `price_per_ton_usd` (10,2), `price_source`, `price_notes`; `price_per_ton` (IDR legacy) dibuat nullable.
- `2026_11_27_000002_create_user_project_preferences_table.php` — 1 baris per user, kolom `importance` (JSON array).

### 6. Rule-Based Filtering sebelum SAW, terdokumentasi
`App\Services\ProjectEligibilityService` menetapkan aturan kelayakan yang jelas (bukan preferensi):
- **R1 — Status aktif:** `registry_status` tidak boleh termasuk status non-aktif (Withdrawn, Terminated, Canceled, Rejected by Administrator, On Hold); `verification_status` bila ada harus `approved`. Nilai null (proyek legacy) tetap lolos.
- **R2 — Supply tersedia:** `eligible_supply > 0`.
- **R3 — Atribut wajib:** nama, kategori, dan negara/lokasi harus ada.

**Data hilang ≠ eksklusi:** preferensi atau data opsional user/proyek yang kosong tidak menggugurkan kelayakan (kriteria SAW menanganinya sebagai nilai netral). Setiap proyek yang keluar dilaporkan dengan daftar alasan per aturan (available via `prepare()['report']`, terdokumentasi di PHPDoc service).

### 7. Preferensi 1–5 per user: disimpan, individual, updatable, re-ranking
- Endpoint `POST /recommendation/preferences` (auth + role buyer) dengan `UpdateProjectPreferenceRequest`: 5 kunci wajib, integer, `between:1,5`, pesan error berbahasa Indonesia;
- **Individual per user, tidak pernah dirata-ratakan** — bobot dihitung dari baris preferensi user yang bersangkutan saja;
- Simpan ke-2 memperbarui baris yang sama (1 baris/user, teruji);
- **Re-ranking terjadi sesaat setelah simpan** — halaman tujuan langsung menampilkan urutan baru dengan bobot baru (teruji: buyer A berubah peringkat setelah menyimpan, buyer B tidak terpengaruh);
- Formula bobot: `w_j = p_j / Σp_j` (jumlah = 1, teruji); clamp 0→1 / 99→5; kunci hilang → default 3; tanpa baris preferensi → bobot setara 0,2 (teruji).

### 8. Metode SAW sesuai spesifikasi
`App\Services\SawRecommendationService` membangun decision matrix langsung dari data DB dengan 5 kriteria:
| Kriteria | Tipe | Sourcing data |
| --- | --- | --- |
| quality | benefit (ordinal) | jumlah token `certifications` |
| standard | benefit (ordinal) | tier registry: GOLD 4 > VCS 3 > CAR/ACR 2 > ISO/ART 1 |
| price | **cost** | `price_per_ton_usd` |
| location | benefit (0/1) | kecocokan token alamat user (country/province/regency/district/address) vs `country`/`location`/`region` proyek |
| supply | benefit | `eligible_supply` |

Normalisasi: benefit `x/max`, cost `min/x`; skor `V_i = Σ w_j·r_ij`; ranking descending. **Scope/kategori bukan kriteria SAW — hanya filter** (poin 10).

### 9. Penanganan kasus tepi SAW aman (teruji satu per satu)
- Kriteria null (satu proyek) → netral **0,5**, tidak dieksklusi;
- Kolom seluruhnya null → semua kandidat 0,5;
- Nilai identik pada kolom → semua kandidat 1,0 (tidak ada pembagian nol);
- Cost dengan `min ≤ 0` → 0 (divisi aman); benefit dengan `max ≤ 0` → 0;
- Himpunan eligible kosong → ranking kosong, bobot tetap valid (Σ=1);
- Kandidat tunggal → peringkat 1;
- Seri skor → tie-break deterministik (supply desc → project_code asc → id asc), teruji.

### 10. Filter kategori/scope sebagai penyaring hasil, maks. 5 per kategori
Filter diterapkan **setelah** normalisasi & ranking pada seluruh himpunan (sehingga skor tetap kontekstual), hasil dibatasi maksimal 5 proyek per kategori terpilih. Daftar kategori yang tersedia berasal dari proyek eligible di DB (bukan hardcoded). Teruji: 7 proyek satu kategori → hanya 5 tampil; kategori kecil → semua tampil.

### 11. UI rekomendasi tanpa gambar proyek
- Halaman `/proyek` — rekomendasi: panel preferensi (5 slider 1–5 + bobot saat ini), form filter kategori, daftar top-5 teks murni — kartu berisi **peringkat (#n), nama, ID proyek, kategori, negara, standar, vintage, supply, skor SAW (3 desimal), ringkasan alasan, dan harga**;
- Halaman `/proyek` — katalog di bawah rekomendasi: kini menampilkan **himpunan yang sama dengan rekomendasi** (seluruh proyek eligible, bukan hanya 4 proyek legacy berstok) — kartu headband tanpa gambar berisi kategori, `project_code`, perusahaan, lokasi, deskripsi, durasi/vintage, standar, supply (ton CO₂e), dan harga (Rp legacy atau **USD harga terbuka**); aksi adaptif: "Pilih Paket" hanya untuk proyek yang benar-benar bisa dibeli (stok > 0 + harga IDR), sisanya "Lihat Detail" + badge "Proyek registry" vs "Tersedia di CAMAR"; sort harga memakai `price_per_ton_usd` (null selalu di akhir), sort kapasitas memakai `eligible_supply`, pencarian mencakup kolom `country`;
- Halaman detail `/projects/{id}`: hero teks (gradien, tanpa `<img>` proyek), meta adaptif (dataset: standar + **Supply Registry** + vintage; legacy: stok tersedia), harga IDR (legacy) atau **Harga Terbuka per Ton (USD)** + sumber harga, panel "Posisi Proyek Ini untuk Anda" (skor SAW + peringkat + alasan, hanya bila proyek eligible); proyek dataset tanpa stok marketplace mendapat pesan informatif "belum tersedia di marketplace CAMAR" (bukan "stok habis" yang misleading), proyek legacy stok 0 tetap menampilkan pesan stok habis;
- Test menjamin tidak ada `placeholder-project.jpg`, tidak ada `project-card__image`/`project-gallery`/`heroImg`, dan tidak ada `<img>` yang mereferensikan gambar proyek pada kedua halaman.

### 12. Kalkulator: hasil tersimpan dipakai ulang, tidak hilang antar halaman
`ProjectController::index` dan layanan rekomendasi memakai `EmissionCalculation` terakhir milik user (reuse hasil tersimpan); formula kalkulator tidak diubah; `calculator.js` memperbarui label menjadi "skor SAW" (bukan "% cocok") — navigasi antar halaman tidak menghapus hasil.

### 13. Chatbot Cami mengikuti model baru
Penjelasan rekomendasi (`recommendation_explanation_request`) kini menjawab dengan payload SAW: `eligible` (bool) + `saw` (skor, peringkat, alasan, bobot per kriteria) — proyek non-eligible dijelaskan "terfilter oleh aturan", bukan diberi skor fiktif. Kartu proyek menampilkan "Skor SAW 0,800 · Peringkat #n" dan persentase bobot per kriteria dinamis (menyingkirkan breakdown 35/25/20/10/10 lama). Harga USD terbuka ditampilkan bila harga IDR tidak ada. `simulateOffsetPurchase` dibatasi proyek *purchasable* (stok > 0 + harga IDR) sehingga proyek dataset tidak pernah masuk alur pembelian simulasi. Test unit & feature chatbot hijau.

### 14. Kontrak API mobile v1 tetap terjaga
Bentuk `ProjectResource` (API buyer/mobile) tidak diubah; proyek hasil impor mengalir melalui endpoint yang sama dengan `price_per_ton` null-safe — aturan "tanpa gambar" hanya berlaku untuk UI pembeli web. Test API existing lulus tanpa modifikasi.

### 15. Tanpa hardcoding
Tidak ada proyek, user, preferensi, skor, ranking, atau daftar kategori yang dihardcode di service/controller/view. Semua berasal dari DB + preferensi user; satu-satunya konstanta adalah taksonomi 10 scope dataset (nilai `Project::CATEGORIES`, berasal dari dataset) dan tier ordinal kriteria SAW (determinasi metode, didokumentasikan di PHPDoc).

### 16. Personalisasi: dua user berbeda mendapat ranking berbeda (A ≠ B)
Teruji di level unit (weight 5 pada price vs pada quality membalik urutan dua proyek) dan level feature (buyer yang menyimpan preferensi kualitas-dominan diperingkatkan ulang ke proyek premium, buyer lain tetap di proyek murah) — preferensi tidak pernah dirata-ratakan antar user.

### 17. Test impor data
`tests/Feature/ProjectsDatasetSqlTest.php` menjalankan file SQL aktual pada SQLite in-memory: 193 baris terimpor; 193 `project_code` unik; **re-import idempoten**; seluruh kolom yang dibutuhkan pipeline (supply>0, harga USD, negara, nama, status approved) lengkap; UTF-8 terjaga (`Türkiye`, GS436); normalisasi 4 proyek legacy (kategori lama → taksonomi dataset, `eligible_supply` dari `stock_available`, `country='Indonesia'`).

### 18. Test suite lengkap & lulus
**180 test / 791 assertion, 0 gagal** (Pest v4, `php artisan test`), mencakup seluruh kategori test yang disyaratkan:
- Impor data (poin 17);
- Filtering (R1–R3 + laporan eksklusi; `ProjectEligibilityServiceTest`);
- SAW (`SawRecommendationServiceTest`: 15 kasus — normalisasi benefit/cost, null, identik, tepi, bobot, tie-break, alasan, personalisasi, filter kategori);
- Personalisasi A≠B (unit + feature);
- Filter kategori top-5 (unit + feature halaman);
- UI tanpa gambar (feature halaman + katalog);
- Integrasi (facade `ProjectRecommendationService`, halaman rekomendasi, preferensi, chatbot, kalkulator).

### 19. Fitur existing tidak rusak
Full suite hijau mencakup katalog proyek, kalkulator emisi, keranjang/pesanan/verifikasi, peran & izin, dashboard buyer, chatbot Cami, dan API mobile v1 — semua lulus tanpa regresi.

### 20. Kualitas kode & konvensi
`vendor/bin/pint --dirty` bersih; validasi via Form Request (pesan Indonesia); relasi & scope Eloquent (`scopeEligible`, `projectPreference()` HasOne); constructor property promotion; tipe return eksplisit; tidak ada folder dasar baru; tidak ada perubahan dependensi.

### 21. Database dev & dokumentasi siap serah
Database `camar_db`: **197 proyek** (193 dataset + 4 legacy ternormalisasi), 0 duplikat `project_code`, seluruhnya lolos aturan kelayakan. Dokumentasi dataset & tata cara impor tersedia di `database/imports/README.md` (pemetaan kolom, properti file SQL, langkah impor phpMyAdmin, verifikasi, dan regenerasi via `python database/imports/generate_projects_sql.py`).

---

## File baru/utuh utama (referensi)

| Area | File |
| --- | --- |
| Migration | `database/migrations/2026_11_27_000001_add_recommendation_columns_to_projects_table.php`, `2026_11_27_000002_create_user_project_preferences_table.php` |
| Data | `database/imports/projects_dataset.sql`, `database/imports/generate_projects_sql.py`, `database/imports/README.md` |
| Model | `app/Models/Project.php` (ekstensi + `scopeEligible`), `app/Models/UserProjectPreference.php`, `app/Models/User.php` (`projectPreference()`) |
| Service | `app/Services/ProjectEligibilityService.php`, `app/Services/SawRecommendationService.php`, `app/Services/ProjectRecommendationService.php`, `app/Services/ChatbotInformationService.php` (update) |
| HTTP | `app/Http/Controllers/ProjectController.php`, `app/Http/Controllers/ProjectPreferenceController.php`, `app/Http/Requests/UpdateProjectPreferenceRequest.php`, `app/Http/Requests/Project/IndexProjectRequest.php` (update) |
| View | `resources/views/main_page/projects/projects.blade.php`, `.../show.blade.php`, `resources/views/main_page/buyer-dashboard/dashboard-buyer.blade.php` (update) |
| Aset | `public/css/projects.css`, `public/css/show.css`, `public/js/chatbot.js`, `public/js/calculator.js` (update) |
| Test | `tests/Unit/SawRecommendationServiceTest.php`, `tests/Unit/ProjectEligibilityServiceTest.php`, `tests/Unit/ProjectRecommendationServiceTest.php` (rewrite), `tests/Feature/RecommendationPreferencesTest.php`, `tests/Feature/ProjectRecommendationPageTest.php`, `tests/Feature/ProjectsDatasetSqlTest.php`, `tests/Unit/ChatbotInformationServiceTest.php` (update), `tests/Feature/ProjectCatalogTest.php` (update) |
