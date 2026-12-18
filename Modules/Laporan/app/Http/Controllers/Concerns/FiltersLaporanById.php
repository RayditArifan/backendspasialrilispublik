<?php

namespace Modules\Laporan\Http\Controllers\Concerns;

use App\Http\Middleware\DecryptRouteParameters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

trait FiltersLaporanById
{
    /**
     * Terapkan filter pencarian tiket/laporan dari parameter `id`, `nomor_tiket`, atau `nomor_referensi`.
     * Menggunakan kesamaan eksak berindeks B-tree bila didekripsi dari token masking,
     * dan `ILIKE` untuk pencarian parsial berbasis ID teks mentah.
     */
    protected function applyTicketIdFilter(Builder $query, Request $request): void
    {
        $searchId = $request->input('id') ?? $request->input('nomor_tiket') ?? $request->input('nomor_referensi');
        if (empty($searchId)) {
            return;
        }

        if (DecryptRouteParameters::wasUnmasked($request, 'id', 'nomor_tiket', 'nomor_referensi')) {
            $query->where('id', $searchId);
        } else {
            $query->where('id', 'ilike', '%' . $searchId . '%');
        }
    }
}
