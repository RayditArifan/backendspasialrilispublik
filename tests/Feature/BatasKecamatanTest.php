<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BatasKecamatanTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('kecamatan')->updateOrInsert(
            ['id' => '35.09.19'],
            [
                'nama_kecamatan' => 'Kaliwates',
                'lokasi' => DB::raw("ST_Multi(ST_GeomFromText('POLYGON((113.6 -8.2, 113.8 -8.2, 113.8 -8.0, 113.6 -8.0, 113.6 -8.2))', 4326))"),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('kecamatan')->updateOrInsert(
            ['id' => '35.09.08'],
            [
                'nama_kecamatan' => 'Puger',
                'lokasi' => DB::raw("ST_Multi(ST_GeomFromText('POLYGON((113.6 -8.2, 113.8 -8.2, 113.8 -8.0, 113.6 -8.0, 113.6 -8.2))', 4326))"),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    public function test_endpoint_api_peta_batas_kecamatan_mengembalikan_feature_collection(): void
    {
        $response = $this->getJson('/api/v1/peta/batas-kecamatan');

        $response->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');

        $this->assertNotEmpty($response->json('features'));

        $firstFeature = $response->json('features.0');
        $this->assertSame('Feature', $firstFeature['type']);
        $this->assertArrayHasKey('geometry', $firstFeature);
        $this->assertArrayHasKey('properties', $firstFeature);
        $this->assertArrayHasKey('nama_kecamatan', $firstFeature['properties']);
        $this->assertArrayHasKey('kabupaten', $firstFeature['properties']);
        $this->assertSame('Jember', $firstFeature['properties']['kabupaten']);
        $this->assertSame('Jawa Timur', $firstFeature['properties']['provinsi']);
    }

    public function test_endpoint_poligon_kecamatan_identik_dengan_batas_kecamatan(): void
    {
        $responseBatas = $this->getJson('/api/v1/peta/batas-kecamatan');
        $responsePoligon = $this->getJson('/api/v1/peta/poligon-kecamatan');

        $responseBatas->assertOk();
        $responsePoligon->assertOk();

        $this->assertSame(
            count($responseBatas->json('features')),
            count($responsePoligon->json('features'))
        );
    }
}
