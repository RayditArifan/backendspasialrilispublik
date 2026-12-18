<?php

namespace Modules\Laporan\Http\Requests\DropingAir;

use App\Services\FileStorageService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StoreSurveiDropingAirRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isPetugas() || $user->isAdmin());
    }

    protected function prepareForValidation(): void
    {
        if (empty($this->all()) && ! empty($this->getContent())) {
            $rawJson = json_decode($this->getContent(), true);
            if (is_array($rawJson)) {
                $this->merge($rawJson);
            }
        }

        $trimmedInputs = [];
        foreach ($this->all() as $key => $value) {
            $trimmedKey = trim($key);
            if ($trimmedKey !== $key) {
                $trimmedInputs[$trimmedKey] = $value;
            }
        }
        if (! empty($trimmedInputs)) {
            $this->merge($trimmedInputs);
        }

        if ($this->has('lokasi') && is_string($this->input('lokasi'))) {
            $decodedLokasi = json_decode($this->input('lokasi'), true);
            if (is_array($decodedLokasi)) {
                $this->merge(['lokasi' => $decodedLokasi]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'tanggal_survei' => 'nullable|date',
            'kondisi_lapangan' => 'required|string|max:100',
            'hasil_survei' => 'required|string|max:5000',
            'rekomendasi_volume_air' => 'nullable|numeric|min:0',
            'rekomendasi' => 'nullable|string|max:5000',
            'dokumentasi' => [
                'nullable',
                'file',
                'max:5120',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value instanceof UploadedFile && ! app(FileStorageService::class)->isSupportedDocument($value)) {
                        $fail('Dokumentasi harus berformat PDF, JPG/JPEG, PNG, WebP, AVIF, GIF, BMP, atau HEIC/HEIF.');
                    }
                },
            ],
            'lokasi' => 'nullable|array',
            'lokasi.type' => 'required_with:lokasi|string|in:Point',
            'lokasi.coordinates' => 'required_with:lokasi|array|size:2',
            'lokasi.coordinates.*' => 'required_with:lokasi|numeric',
        ];
    }

    public function messages(): array
    {
        return [
            'kondisi_lapangan.required' => 'Kondisi lapangan wajib diisi.',
            'hasil_survei.required' => 'Uraian hasil survei wajib diisi.',
            'rekomendasi_volume_air.min' => 'Rekomendasi volume air tidak boleh negatif.',
            'dokumentasi.mimetypes' => 'Dokumentasi harus berformat PDF, JPG, PNG, atau WebP.',
            'dokumentasi.max' => 'Ukuran file dokumentasi maksimal 5 MB.',
        ];
    }
}
