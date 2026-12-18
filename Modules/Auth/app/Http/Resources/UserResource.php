<?php

namespace Modules\Auth\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'id_role' => $this->id_role,
            'role' => $this->whenLoaded('role', fn () => [
                'id' => $this->role->id,
                'nama_role' => $this->role->nama_role,
            ]),
            'id_desa' => $this->id_desa,
            'desa' => $this->whenLoaded('desa', fn () => [
                'id' => $this->desa->id,
                'id_kecamatan' => $this->desa->id_kecamatan,
                'nama_desa' => $this->desa->nama_desa,
                'nama_kecamatan' => $this->desa->relationLoaded('kecamatan') ? $this->desa->kecamatan?->nama_kecamatan : null,
            ]),
            'nik' => $this->when($request->user()?->id_role === 'sadm' || $request->user()?->is($this->resource), $this->nik),
            'email' => $this->email,
            'nama_panjang' => $this->nama_panjang,
            'alamat' => $this->when($request->user()?->id_role === 'sadm' || $request->user()?->is($this->resource), $this->alamat),
            'no_hp' => $this->when($request->user()?->id_role === 'sadm' || $request->user()?->is($this->resource), $this->no_hp),
            'lokasi' => $this->lokasi_geojson,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
