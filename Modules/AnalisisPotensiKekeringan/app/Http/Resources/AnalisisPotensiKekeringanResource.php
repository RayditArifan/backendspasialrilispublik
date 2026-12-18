<?php

namespace Modules\AnalisisPotensiKekeringan\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\AnalisisPotensiKekeringan\Models\AnalisisPotensiKekeringan;

/**
 * @mixin AnalisisPotensiKekeringan
 */
class AnalisisPotensiKekeringanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $legenda = collect($this->legenda_kelas ?? [])->map(function (array $item): array {
            $min = (float) ($item['min'] ?? 0);
            $max = (float) ($item['max'] ?? 0);

            return [
                'kelas'        => (int) ($item['kelas'] ?? 0),
                'label'        => (string) ($item['label'] ?? ''),
                'min'          => $min,
                'max'          => $max,
                'rentang_teks' => sprintf('%.4f - %.4f', $min, $max),
                'warna'        => (string) ($item['warna'] ?? '#94a3b8'),
                'persentase'   => (float) ($item['persentase'] ?? 0),
            ];
        })->values()->all();

        return [
            'id'                 => $this->id,
            'kode'               => $this->kode,
            'nama_layer'         => $this->nama_layer,
            'tahun'              => $this->tahun,
            'metode_klasifikasi' => $this->metode_klasifikasi,
            'bounds'             => $this->bounds,
            'image_url'          => $this->getImageApiUrl(),
            'legenda'            => $legenda,
        ];
    }
}
