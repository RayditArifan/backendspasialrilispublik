<?php

namespace Modules\Laporan\Http\Requests\DropingAir;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Laporan\Http\Requests\Concerns\NormalizesLaporanInputs;

class StorePermohonanDropingAirRequest extends FormRequest
{
    use NormalizesLaporanInputs;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'id_tujuan_droping'     => 'required|string|exists:tujuan_droping_air,id',
            'volume_air'            => 'required|numeric|min:1',
            'deskripsi'             => 'required|string',
            'alamat_lokasi'         => 'nullable|string',
            'id_desa'               => 'nullable|string|exists:desa,id',
            'latitude'              => 'nullable|numeric|between:-90,90',
            'longitude'             => 'nullable|numeric|between:-180,180',
            'lokasi'                => 'nullable|array',
            'lokasi.type'           => 'nullable|string|in:Point',
            'lokasi.coordinates'    => 'nullable|array|size:2',
            'lokasi.coordinates.0'  => 'nullable|numeric|between:-180,180',
            'lokasi.coordinates.1'  => 'nullable|numeric|between:-90,90',
            'foto'                  => 'required_without:foto_url|array|min:1|max:5',
            'foto.*'                => 'file|mimetypes:image/jpeg,image/png,image/webp|max:100',
            'foto_url'              => 'required_without:foto|array|min:1|max:5',
            'foto_url.*'            => 'string|url|max:100',
        ];
    }

    public function messages(): array
    {
        return [
            'id_tujuan_droping.required' => 'Pilih tujuan droping air (rumah tangga, kebun/tani, peternakan, atau lainnya).',
            'volume_air.required'        => 'Kebutuhan volume air wajib diisi.',
            'volume_air.min'             => 'Volume air minimal 1 liter / unit.',
            'deskripsi.required'         => 'Deskripsi kebutuhan dan situasi air wajib diisi.',
            'lokasi.coordinates.size'    => 'Koordinat lokasi harus memuat longitude dan latitude (2 elemen).',
            'foto.required_without'      => 'Minimal 1 foto kondisi lapangan wajib dilampirkan.',
            'foto.min'                   => 'Minimal 1 foto kondisi lapangan wajib dilampirkan.',
            'foto_url.required_without'  => 'Minimal 1 foto atau URL foto wajib dilampirkan.',
            'foto_url.min'               => 'Minimal 1 URL foto wajib dilampirkan.',
        ];
    }
}
