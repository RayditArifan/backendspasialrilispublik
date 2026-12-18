<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OsmGeocodingService
{
    /**
     * Melakukan reverse geocoding dari koordinat (latitude, longitude) menggunakan OpenStreetMap Nominatim API.
     * Menggunakan caching otomatis (Redis/Cache) untuk performa tinggi dan menghindari throttling/rate-limit.
     */
    public function reverseGeocode(float $latitude, float $longitude): ?array
    {
        // Pembulatan ke 4 desimal (~11 meter) untuk memaksimalkan cache hit ratio
        $roundedLat = round($latitude, 4);
        $roundedLng = round($longitude, 4);
        $cacheKey = "osm_rev_{$roundedLat}_{$roundedLng}";
        $ttl = config('services.osm.cache_ttl', 604800);

        return Cache::remember($cacheKey, $ttl, function () use ($latitude, $longitude) {
            return $this->fetchReverseFromOsm($latitude, $longitude);
        });
    }

    /**
     * Request langsung ke Nominatim API jika tidak ada di cache.
     */
    protected function fetchReverseFromOsm(float $latitude, float $longitude): ?array
    {
        $baseUrl = rtrim(config('services.osm.nominatim_url', 'https://nominatim.openstreetmap.org'), '/');
        $userAgent = config('services.osm.user_agent', 'SinergiSpasialBackend/1.0 (admin@sinergispasial.go.id)');
        $timeout = config('services.osm.timeout', 4);

        try {
            $response = Http::withHeaders([
                'User-Agent' => $userAgent,
                'Accept' => 'application/json',
            ])->timeout($timeout)->get("{$baseUrl}/reverse", [
                'lat' => $latitude,
                'lon' => $longitude,
                'format' => 'jsonv2',
                'addressdetails' => 1,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $address = $data['address'] ?? [];

                return [
                    'alamat_lengkap' => $data['display_name'] ?? null,
                    'jalan' => $address['road'] ?? $address['pedestrian'] ?? $address['suburb'] ?? null,
                    'desa' => $address['village'] ?? $address['suburb'] ?? $address['neighbourhood'] ?? null,
                    'kecamatan' => $address['city_district'] ?? $address['subdistrict'] ?? $address['county'] ?? null,
                    'kabupaten_kota' => $address['city'] ?? $address['regency'] ?? $address['county'] ?? null,
                    'provinsi' => $address['state'] ?? null,
                    'kode_pos' => $address['postcode'] ?? null,
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('OSM Reverse Geocoding Error: '.$e->getMessage(), [
                'lat' => $latitude,
                'lng' => $longitude,
            ]);
        }

        return null;
    }

    /**
     * Melakukan search / forward geocoding berdasarkan teks alamat menggunakan OpenStreetMap Nominatim API.
     * Hasil pencarian juga di-cache untuk query yang sering dicari.
     */
    public function search(string $query): array
    {
        $normalizedQuery = strtolower(trim($query));
        $cacheKey = 'osm_search_'.md5($normalizedQuery);
        $ttl = config('services.osm.cache_ttl', 604800);

        return Cache::remember($cacheKey, $ttl, function () use ($query) {
            return $this->fetchSearchFromOsm($query);
        });
    }

    /**
     * Request pencarian teks ke Nominatim API jika tidak ada di cache.
     */
    protected function fetchSearchFromOsm(string $query): array
    {
        $baseUrl = rtrim(config('services.osm.nominatim_url', 'https://nominatim.openstreetmap.org'), '/');
        $userAgent = config('services.osm.user_agent', 'SinergiSpasialBackend/1.0 (admin@sinergispasial.go.id)');
        $timeout = config('services.osm.timeout', 4);

        try {
            $response = Http::withHeaders([
                'User-Agent' => $userAgent,
                'Accept' => 'application/json',
            ])->timeout($timeout)->get("{$baseUrl}/search", [
                'q' => $query,
                'format' => 'jsonv2',
                'addressdetails' => 1,
                'limit' => 5,
            ]);

            if ($response->successful()) {
                $items = $response->json() ?? [];

                // Saring hanya field yang relevan; buang licence, osm_type, osm_id, dll.
                return array_map(function (array $item) {
                    $address = $item['address'] ?? [];

                    return [
                        'alamat_lengkap' => $item['display_name'] ?? null,
                        'jalan' => $address['road'] ?? $address['pedestrian'] ?? $address['suburb'] ?? null,
                        'desa' => $address['village'] ?? $address['suburb'] ?? $address['neighbourhood'] ?? null,
                        'kecamatan' => $address['city_district'] ?? $address['subdistrict'] ?? $address['county'] ?? null,
                        'kabupaten_kota' => $address['city'] ?? $address['regency'] ?? $address['county'] ?? null,
                        'provinsi' => $address['state'] ?? null,
                        'kode_pos' => $address['postcode'] ?? null,
                        'koordinat' => [
                            'lat' => isset($item['lat']) ? (float) $item['lat'] : null,
                            'lng' => isset($item['lon']) ? (float) $item['lon'] : null,
                        ],
                    ];
                }, $items);
            }
        } catch (\Throwable $e) {
            Log::warning('OSM Geocoding Search Error: '.$e->getMessage(), ['query' => $query]);
        }

        return [];
    }

    // ─── Alias Bahasa Indonesia ──────────────────────────────────────────────────
    public function balikGeocoding(float $latitude, float $longitude): ?array
    {
        return $this->reverseGeocode($latitude, $longitude);
    }

    public function cariAlamat(string $query): array
    {
        return $this->search($query);
    }
}
