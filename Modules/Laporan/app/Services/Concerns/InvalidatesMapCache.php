<?php

namespace Modules\Laporan\Services\Concerns;

use Modules\MasterData\Http\Controllers\WebGIS\PetaSpasialController;

trait InvalidatesMapCache
{
    /**
     * Invalidate cache feed peta spasial secara instan menggunakan Cache Versioning.
     * Menginkremen versi cache sehingga seluruh kombinasi filter cache lama otomatis basi,
     * serta memastikan respons WebGIS untuk akun publik/guest selalu up-to-date.
     */
    protected function invalidateMapCache(): void
    {
        PetaSpasialController::invalidateCache();
    }
}
