<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

final class WilayahFixtures
{
    public const KECAMATAN_ID = '35.09.08';
    public const DESA_ID      = '35.09.08.2004';

    public static function buat(): void
    {
        $wkt = 'MULTIPOLYGON(((113.70 -8.18, 113.72 -8.18, 113.72 -8.16, 113.70 -8.16, 113.70 -8.18)))';
        $geom = "ST_Multi(ST_SetSRID(ST_GeomFromText('{$wkt}'), 4326))";

        DB::table('kecamatan')->insertOrIgnore([
            'id'             => self::KECAMATAN_ID,
            'nama_kecamatan' => 'Kecamatan Uji',
            'lokasi'         => DB::raw($geom),
        ]);

        DB::table('desa')->insertOrIgnore([
            'id'           => self::DESA_ID,
            'id_kecamatan' => self::KECAMATAN_ID,
            'nama_desa'    => 'Desa Uji',
            'lokasi'       => DB::raw($geom),
        ]);
    }
}
