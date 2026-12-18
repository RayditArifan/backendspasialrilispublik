<?php

namespace Modules\Laporan\Http\Requests\Kekeringan;

use App\Services\FileStorageService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StoreSurveiLapanganRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && ($user->isPetugas() || $user->isAdmin());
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

        // Parse lokasi jika dikirim sebagai string JSON pada multipart/form-data (mis. dari Swagger UI)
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
            'id_laporan' => 'required|string|max:30|exists:laporan_kekeringan,id',
            'tanggal_survei' => 'required|date',
            'kondisi_kekeringan' => 'required|string|max:100',
            'hasil_survei' => 'required|string|max:5000',
            'rekomendasi' => 'nullable|string|max:5000',
            'dokumentasi' => [
                'required',
                'file',
                'max:5120',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value instanceof UploadedFile && ! app(FileStorageService::class)->isSupportedDocument($value)) {
                        $fail('Dokumentasi harus berformat PDF, JPG/JPEG, PNG, WebP, AVIF, GIF, BMP, atau HEIC/HEIF.');
                    }
                },
            ],
            'lokasi' => 'nullable|array',
        ];
    }
}
