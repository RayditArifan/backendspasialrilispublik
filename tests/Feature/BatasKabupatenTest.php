<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BatasKabupatenTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('peta:batas_kabupaten');

        DB::table('kecamatan')->updateOrInsert(
            ['id' => '35.09.19'],
            [
                'nama_kecamatan' => 'Kaliwates',
                'lokasi' => DB::raw("ST_Multi(ST_GeomFromText('POLYGON((113.6 -8.2, 113.8 -8.2, 113.8 -8.0, 113.6 -8.0, 113.6 -8.2))', 4326))"),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    public function test_endpoint_api_peta_batas_kabupaten_mengembalikan_feature_collection(): void
    {
        $response = $this->getJson('/api/v1/peta/batas-kabupaten');

        $response->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');

        $this->assertNotEmpty($response->json('features'));

        $firstFeature = $response->json('features.0');
        $this->assertSame('Feature', $firstFeature['type']);
        $this->assertArrayHasKey('geometry', $firstFeature);
        $this->assertArrayHasKey('properties', $firstFeature);
        $this->assertSame('Jember', $firstFeature['properties']['kabupaten']);
        $this->assertSame('Kabupaten Jember', $firstFeature['properties']['nama_kabupaten']);
        $this->assertSame('Jawa Timur', $firstFeature['properties']['provinsi']);
    }

    public function test_endpoint_poligon_kabupaten_identik_dengan_batas_kabupaten(): void
    {
        $responseBatas = $this->getJson('/api/v1/peta/batas-kabupaten');
        $responsePoligon = $this->getJson('/api/v1/peta/poligon-kabupaten');

        $responseBatas->assertOk();
        $responsePoligon->assertOk();

        $this->assertSame(
            $responseBatas->json(),
            $responsePoligon->json()
        );
    }
}

