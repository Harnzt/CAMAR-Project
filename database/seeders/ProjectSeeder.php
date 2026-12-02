<?php

namespace Database\Seeders;

use App\Models\Project;
use Illuminate\Database\Seeder;

/**
 * Dataset proyek offsets CARBON (10 proyek Indonesia — sumber: IDTBS,
 * "Data Proyek Terbaru.xlsx"). Dataset ini menggantikan dataset lama.
 *
 * Pemetaan kolom spreadsheet -> tabel `projects`:
 *   Nomor        -> project_code
 *   Nama Proyek  -> name
 *   Lokasi       -> location
 *   Penanggung Jawab -> company_name
 *   Kelompok     -> category
 *   Harga (IDR/ton)   -> price_per_ton
 *   Tahun Vintage (tahun pertama) -> vintage_year
 *   Deskripsi    -> description
 *
 * Idempoten: di-upsert berdasarkan project_code sehingga aman dijalankan ulang.
 */
class ProjectSeeder extends Seeder
{
    public function run(): void
    {
        $rows = array_map(fn (array $p) => [
            'project_code' => $p['project_code'],
            'name' => $p['name'],
            'company_name' => $p['company_name'],
            'location' => $p['location'],
            'category' => $p['category'],
            'price_per_ton' => $p['price_per_ton'],
            'vintage_year' => $p['vintage_year'],
            'description' => $p['description'],
            'registry' => 'SRN PPI',
            'verified_emission_reduction' => 0,
            'verification_status' => 'approved',
        ], $this->projects());

        Project::query()->upsert(
            $rows,
            ['project_code'],
            ['name', 'company_name', 'location', 'category', 'price_per_ton', 'vintage_year', 'description', 'registry', 'verified_emission_reduction', 'verification_status'],
        );
    }

