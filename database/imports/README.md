# Dataset Proyek Carbon Offset — File Impor SQL

## Sumber

| Properti | Nilai |
| --- | --- |
| File sumber | `CAMAR_Eligible_Supply_2021plus_harga.xlsx` |
| Sheet | `Sheet1` |
| Jumlah baris | **193 proyek** (Gold Standard Certified, semua memiliki harga terbuka) |
| Basis dataset | Voluntary Registry Offsets Database — subset "Eligible Supply 2021+" dengan kolom harga |
| Harga | `Harga per ton (USD/tCO2e)` dari Gold Standard Marketplace |

Sheet utama workbook (`Eligible Supply 2021+`, 3.513 baris × 173 kolom) adalah
dataset penuh; `Sheet1` adalah subset terpilih yang dipakai aplikasi. Kolom-kolom
vintage duplikat pada workbook (`1996.1`, `1996.2`, `1996.3`) sengaja diabaikan —
hanya `First Year of Project (Vintage)` yang dipakai.

## Pemetaan kolom

| Kolom Excel | Kolom `projects` | Catatan |
| --- | --- | --- |
| Project ID | `project_code` | **UNIQUE** — mekanisme keunikan & idempotensi impor |
| Project Name | `name` | |
| Project Developer | `company_name` | |
| Scope | `category` | 5 scope hadir di subset: Household & Community (175), Renewable Energy (12), Forestry & Land Use (3), Waste Management (2), Agriculture (1) |
| Country | `location` & `country` | kolom State/Site Location 100% null di subset → tidak dipetakan |
| Voluntary Registry | `registry` | kode: `GOLD` |
| Voluntary Status | `registry_status` | di subset: `Gold Standard Certified Project` |
| Type | `project_type` | |
| Reduction / Removal | `reduction_removal` | |
| Methodology / Protocol | `methodology` | 52,3% null di subset → disimpan null |
| Region | `region` | |
| Total Credits Issued/Retired/Remaining | `credits_issued`/`credits_retired`/`credits_remaining` | |
| First Year of Project (Vintage) | `vintage_year` | |
| Estimated Annual Emission Reductions | `estimated_annual_reductions` | |
| Certifications | `certifications` | 5,2% null di subset → netral pada SAW |
| Project Description | `description` | |
| Eligible Supply 2021+ (tCO2e) | `eligible_supply` | > 0 untuk semua 193 baris |
| Harga per ton (USD/tCO2e) | `price_per_ton_usd` | $8–$52 di subset |
| Sumber Harga | `price_source` | |
| Catatan Harga | `price_notes` | |
| — | `verification_status` | di-set `approved` (dataset sudah lewat cleaning & seleksi eligible supply) |
| — | `price_per_ton` | `NULL` untuk baris impor (harga legacy dalam IDR hanya untuk proyek marketplace CAMAR) |
| — | `stock_available` | `0` untuk baris impor (hanya direkomendasikan, belum dijual via CAMAR) |

## Properti file `projects_dataset.sql`

- **UTF-8** (`SET NAMES utf8mb4`), escaping MySQL: backslash digandakan, tanda kutip
  tunggal digandakan, newline/tab dalam teks diratakan jadi spasi.
- **INSERT IGNORE** dengan key `project_code` UNIQUE → **import ulang aman**
  (idempotent): baris yang sudah ada dilewati, baris baru ditambahkan.
- Batch **100 baris per statement** → ukuran file ≈ 0,23 MB, jauh di bawah limit
  upload phpMyAdmin (default `upload_max_filesize` 2 MB).
- `created_at`/`updated_at` memakai `CURRENT_TIMESTAMP` (valid di MySQL dan SQLite).
- Diikuti 2 statement `UPDATE` idempotent untuk normalisasi 4 proyek legacy
  (kategori lama → taksonomi dataset, `eligible_supply` dari `stock_available`,
  `country='Indonesia'`).

## Cara impor (manual, phpMyAdmin)

1. Pastikan struktur skema sudah dimigrasi (`php artisan migrate`) —
   file SQL ini **hanya data**, bukan struktur.
2. phpMyAdmin → database `camar_db` → tab **Import** → pilih `projects_dataset.sql` → Go.
3. Verifikasi: `SELECT COUNT(*) FROM projects WHERE project_code IS NOT NULL;` → 193.

## Regenerasi

```bash
python database/imports/generate_projects_sql.py [path_xlsx]
```

Script membaca sheet `Sheet1` workbook sumber dan menulis ulang
`projects_dataset.sql` (baris duplik/null `Project ID` dilewati dan dilaporkan).
