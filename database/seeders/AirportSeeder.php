<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AirportSeeder extends Seeder
{
    private const CHUNK_SIZE = 500;

    public function run(): void
    {
        $path = database_path('airports.sql');

        if (! is_file($path)) {
            return;
        }

        $sql = file_get_contents($path);

        if ($sql === false) {
            return;
        }

        preg_match_all(
            "/VALUES \((\d+), '(.*)', (-?\d+(?:\.\d+)?), (-?\d+(?:\.\d+)?), '([A-Z0-9]{3})'\)/",
            $sql,
            $matches,
            PREG_SET_ORDER
        );

        $rows = [];

        foreach ($matches as $match) {
            $rows[] = [
                'id' => (int) $match[1],
                'name' => $match[2],
                'latitude_deg' => (float) $match[3],
                'longitude_deg' => (float) $match[4],
                'iata_code' => $match[5],
            ];

            if (count($rows) === self::CHUNK_SIZE) {
                $this->upsertRows($rows);
                $rows = [];
            }
        }

        if ($rows !== []) {
            $this->upsertRows($rows);
        }
    }

    /**
     * @param  array<int, array{id: int, name: string, latitude_deg: float, longitude_deg: float, iata_code: string}>  $rows
     */
    private function upsertRows(array $rows): void
    {
        DB::table('airports_data')->upsert(
            $rows,
            ['id'],
            ['name', 'latitude_deg', 'longitude_deg', 'iata_code']
        );
    }
}
