<?php

namespace Modules\MasterData\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreKatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->hasAdminAccess();
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('deskripsi') && $this->filled('deskripsi_singkat')) {
            $this->merge([
                'deskripsi' => $this->input('deskripsi_singkat'),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'judul' => 'required|string|max:150',
            'deskripsi' => 'required|string|max:5000',
            'slug' => 'nullable|string|max:120',
            'kategori' => 'nullable|string|max:80',
            'tipe_geometri' => 'nullable|string|max:40',
            'layer_key' => 'nullable|string|max:100',
            'geojson_endpoint' => 'nullable|string|max:200',
            'gambar' => 'nullable|file|mimetypes:image/jpeg,image/png,image/webp|max:5120',
        ];
    }

    public function messages(): array
    {
        return [
            'judul.required' => 'Judul katalog wajib diisi.',
            'deskripsi.required' => 'Deskripsi katalog wajib diisi.',
            'gambar.mimetypes' => 'Gambar katalog harus berformat JPG, PNG, atau WebP.',
            'gambar.max' => 'Ukuran gambar katalog maksimal 5 MB.',
        ];
    }
}
