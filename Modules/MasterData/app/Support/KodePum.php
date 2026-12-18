<?php

namespace Modules\MasterData\Support;

/**
 * Validasi dan utilitas kode PUM wilayah Kabupaten Jember (BPS 35.09).
 * PK kecamatan: 8 karakter, mis. "35.09.08"       (kolom kdcpum)
 * PK desa     : 13 karakter, mis. "35.09.08.2004" (kolom kdepum)
 */
final class KodePum
{
    /** Awalan kode PUM Jember; dipakai pada klausa SQL LIKE. */
    public const AWALAN_JEMBER = '35.09.';

    public const PATTERN_KECAMATAN = '/^35\.09\.\d{2}$/';

    public const PATTERN_DESA = '/^35\.09\.\d{2}\.\d{4}$/';

    /** Mengembalikan true jika $id adalah kode PUM kecamatan Jember yang valid (mis. "35.09.08"). */
    public static function kecamatan(?string $id): bool
    {
        if ($id === null) {
            return false;
        }

        return (bool) preg_match(self::PATTERN_KECAMATAN, trim($id));
    }

    /** Mengembalikan true jika $id adalah kode PUM desa Jember yang valid (mis. "35.09.08.2004"). */
    public static function desa(?string $id): bool
    {
        if ($id === null) {
            return false;
        }

        return (bool) preg_match(self::PATTERN_DESA, trim($id));
    }

    /** Mengembalikan true jika $id adalah kode wilayah Jember yang sah (kecamatan atau desa). */
    public static function apakahWilayahJember(?string $id): bool
    {
        return self::desa($id) || self::kecamatan($id);
    }

    /**
     * Mengembalikan kode kecamatan (8 karakter awal) dari kode desa, atau null bila formatnya tidak valid.
     */
    public static function kecamatanDariDesa(?string $kdepum): ?string
    {
        if (! self::desa($kdepum)) {
            return null;
        }

        return substr(trim((string) $kdepum), 0, 8);
    }

    /**
     * Rule validasi Laravel untuk kode desa Jember.
     * Contoh: ['required', 'string', KodePum::ruleDesa(), 'exists:desa,id']
     */
    public static function ruleDesa(): string
    {
        return 'regex:'.self::PATTERN_DESA;
    }

    /**
     * Rule validasi Laravel untuk kode kecamatan Jember.
     * Contoh: ['required', 'string', KodePum::ruleKecamatan(), 'exists:kecamatan,id']
     */
    public static function ruleKecamatan(): string
    {
        return 'regex:'.self::PATTERN_KECAMATAN;
    }
}
