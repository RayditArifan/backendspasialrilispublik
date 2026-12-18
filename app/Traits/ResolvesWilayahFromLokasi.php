<?php

namespace App\Traits;

use App\Services\WilayahResolver;

/**
 * Mengisi id_desa dari titik lokasi dan menilai titik terhadap poligon desa.
 *
 * Dipakai bersama oleh RegisterRequest, CreateManagedUserRequest, dan
 * UpdateProfileRequest agar aturan penentuan desa hanya ada di satu tempat.
 */
trait ResolvesWilayahFromLokasi
{
    /**
     * Hasil penentuan desa dari koordinat (null bila belum pernah dihitung).
     */
    protected ?array $resolusiWilayah = null;

    /**
     * Mengisi id_desa dari koordinat bila klien belum mengirimkannya.
     *
     * Titik yang berada di celah antar poligon tidak lagi menggagalkan
     * permintaan; desa terdekat dalam radius perkiraan dipakai sebagai
     * perkiraan (lihat kolom "perkiraan" pada hasilnya).
     *
     * @param  array<mixed>|null  $koordinat  [longitude, latitude]
     */
    protected function tetapkanDesaDariKoordinat(?array $koordinat): ?array
    {
        if (! $this->koordinatValid($koordinat)) {
            return null;
        }

        [$longitude, $latitude] = array_map('floatval', array_values($koordinat));
        $this->resolusiWilayah = app(WilayahResolver::class)->resolve($latitude, $longitude);

        if ($this->resolusiWilayah && ! filled($this->input('id_desa'))) {
            $this->merge(['id_desa' => $this->resolusiWilayah['id_desa']]);
        }

        return $this->resolusiWilayah;
    }

    protected function koordinatValid(?array $koordinat): bool
    {
        return is_array($koordinat)
            && count($koordinat) === 2
            && is_numeric($koordinat[0] ?? null)
            && is_numeric($koordinat[1] ?? null);
    }

    /**
     * Titik dianggap sah untuk desa yang dipilih bila poligon desa itu
     * melingkupi titik, atau bila desa tersebut memang hasil pemetaan
     * desa terdekat yang masih dalam radius perkiraan.
     */
    protected function titikSesuaiDesa(string $idDesa, float $longitude, float $latitude): bool
    {
        $resolusi = $this->resolusiWilayah
            ?? app(WilayahResolver::class)->resolve($latitude, $longitude);

        return $resolusi !== null && $resolusi['id_desa'] === $idDesa;
    }

    /**
     * Pesan galat yang menyebutkan radius perkiraan yang berlaku.
     */
    protected function pesanLokasiDiLuarWilayah(): string
    {
        return sprintf(
            'Titik lokasi tidak berada di dalam wilayah desa manapun di Kabupaten Jember, '
            . 'dan tidak ada desa dalam radius %d meter dari titik tersebut.',
            (int) round(app(WilayahResolver::class)->radiusPerkiraanMeter()),
        );
    }
}
