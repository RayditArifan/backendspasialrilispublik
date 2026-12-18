<?php

namespace Modules\Laporan\Http\Requests\Kekeringan;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Laporan\Http\Requests\Concerns\NormalizesLaporanInputs;

class StoreLaporanKekeringanRequest extends FormRequest
{
    use NormalizesLaporanInputs;

    public function authorize(): bool
    {
        return true; // Publik (bisa guest atau authenticated)
    }

    public function rules(): array
    {
        $user = $this->user('sanctum') ?? $this->user();

        $rules = [
            'deskripsi'             => 'required|string|max:5000',
            'id_desa'               => 'nullable|string|exists:desa,id',
            'alamat_lokasi'         => 'nullable|string|max:500',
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

        if (! $user) {
            $rules['nama_pelapor'] = 'required|string|max:100';
            $rules['kontak_pelapor'] = 'required|string|max:13';
        } else {
            $rules['nama_pelapor'] = 'nullable|string|max:100';
            $rules['kontak_pelapor'] = 'nullable|string|max:13';
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'lokasi.coordinates.size'  => 'Koordinat lokasi harus memuat longitude dan latitude (2 elemen).',
            'foto.required_without'    => 'Minimal 1 foto kondisi lapangan wajib dilampirkan.',
            'foto.min'                 => 'Minimal 1 foto kondisi lapangan wajib dilampirkan.',
            'foto_url.required_without'=> 'Minimal 1 foto atau URL foto wajib dilampirkan.',
            'foto_url.min'             => 'Minimal 1 URL foto wajib dilampirkan.',
        ];
    }
}
