<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AirportService
{
    private const CACHE_TTL_HOURS = 6;

    /**
     * Tentukan apakah tabel data bandara sudah tersedia.
     */
    public function hasData(): bool
    {
        return Schema::hasTable('airports_data');
    }

    /**
     * Cari bandara berdasarkan kode IATA atau nama, di-cache per kata kunci.
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(string $search, int $limit): array
    {
        $limit = min(max($limit, 1), 20);
        $normalisedSearch = mb_strtolower($search);
        $cacheKey = 'airport_search:'.$limit.':'.md5($normalisedSearch);

        return Cache::remember(
            $cacheKey,
            now()->addHours(self::CACHE_TTL_HOURS),
            function () use ($search, $limit): array {
                $iataSearch = strtoupper($search).'%';
                $nameSearch = '%'.$search.'%';

                return DB::table('airports_data')
                    ->select('id', 'name', 'latitude_deg', 'longitude_deg', 'iata_code')
                    ->whereNotNull('iata_code')
                    ->where('iata_code', '<>', '')
                    ->where(function ($query) use ($iataSearch, $nameSearch) {
                        $query->where('iata_code', 'like', $iataSearch)
                            ->orWhere('name', 'like', $nameSearch);
                    })
                    ->orderByRaw('CASE WHEN iata_code LIKE ? THEN 0 ELSE 1 END', [$iataSearch])
                    ->orderBy('iata_code')
                    ->limit($limit)
                    ->get()
                    ->map(fn ($airport) => [
                        'id' => (int) $airport->id,
                        'name' => $airport->name,
                        'latitude_deg' => (float) $airport->latitude_deg,
                        'longitude_deg' => (float) $airport->longitude_deg,
                        'iata_code' => strtoupper((string) $airport->iata_code),
                        'display' => strtoupper((string) $airport->iata_code).' - '.$airport->name,
                    ])
                    ->values()
                    ->all();
            }
        );
    }

    /**
     * Ambil bandara berdasarkan daftar kode IATA, di-key dengan kode huruf besar.
     *
     * @param  array<int, string>  $codes
     * @return Collection<string, object>
     */
    public function findByIataCodes(array $codes): Collection
    {
        return DB::table('airports_data')
            ->select('iata_code', 'name', 'latitude_deg', 'longitude_deg')
            ->whereIn('iata_code', $codes)
            ->get()
            ->keyBy(fn (object $airport): string => strtoupper((string) $airport->iata_code));
    }

    /**
     * Cari bandara terbaik berdasarkan istilah nama yang sudah dinormalisasi.
     *
     * @param  array<int, string>  $terms
     */
    public function findBestNameMatch(string $normalisedSearch, array $terms): ?object
    {
        $query = DB::table('airports_data')
            ->select('iata_code', 'name')
            ->whereNotNull('iata_code')
            ->where('iata_code', '<>', '');

        foreach (array_slice($terms, 0, 5) as $term) {
            $query->where('name', 'like', "%{$term}%");
        }

        return $query->limit(10)->get()
            ->sortBy(function (object $candidate) use ($normalisedSearch): string {
                $candidateName = $this->normalise($candidate->name);
                $exactRank = $candidateName === $normalisedSearch ? 0 : 1;

                return sprintf('%d-%05d', $exactRank, strlen($candidateName));
            })
            ->first();
    }

    /**
     * Normalisasi teks nama bandara untuk pencocokan.
     */
    public function normalise(string $value): string
    {
        $normalised = strtolower(trim($value));
        $normalised = preg_replace('/[^\pL\pN]+/u', ' ', $normalised) ?? $normalised;
        $terms = preg_split('/\s+/', $normalised) ?: [];
        $ignored = ['bandara', 'airport', 'internasional', 'international'];

        return implode(' ', array_values(array_filter(
            $terms,
            fn (string $term): bool => $term !== '' && ! in_array($term, $ignored, true)
        )));
    }
}
