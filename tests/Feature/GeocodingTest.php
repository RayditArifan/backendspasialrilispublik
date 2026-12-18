<?php

namespace Tests\Feature;

use App\Services\OsmGeocodingService;
use App\Services\WilayahResolver;
use Mockery;
use Tests\TestCase;

class GeocodingTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_koordinat_ke_alamat_berhasil_mengembalikan_struktur_data_lengkap_dan_mudah_dipahami(): void
    {
        $mockOsm = Mockery::mock(OsmGeocodingService::class);
        $mockOsm->shouldReceive('reverseGeocode')
            ->with(-8.1686, 113.7020)
            ->andReturn([
                'alamat_lengkap' => 'Jalan Sultan Agung, Jember, Jawa Timur, 68137, Indonesia',
                'jalan'          => 'Jalan Sultan Agung',
                'desa'           => null,
                'kecamatan'      => 'Jember',
                'kabupaten_kota' => 'Jember',
                'provinsi'       => 'Jawa Timur',
                'kode_pos'       => '68137',
                'display_name'   => 'Jalan Sultan Agung, Jember, Jawa Timur, 68137, Indonesia',
            ]);
        $this->app->instance(OsmGeocodingService::class, $mockOsm);

        $mockWilayah = Mockery::mock(WilayahResolver::class);
        $mockWilayah->shouldReceive('resolve')
            ->with(-8.1686, 113.7020)
            ->andReturn([
                'id_desa'        => '35.09.20.1006',
                'nama_desa'      => 'Jemberlor',
                'id_kecamatan'   => '35.09.20',
                'nama_kecamatan' => 'Patrang',
                'metode'         => 'covers',
                'perkiraan'      => false,
                'jarak_meter'    => 0.0,
            ]);
        $this->app->instance(WilayahResolver::class, $mockWilayah);

        $response = $this->getJson('/api/v1/geocode/koordinat-ke-alamat?lat=-8.1686&lng=113.7020');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Alamat berhasil ditemukan.',
                'data' => [
                    'alamat_lengkap' => 'Jalan Sultan Agung, Jemberlor, Kecamatan Patrang, Kabupaten Jember, Jawa Timur 68137, Indonesia',
                    'jalan'          => 'Jalan Sultan Agung',
                    'desa'           => 'Jemberlor',
                    'id_desa'        => '35.09.20.1006',
                    'kecamatan'      => 'Patrang',
                    'id_kecamatan'   => '35.09.20',
                    'kabupaten_kota' => 'Kabupaten Jember',
                    'provinsi'       => 'Jawa Timur',
                    'kode_pos'       => '68137',
                    'koordinat'      => [
                        'lat' => -8.1686,
                        'lng' => 113.7020,
                    ],
                    'sumber'         => 'Batas Wilayah Jember & OpenStreetMap',
                    'display_name'   => 'Jalan Sultan Agung, Jemberlor, Kecamatan Patrang, Kabupaten Jember, Jawa Timur 68137, Indonesia',
                ],
            ]);
    }

    public function test_alias_rute_reverse_tetap_berfungsi_dengan_kompatibilitas_penuh(): void
    {
        $mockOsm = Mockery::mock(OsmGeocodingService::class);
        $mockOsm->shouldReceive('reverseGeocode')
            ->with(-8.1686, 113.7020)
            ->andReturn([
                'alamat_lengkap' => 'Jalan Sultan Agung, Jember, Jawa Timur, 68137, Indonesia',
                'jalan'          => 'Jalan Sultan Agung',
                'desa'           => null,
                'kecamatan'      => 'Jember',
                'kabupaten_kota' => 'Jember',
                'provinsi'       => 'Jawa Timur',
                'kode_pos'       => '68137',
                'display_name'   => 'Jalan Sultan Agung, Jember, Jawa Timur, 68137, Indonesia',
            ]);
        $this->app->instance(OsmGeocodingService::class, $mockOsm);

        $mockWilayah = Mockery::mock(WilayahResolver::class);
        $mockWilayah->shouldReceive('resolve')
            ->with(-8.1686, 113.7020)
            ->andReturn(null);
        $this->app->instance(WilayahResolver::class, $mockWilayah);

        $response = $this->getJson('/api/v1/geocode/reverse?lat=-8.1686&lng=113.7020');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'jalan'          => 'Jalan Sultan Agung',
                    'display_name'   => 'Jalan Sultan Agung, Kecamatan Jember, Jember, Jawa Timur 68137, Indonesia',
                ],
            ]);
    }

    public function test_validasi_input_koordinat_wajib_dan_berada_dalam_rentang_valid(): void
    {
        $response = $this->getJson('/api/v1/geocode/koordinat-ke-alamat');
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['lat', 'lng']);

        $responseInvalid = $this->getJson('/api/v1/geocode/koordinat-ke-alamat?lat=100&lng=200');
        $responseInvalid->assertStatus(422)
            ->assertJsonValidationErrors(['lat', 'lng']);
    }

    public function test_kembalikan_404_jika_osm_dan_wilayah_keduanya_tidak_menemukan_alamat(): void
    {
        $mockOsm = Mockery::mock(OsmGeocodingService::class);
        $mockOsm->shouldReceive('reverseGeocode')
            ->with(-8.1686, 113.7020)
            ->andReturn(null);
        $this->app->instance(OsmGeocodingService::class, $mockOsm);

        $mockWilayah = Mockery::mock(WilayahResolver::class);
        $mockWilayah->shouldReceive('resolve')
            ->with(-8.1686, 113.7020)
            ->andReturn(null);
        $this->app->instance(WilayahResolver::class, $mockWilayah);

        $response = $this->getJson('/api/v1/geocode/koordinat-ke-alamat?lat=-8.1686&lng=113.7020');
        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Gagal mendapatkan informasi alamat dari koordinat yang diberikan.',
            ]);
    }
}
