-- ============================================================
-- CAMAR - Import Dataset Proyek Carbon Offset
-- Sumber : Data Proyek Terbaru.xlsx (Sheet2) — 10 proyek Indonesia
--          dari IDTBS (Indonesian Tradable Carbon Certificate
--          Scheme / Indonesian Trading System for Carbon).
-- Kolom  : Nomor -> project_code, Nama Proyek -> name,
--          Lokasi -> location, Penanggung Jawab -> company_name,
--          Kelompok -> category, Harga (IDR) -> price_per_ton,
--          Tahun Vintage (tahun pertama) -> vintage_year,
--          Deskripsi -> description.
-- Semuanya disetujui (verification_status = 'approved') sehingga
-- otomatis dapat dibeli; tidak ada batasan stok.
-- Unik   : project_code (UNIQUE) + INSERT IGNORE -> import ulang aman.
-- Catatan: dataset menggantikan dataset 193 baris lama; seeders
--          (ProjectSeeder) dan file ini harus sinkron.
-- ============================================================
SET NAMES utf8mb4;

INSERT IGNORE INTO projects (project_code, name, company_name, location, category, price_per_ton, vintage_year, description, registry, verified_emission_reduction, verification_status, created_at, updated_at)
VALUES
('SPE-10-PR-VI-2023-14464', 'Lahendong U5&6', 'Pertamina Geothermal', 'Sulawesi Utara', 'IDTBS-RE', 120000, 2016, 'Pembangkit Listrik Tenaga Panas Bumi (PLTP) Lahendong unit 5 dan 6 di Sulawesi Utara. Proyek panas bumi milik Pertamina Geothermal yang menghasilkan listrik dari sumber energi terbarukan, menggantikan pembangkit fosil dan menurunkan emisi CO2 secara signifikan.', 'SRN PPI', 0, 'approved', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
('SPE-11-PR-V-2023-10867', 'Muara Karang', 'PLN Nusantara Power', 'DKI Jakarta', 'IDTBS / IDTBSA', 78000, 2022, 'Pembangkit listrik tenaga gas (PLTGU) Muara Karang di DKI Jakarta yang dioperasikan PLN Nusantara Power. Pembangkit gas yang beroperasi lebih efisien dan rendah emisi dibandingkan pembangkit berbahan bakar batu bara.', 'SRN PPI', 0, 'approved', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
('SPE-10-PR-X-2023-16887', 'PLTM Gunung Wugul', 'PLN Indonesia Power', 'Jawa Tengah', 'IDTBS-RE / IDTBSA-RE', 120000, 2021, 'Pembangkit Listrik Tenaga Mikrohidro (PLTM) Gunung Wugul di Jawa Tengah. Pembangkit skala kecil berbasis energi air yang menghasilkan listrik rendah karbon dan berkelanjutan.', 'SRN PPI', 0, 'approved', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
('SPE-11-PR-IV-2024-17421', 'Priok Blok 4', 'PLN Indonesia Power', 'DKI Jakarta', 'IDTBS / IDTBSA', 78000, 2021, 'Pembangkit listrik tenaga gas Priok Blok 4 di DKI Jakarta oleh PLN Indonesia Power. Operasi pembangkit gas efisien menurunkan intensitas emisi per kWh listrik yang dihasilkan.', 'SRN PPI', 0, 'approved', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
('SPE-11-PR-VI-2024-22454', 'Grati Blok 2', 'PLN Indonesia Power', 'Jawa Timur', 'IDTBS / IDTBSA', 78000, 2021, 'Pembangkit listrik tenaga gas Grati Blok 2 di Jawa Timur. Proyek efisiensi pembangkitan gas yang mengurangi emisi CO2 pada pasokan listrik Jawa-Bali.', 'SRN PPI', 0, 'approved', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
('SPE-11-PR-VI-2024-16141', 'Muara Tawar Blok 2', 'PLN Nusantara Power', 'Jawa Barat', 'IDTBS / IDTBSA', 78000, 2023, 'Pembangkit listrik tenaga gas Muara Tawar Blok 2 di Jawa Barat. Pembangkit gas yang beroperasi lebih bersih dibandingkan pembangkit fosil setaranya.', 'SRN PPI', 0, 'approved', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
('SPE-10-PR-VI-2024-20755', 'Sumbagut 2', 'PLN Nusantara Power', 'Sumatera Utara', 'IDTBS', 78000, 2021, 'Proyek Sumbagut 2 di Sumatera Utara. Proyek kelistrikan yang mengurangi emisi gas rumah kaca melalui efisiensi dan sumber energi yang lebih bersih.', 'SRN PPI', 0, 'approved', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
('SPE-10-PR-VI-2024-18003', 'POME Biogas', 'PTPN IV', 'Riau', 'IDTBS', 120000, 2021, 'Proyek biogas dari limbah cair kelapa sawit (POME) milik PTPN IV di Riau. Gas metana yang sebelumnya dilepaskan ke atmosfer dimanfaatkan untuk menghasilkan energi, sehingga mengurangi emisi metana dan CO2.', 'SRN PPI', 0, 'approved', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
('SPE-10-PR-V-2023-10134', 'Sukadamai', 'Nagata Bio Energi', 'Kalimantan Selatan', 'IDTBS-RE', 120000, 2021, 'Proyek energi biomassa Sukadamai di Kalimantan Selatan oleh Nagata Bio Energi. Pemanfaatan biomassa sebagai sumber energi terbarukan yang mengurangi emisi dibandingkan bahan bakar fosil.', 'SRN PPI', 0, 'approved', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
('SPE-11-PR-IV-2024-17641', 'PLTM Saptosari', 'PLN Indonesia Power', 'Yogyakarta', 'IDTBS', 120000, 2022, 'Pembangkit Listrik Tenaga Mikrohidro (PLTM) Saptosari di Yogyakarta. Pembangkit mikrohidro yang memasok listrik ramah lingkungan untuk masyarakat sekitar.', 'SRN PPI', 0, 'approved', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP);