    /**
     * @return array<int, array{project_code: string, name: string, company_name: string, location: string, category: string, price_per_ton: int, vintage_year: int, description: string}>
     */
    private function projects(): array
    {
        return [
            [
                'project_code' => 'SPE-10-PR-VI-2023-14464',
                'name' => 'Lahendong U5&6',
                'company_name' => 'Pertamina Geothermal',
                'location' => 'Sulawesi Utara',
                'category' => 'IDTBS-RE',
                'price_per_ton' => 120000,
                'vintage_year' => 2016,
                'description' => 'Pembangkit Listrik Tenaga Panas Bumi (PLTP) Lahendong unit 5 dan 6 di Sulawesi Utara. Proyek panas bumi milik Pertamina Geothermal yang menghasilkan listrik dari sumber energi terbarukan, menggantikan pembangkit fosil dan menurunkan emisi CO2 secara signifikan.',
            ],
            [
                'project_code' => 'SPE-11-PR-V-2023-10867',
                'name' => 'Muara Karang',
                'company_name' => 'PLN Nusantara Power',
                'location' => 'DKI Jakarta',
                'category' => 'IDTBS / IDTBSA',
                'price_per_ton' => 78000,
                'vintage_year' => 2022,
                'description' => 'Pembangkit listrik tenaga gas (PLTGU) Muara Karang di DKI Jakarta yang dioperasikan PLN Nusantara Power. Pembangkit gas yang beroperasi lebih efisien dan rendah emisi dibandingkan pembangkit berbahan bakar batu bara.',
            ],
            [
                'project_code' => 'SPE-10-PR-X-2023-16887',
                'name' => 'PLTM Gunung Wugul',
                'company_name' => 'PLN Indonesia Power',
                'location' => 'Jawa Tengah',
                'category' => 'IDTBS-RE / IDTBSA-RE',
                'price_per_ton' => 120000,
                'vintage_year' => 2021,
                'description' => 'Pembangkit Listrik Tenaga Mikrohidro (PLTM) Gunung Wugul di Jawa Tengah. Pembangkit skala kecil berbasis energi air yang menghasilkan listrik rendah karbon dan berkelanjutan.',
            ],
            [
                'project_code' => 'SPE-11-PR-IV-2024-17421',
                'name' => 'Priok Blok 4',
                'company_name' => 'PLN Indonesia Power',
                'location' => 'DKI Jakarta',
                'category' => 'IDTBS / IDTBSA',
                'price_per_ton' => 78000,
                'vintage_year' => 2021,
                'description' => 'Pembangkit listrik tenaga gas Priok Blok 4 di DKI Jakarta oleh PLN Indonesia Power. Operasi pembangkit gas efisien menurunkan intensitas emisi per kWh listrik yang dihasilkan.',
            ],
            [
                'project_code' => 'SPE-11-PR-VI-2024-22454',
                'name' => 'Grati Blok 2',
                'company_name' => 'PLN Indonesia Power',
                'location' => 'Jawa Timur',
                'category' => 'IDTBS / IDTBSA',
                'price_per_ton' => 78000,
                'vintage_year' => 2021,
                'description' => 'Pembangkit listrik tenaga gas Grati Blok 2 di Jawa Timur. Proyek efisiensi pembangkitan gas yang mengurangi emisi CO2 pada pasokan listrik Jawa-Bali.',
            ],
            [
                'project_code' => 'SPE-11-PR-VI-2024-16141',
                'name' => 'Muara Tawar Blok 2',
                'company_name' => 'PLN Nusantara Power',
                'location' => 'Jawa Barat',
                'category' => 'IDTBS / IDTBSA',
                'price_per_ton' => 78000,
                'vintage_year' => 2023,
                'description' => 'Pembangkit listrik tenaga gas Muara Tawar Blok 2 di Jawa Barat. Pembangkit gas yang beroperasi lebih bersih dibandingkan pembangkit fosil setaranya.',
            ],
            [
                'project_code' => 'SPE-10-PR-VI-2024-20755',
                'name' => 'Sumbagut 2',
                'company_name' => 'PLN Nusantara Power',
                'location' => 'Sumatera Utara',
                'category' => 'IDTBS',
                'price_per_ton' => 78000,
                'vintage_year' => 2021,
                'description' => 'Proyek Sumbagut 2 di Sumatera Utara. Proyek kelistrikan yang mengurangi emisi gas rumah kaca melalui efisiensi dan sumber energi yang lebih bersih.',
            ],
            [
                'project_code' => 'SPE-11-PR-VI-2024-18003',
                'name' => 'POME Biogas',
                'company_name' => 'PTPN IV',
                'location' => 'Riau',
                'category' => 'IDTBS',
                'price_per_ton' => 120000,
                'vintage_year' => 2021,
                'description' => 'Proyek biogas dari limbah cair kelapa sawit (POME) milik PTPN IV di Riau. Gas metana yang sebelumnya dilepaskan ke atmosfer dimanfaatkan untuk menghasilkan energi, sehingga mengurangi emisi metana dan CO2.',
            ],
            [
                'project_code' => 'SPE-10-PR-IV-2024-17599',
                'name' => 'Sei Mangkei',
                'company_name' => 'Pertamina NRE x PTPN III',
                'location' => 'Sumatera Utara',
                'category' => 'IDTBS-RE',
                'price_per_ton' => 120000,
                'vintage_year' => 2021,
                'description' => 'Proyek energi terbarukan Sei Mangkei di Sumatera Utara oleh Pertamina NRE bersama PTPN III. Pemanfaatan energi terbarukan untuk menghasilkan listrik dan mengurangi emisi gas rumah kaca.',
            ],
            [
                'project_code' => 'SPE-10-PR-V-2023-10134',
                'name' => 'Sukadamai',
                'company_name' => 'Nagata Bio Energi',
                'location' => 'Kalimantan Selatan',
                'category' => 'IDTBS-RE',
                'price_per_ton' => 120000,
                'vintage_year' => 2021,
                'description' => 'Proyek energi biomassa Sukadamai di Kalimantan Selatan oleh Nagata Bio Energi. Pemanfaatan biomassa sebagai sumber energi terbarukan yang mengurangi emisi dibandingkan bahan bakar fosil.',
            ],
        ];
    }
}
