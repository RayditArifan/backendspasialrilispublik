<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class CreatedAtYearFilter
{
    public const TIMEZONE = 'Asia/Jakarta';

    /**
     * Validasi dan ambil parameter `tahun` opsional dari request.
     */
    public static function parseFromRequest(Request $request): ?int
    {
        if (! $request->filled('tahun')) {
            return null;
        }

        $validated = $request->validate([
            'tahun' => 'integer|min:2000|max:2100',
        ]);

        return (int) $validated['tahun'];
    }

    /**
     * Terapkan range query berbasis batas tahun WIB yang dikonversi ke UTC (Sargable).
     */
    public static function apply(Builder $query, string $column, ?int $tahun): void
    {
        if ($tahun === null) {
            return;
        }

        $startUtc = Carbon::create($tahun, 1, 1, 0, 0, 0, self::TIMEZONE)->utc();
        $endUtc = $startUtc->copy()->addYear();

        $query->where($column, '>=', $startUtc)
            ->where($column, '<', $endUtc);
    }

    /**
     * Ambil parameter `tahun` dari request lalu terapkan ke query builder.
     */
    public static function applyFromRequest(Builder $query, Request $request, string $column = 'created_at'): ?int
    {
        $tahun = self::parseFromRequest($request);
        self::apply($query, $column, $tahun);

        return $tahun;
    }
}
