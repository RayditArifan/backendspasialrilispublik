<?php

namespace Modules\AnalisisPotensiKekeringan\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\AnalisisPotensiKekeringan\Database\Seeders\AnalisisPotensiKekeringanDatabaseSeeder;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

class AnalisisPotensiKekeringanTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() === 'sqlite') {
            Artisan::call('migrate', [
                '--path' => 'Modules/AnalisisPotensiKekeringan/database/migrations',
                '--force' => true,
            ]);
        }
    }

    public function test_seeder_dan_api_analisis_potensi_kekeringan_berjalan_dengan_baik(): void
    {
        // Pemrosesan raster memanggil `uv run` (Python). Lewati bila uv belum terpasang di mesin ini.
        if ((new ExecutableFinder)->find('uv') === null) {
            $this->markTestSkipped('Perintah `uv` tidak ditemukan di PATH; test pemrosesan raster dilewati.');
        }

        Storage::fake('public');

        $this->seed(AnalisisPotensiKekeringanDatabaseSeeder::class);

        $response = $this->getJson('/api/v1/analisis-potensi-kekeringan/aktif');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.kode', 'potensi-kekeringan-jember')
            ->assertJsonPath('data.metode_klasifikasi', 'Natural Breaks (Jenks)')
            ->assertJsonCount(2, 'data.bounds')
            ->assertJsonCount(3, 'data.legenda')
            ->assertJsonPath('data.legenda.0.label', 'Rendah')
            ->assertJsonPath('data.legenda.1.label', 'Sedang')
            ->assertJsonPath('data.legenda.2.label', 'Tinggi');

        $listResponse = $this->getJson('/api/v1/analisis-potensi-kekeringan');
        $listResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total', 1);

        $imageResponse = $this->get('/api/v1/analisis-potensi-kekeringan/potensi-kekeringan-jember/image');
        $imageResponse->assertOk();
        $this->assertSame('image/png', $imageResponse->headers->get('Content-Type'));
    }
}
