<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyFrontendProxyKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FrontendProxyKeyTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_dapat_diakses_saat_frontend_proxy_secret_kosong(): void
    {
        config(['app.frontend_proxy_secret' => null]);

        $this->getJson('/api/v1/katalog')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_api_menolak_403_bila_secret_aktif_dan_header_tidak_ada(): void
    {
        config(['app.frontend_proxy_secret' => 'rahasia-proxy-produksi-kuat']);

        $this->getJson('/api/v1/katalog')
            ->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_api_menolak_403_bila_header_frontend_key_salah(): void
    {
        config(['app.frontend_proxy_secret' => 'rahasia-proxy-produksi-kuat']);

        $this->withHeaders([
            VerifyFrontendProxyKey::HEADER_NAME => 'kunci-salah',
        ])->getJson('/api/v1/peta/laporan-daerah')
            ->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_api_lolos_200_bila_header_frontend_key_cocok(): void
    {
        config(['app.frontend_proxy_secret' => 'rahasia-proxy-produksi-kuat']);

        $this->withHeaders([
            VerifyFrontendProxyKey::HEADER_NAME => 'rahasia-proxy-produksi-kuat',
        ])->getJson('/api/v1/katalog')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_rute_yang_dikecualikan_tetap_lolos_dan_rute_non_api_tidak_terblokir(): void
    {
        config([
            'app.frontend_proxy_secret' => 'rahasia-proxy-produksi-kuat',
            'app.frontend_proxy_skip_routes' => ['api/v1/katalog'],
        ]);

        $this->getJson('/api/v1/katalog')->assertOk();
        $this->getJson('/api/v1/peta/laporan-daerah')->assertStatus(403);
        $this->get('/up')->assertOk();
    }

    public function test_preflight_options_tetap_lolos_saat_secret_aktif(): void
    {
        config(['app.frontend_proxy_secret' => 'rahasia-proxy-produksi-kuat']);

        $response = $this->options('/api/v1/katalog');

        $this->assertNotSame(403, $response->getStatusCode());
    }
}
