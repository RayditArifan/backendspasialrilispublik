<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Menentukan desa (beserta kecamatan) dari sebuah titik koordinat WGS84.
 *
 * Urutan penentuan:
 *  1. "covers"   — titik benar-benar berada di dalam poligon desa (ST_Covers).
 *  2. "terdekat" — titik berada di celah antar poligon (sungai, jalan, pesisir)
 *                  atau tepat di luar batas. Desa terdekat dalam radius
 *                  terbatas dipakai sebagai perkiraan, bukan sebagai penolakan.
 *
 * Batas poligon resmi (BIG) tetap jadi acuan; titik asli dari pengguna tetap
 * disimpan apa adanya pada kolom geometry, sehingga penetapan perkiraan ini
 * selalu bisa ditelusuri dan dihitung ulang.
 */
class WilayahResolver
{
    public const METODE_COVERS = 'covers';

    public const METODE_TERDEKAT = 'terdekat';

    /**
     * Radius bawaan untuk pemetaan perkiraan ke desa terdekat (meter).
     */
    public function radiusPerkiraanMeter(): float
    {
        return (float) config('services.wilayah.radius_perkiraan_meter', 300);
    }

    /**
     * @param  float  $latitude  Lintang WGS84.
     * @param  float  $longitude  Bujur WGS84.
     * @param  float|null  $radiusMeter  Radius perkiraan; null memakai konfigurasi.
     * @return array{id_desa: string, nama_desa: string, id_kecamatan: string, nama_kecamatan: string, metode: string, perkiraan: bool, jarak_meter: float}|null
     *                                                                                                                                                           Null bila titik sama sekali tidak berada dalam radius desa mana pun.
     */
    public function tentukanWilayah(float $latitude, float $longitude, ?float $radiusMeter = null): ?array
    {
        return $this->resolve($latitude, $longitude, $radiusMeter);
    }

    public function resolve(
        float $latitude,
        float $longitude,
        ?float $radiusMeter = null,
    ): ?array {
        $tepat = $this->desaYangMelingkupi($latitude, $longitude);

        if ($tepat) {
            return $this->format($tepat, self::METODE_COVERS, 0.0);
        }

        $radius = $radiusMeter ?? $this->radiusPerkiraanMeter();

        if ($radius <= 0) {
            return null;
        }

        $dekat = $this->desaTerdekat($latitude, $longitude, $radius);

        if (! $dekat) {
            return null;
        }

        // ST_DWithin memakai satuan derajat (agar index GIST terpakai) sehingga
        // jangkauannya sedikit lebih longgar dari radius; jarak sebenarnya
        // dipastikan ulang dalam meter di sini.
        $jarak = (float) $dekat->jarak_meter;

        if ($jarak > $radius) {
            return null;
        }

        Log::warning('WilayahResolver: titik di luar poligon desa, dipetakan ke desa terdekat.', [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'id_desa' => $dekat->id_desa,
            'jarak_meter' => round($jarak, 1),
            'radius_meter' => $radius,
        ]);

        return $this->format($dekat, self::METODE_TERDEKAT, $jarak);
    }

    /**
     * Desa yang poligonnya melingkupi titik.
     */
    protected function desaYangMelingkupi(float $latitude, float $longitude): ?object
    {
        return $this->queryWilayah()
            ->whereRaw(
                'ST_Covers(desa.lokasi, ST_SetSRID(ST_MakePoint(?, ?), 4326))',
                [$longitude, $latitude],
            )
            ->first();
    }

    /**
     * Desa terdekat dari titik, dibatasi pada radius tertentu.
     */
    protected function desaTerdekat(float $latitude, float $longitude, float $radiusMeter): ?object
    {
        // Radius meter → derajat. Dipakai nilai konversi terbesar (bujur) supaya
        // tinjauan awal tidak pernah lebih sempit dari radius sebenarnya.
        $derajat = $this->radiusKeDerajat($radiusMeter, $latitude);
        $titik = 'ST_SetSRID(ST_MakePoint(?, ?), 4326)';

        return $this->queryWilayah()
            // Prefilter kotak pembatas: memanfaatkan index GIST idx_desa_lokasi.
            ->whereRaw("desa.lokasi && ST_Expand({$titik}, ?)", [$longitude, $latitude, $derajat])
            // Saringan bidang (satuan derajat), tetap memakai index.
            ->whereRaw("ST_DWithin(desa.lokasi, {$titik}, ?)", [$longitude, $latitude, $derajat])
            ->selectRaw(
                'desa.id as id_desa, desa.nama_desa, kecamatan.id as id_kecamatan, '
                .'kecamatan.nama_kecamatan, '
                ."ST_Distance(desa.lokasi::geography, {$titik}::geography) as jarak_meter",
                [$longitude, $latitude],
            )
            ->orderBy('jarak_meter')
            ->first();
    }

    /**
     * Query dasar desa + kecamatan yang masih aktif.
     */
    protected function queryWilayah()
    {
        return DB::table('desa')
            ->join('kecamatan', 'kecamatan.id', '=', 'desa.id_kecamatan')
            ->whereNull('desa.deleted_at')
            ->whereNull('kecamatan.deleted_at')
            ->select(
                'desa.id as id_desa',
                'desa.nama_desa',
                'kecamatan.id as id_kecamatan',
                'kecamatan.nama_kecamatan'
            );
    }

    protected function radiusKeDerajat(float $radiusMeter, float $latitude): float
    {
        $cos = max(cos(deg2rad($latitude)), 0.01);

        return $radiusMeter / (111320.0 * $cos);
    }

    protected function format(object $baris, string $metode, float $jarakMeter): array
    {
        return [
            'id_desa' => $baris->id_desa,
            'nama_desa' => $baris->nama_desa,
            'id_kecamatan' => $baris->id_kecamatan,
            'nama_kecamatan' => $baris->nama_kecamatan,
            'metode' => $metode,
            'perkiraan' => $metode !== self::METODE_COVERS,
            'jarak_meter' => round($jarakMeter, 1),
        ];
    }
}
