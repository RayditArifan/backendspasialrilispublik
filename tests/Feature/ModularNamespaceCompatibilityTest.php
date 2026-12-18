<?php

namespace Tests\Feature;

use Modules\Laporan\Http\Controllers\DropingAir\LaporanDropingAirController;
use Modules\Laporan\Http\Controllers\Geolistrik\LaporanGeolistrikController;
use Modules\Laporan\Http\Controllers\Kekeringan\LaporanKekeringanController;
use Modules\Laporan\Http\Controllers\Kekeringan\SurveiLapanganController;
use Modules\Laporan\Http\Requests\DropingAir\StorePermohonanDropingAirRequest;
use Modules\Laporan\Http\Requests\Geolistrik\StorePermohonanGeolistrikRequest;
use Modules\Laporan\Http\Requests\Kekeringan\StoreLaporanKekeringanRequest;
use Modules\Laporan\Models\DropingAir\LaporanDropingAir;
use Modules\Laporan\Models\Geolistrik\LaporanGeolistrik;
use Modules\Laporan\Models\Kekeringan\LaporanKekeringan;
use Modules\Laporan\Models\Kekeringan\SurveiLapangan;
use Modules\Laporan\Services\DropingAirService;
use Modules\Laporan\Services\GeolistrikService;
use Modules\Laporan\Services\KekeringanService;
use Modules\MasterData\Http\Controllers\WebGIS\GeocodingController;
use Modules\MasterData\Http\Controllers\WebGIS\PetaSpasialController;
use Modules\MasterData\Http\Controllers\Wilayah\MasterDataController;
use Tests\TestCase;

class ModularNamespaceCompatibilityTest extends TestCase
{
    /**
     * Pastikan semua model fitur baru terstruktur dengan rapi.
     */
    public function test_feature_models_instantiate_cleanly(): void
    {
        $this->assertInstanceOf(LaporanKekeringan::class, new LaporanKekeringan);
        $this->assertInstanceOf(SurveiLapangan::class, new SurveiLapangan);
        $this->assertInstanceOf(LaporanDropingAir::class, new LaporanDropingAir);
        $this->assertInstanceOf(LaporanGeolistrik::class, new LaporanGeolistrik);
    }

    /**
     * Pastikan seluruh service domain ter-inject dan ter-resolve dari service container.
     */
    public function test_domain_services_resolve_from_container(): void
    {
        $this->assertInstanceOf(KekeringanService::class, app(KekeringanService::class));
        $this->assertInstanceOf(DropingAirService::class, app(DropingAirService::class));
        $this->assertInstanceOf(GeolistrikService::class, app(GeolistrikService::class));
    }

    /**
     * Pastikan seluruh controller baru di subfolder fitur dapat di-instansiasi via container.
     */
    public function test_controllers_resolve_cleanly_from_container(): void
    {
        $this->assertInstanceOf(LaporanKekeringanController::class, app(LaporanKekeringanController::class));
        $this->assertInstanceOf(SurveiLapanganController::class, app(SurveiLapanganController::class));
        $this->assertInstanceOf(LaporanDropingAirController::class, app(LaporanDropingAirController::class));
        $this->assertInstanceOf(LaporanGeolistrikController::class, app(LaporanGeolistrikController::class));
        $this->assertInstanceOf(MasterDataController::class, app(MasterDataController::class));
        $this->assertInstanceOf(PetaSpasialController::class, app(PetaSpasialController::class));
        $this->assertInstanceOf(GeocodingController::class, app(GeocodingController::class));
    }

    /**
     * Pastikan seluruh FormRequest ter-resolve dengan baik.
     */
    public function test_form_requests_instantiate(): void
    {
        $this->assertInstanceOf(StoreLaporanKekeringanRequest::class, new StoreLaporanKekeringanRequest);
        $this->assertInstanceOf(StorePermohonanDropingAirRequest::class, new StorePermohonanDropingAirRequest);
        $this->assertInstanceOf(StorePermohonanGeolistrikRequest::class, new StorePermohonanGeolistrikRequest);
    }
}
