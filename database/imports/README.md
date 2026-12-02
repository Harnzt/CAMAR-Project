# Dataset Proyek Carbon Offset — File Impor SQL

## Sumber

| Properti | Nilai |
| --- | --- |
| File sumber | `Data Proyek Terbaru.xlsx` (Sheet2) |
| Jumlah baris | **10 proyek** Indonesia (IDTBS) |
| Basis dataset | Proyek karbon Indonesia dari IDTBS |
| Harga | `Harga (IDR/ton)` — disimpan di kolom `price_per_ton` |

Dataset ini menggantikan dataset lama (193 proyek Gold Standard).
Setiap baris sudah disetujui (`verification_status = 'approved'`),
sehingga seluruh proyek **dapat langsung dibeli** tanpa batas stok.

## Pemetaan kolom

| Kolom Excel | Kolom `projects` |
| --- | --- |
| Nomor | `project_code` (**UNIQUE** — kunci idempotensi impor) |
| Nama Proyek | `name` |
| Lokasi | `location` |
| Penanggung Jawab | `company_name` |
| Kelompok | `category` |
| Harga (IDR) | `price_per_ton` |
| Tahun Vintage (tahun pertama) | `vintage_year` |
| Deskripsi | `description` |
| — | `verification_status` = `approved` |

## Properti file `projects_dataset.sql`

- **UTF-8** (`SET NAMES utf8mb4`), escaping MySQL: tanda kutip tunggal
  digandakan, newline/tab dalam teks diratakan menjadi spasi.
- **INSERT IGNORE** dengan key `project_code` UNIQUE → **import ulang aman**
  (idempotent): baris yang sudah ada dilewati, baris baru ditambahkan.
- `created_at`/`updated_at` memakai `CURRENT_TIMESTAMP`
  (valid di MySQL dan SQLite).

## Cara impor (manual, phpMyAdmin)

1. Pastikan struktur skema sudah dimigrasi (`php artisan migrate`).
   File SQL ini **hanya data**, bukan struktur.
2. phpMyAdmin → database `camar_db` → tab **Import** → pilih
   `projects_dataset.sql` → Go.
3. Verifikasi: `SELECT COUNT(*) FROM projects WHERE project_code IS NOT NULL;` → 10.

## Catatan

Dataset juga tersedia sebagai seeder: `database/seeders/ProjectSeeder.php`
(idempoten berdasarkan `project_code`). Jalankan `php artisan db:seed`
untuk memuatnya, atau `php artisan db:seed --class=ProjectSeeder` untuk
hanya proyek saja.
