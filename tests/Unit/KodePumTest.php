<?php

namespace Tests\Unit;

use Modules\MasterData\Support\KodePum;
use PHPUnit\Framework\TestCase;

class KodePumTest extends TestCase
{
    /**
     * Uji validasi kode PUM kecamatan Jember (format: 35.09.xx).
     */
    public function test_validasi_kode_pum_kecamatan_jember(): void
    {
        // Kode kecamatan Jember yang sah
        $this->assertTrue(KodePum::kecamatan('35.09.01'));
        $this->assertTrue(KodePum::kecamatan('35.09.08'));
        $this->assertTrue(KodePum::kecamatan('35.09.31'));
        $this->assertTrue(KodePum::kecamatan(' 35.09.08 ')); // toleran terhadap whitespace sekeliling

        // Tidak sah: bukan wilayah Jember (misal 35.10 Banyuwangi)
        $this->assertFalse(KodePum::kecamatan('35.10.01'));
        $this->assertFalse(KodePum::kecamatan('33.09.01'));

        // Tidak sah: format digit salah
        $this->assertFalse(KodePum::kecamatan('35.09.1'));
        $this->assertFalse(KodePum::kecamatan('35.09.001'));
        $this->assertFalse(KodePum::kecamatan('35.09.AB'));

        // Tidak sah: kode desa bukan kecamatan
        $this->assertFalse(KodePum::kecamatan('35.09.08.2004'));

        // Tidak sah: null atau string kosong
        $this->assertFalse(KodePum::kecamatan(null));
        $this->assertFalse(KodePum::kecamatan(''));
        $this->assertFalse(KodePum::kecamatan('random-uuid-1234'));
    }

    /**
     * Uji validasi kode PUM desa/kelurahan Jember (format: 35.09.xx.xxxx).
     */
    public function test_validasi_kode_pum_desa_jember(): void
    {
        // Kode desa Jember yang sah
        $this->assertTrue(KodePum::desa('35.09.08.2004'));
        $this->assertTrue(KodePum::desa('35.09.01.2001'));
        $this->assertTrue(KodePum::desa('35.09.31.2006'));
        $this->assertTrue(KodePum::desa(' 35.09.08.2004 ')); // toleran terhadap whitespace

        // Tidak sah: bukan wilayah Jember
        $this->assertFalse(KodePum::desa('35.10.08.2004'));
        $this->assertFalse(KodePum::desa('31.01.01.1001'));

        // Tidak sah: format digit salah
        $this->assertFalse(KodePum::desa('35.09.08.200'));
        $this->assertFalse(KodePum::desa('35.09.08.20001'));
        $this->assertFalse(KodePum::desa('35.09.08.ABCD'));

        // Tidak sah: hanya kode kecamatan
        $this->assertFalse(KodePum::desa('35.09.08'));

        // Tidak sah: null atau string kosong
        $this->assertFalse(KodePum::desa(null));
        $this->assertFalse(KodePum::desa(''));
        $this->assertFalse(KodePum::desa('a1b2c3d4-e5f6-7a8b-9c0d-1e2f3a4b5c6d'));
    }

    /**
     * Uji deteksi wilayah umum Kabupaten Jember (baik kecamatan maupun desa).
     */
    public function test_apakah_wilayah_jember(): void
    {
        $this->assertTrue(KodePum::apakahWilayahJember('35.09.08'));
        $this->assertTrue(KodePum::apakahWilayahJember('35.09.08.2004'));

        $this->assertFalse(KodePum::apakahWilayahJember('35.10.01'));
        $this->assertFalse(KodePum::apakahWilayahJember('35.10.01.2001'));
        $this->assertFalse(KodePum::apakahWilayahJember(null));
        $this->assertFalse(KodePum::apakahWilayahJember(''));
    }

    /**
     * Uji ekstraksi kode kecamatan dari kode desa.
     */
    public function test_kecamatan_dari_desa(): void
    {
        $this->assertSame('35.09.08', KodePum::kecamatanDariDesa('35.09.08.2004'));
        $this->assertSame('35.09.31', KodePum::kecamatanDariDesa('35.09.31.2006'));

        // Mengembalikan null bila kode desa tidak valid
        $this->assertNull(KodePum::kecamatanDariDesa('35.10.08.2004'));
        $this->assertNull(KodePum::kecamatanDariDesa('35.09.08'));
        $this->assertNull(KodePum::kecamatanDariDesa(null));
        $this->assertNull(KodePum::kecamatanDariDesa(''));
    }

    /**
     * Uji rule validasi format untuk FormRequest.
     */
    public function test_rule_validation_strings(): void
    {
        $this->assertStringStartsWith('regex:', KodePum::ruleDesa());
        $this->assertStringStartsWith('regex:', KodePum::ruleKecamatan());
        $this->assertStringContainsString('35\\.09', KodePum::ruleDesa());
        $this->assertStringContainsString('35\\.09', KodePum::ruleKecamatan());
    }
}
