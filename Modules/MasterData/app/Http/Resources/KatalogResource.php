<?php

namespace Modules\MasterData\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KatalogResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     * Output seragam, bersih, dan kompatibel dengan Frontend Next.js.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $deskripsi = $this['deskripsi'] ?? $this['deskripsi_singkat'] ?? '';
        $gambar = $this['gambar'] ?? $this['thumbnail_url'] ?? null;
        $thumbnailUrl = $this['thumbnail_url'] ?? $gambar;

        return [
            'id' => $this['id'],
            'slug' => $this['slug'],
            'judul' => $this['judul'],
            'kategori' => $this['kategori'] ?? 'Umum',
            'deskripsi' => $deskripsi,
            'deskripsi_singkat' => $deskripsi,
            'tipe_geometri' => $this['tipe_geometri'] ?? null,
            'gambar' => $gambar,
            'thumbnail_url' => $thumbnailUrl,
            'layer_key' => $this['layer_key'] ?? null,
            'geojson_endpoint' => $this['geojson_endpoint'] ?? null,
            'created_at' => $this['created_at'] ?? null,
            'updated_at' => $this['updated_at'] ?? null,
        ];
    }
}
