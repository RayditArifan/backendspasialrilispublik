<?php

namespace Modules\Laporan\Http\Requests\Geolistrik;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Laporan\Http\Requests\Concerns\NormalizesLaporanInputs;

class StorePermohonanGeolistrikRequest extends FormRequest
{
    use NormalizesLaporanInputs;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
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
            'deskripsi.required'      => 'Deskripsi situasi kekeringan dan permohonan geolistrik wajib diisi.',
            'lokasi.coordinates.size'   => 'Koordinat lokasi harus memuat longitude dan latitude (2 elemen).',
            'foto.required_without'     => 'Minimal 1 foto lokasi lahan wajib dilampirkan.',
            'foto.min'                  => 'Minimal 1 foto lokasi lahan wajib dilampirkan.',
            'foto_url.required_without' => 'Minimal 1 foto atau URL foto wajib dilampirkan.',
            'foto_url.min'              => 'Minimal 1 URL foto wajib dilampirkan.',
        ];
    }
}
