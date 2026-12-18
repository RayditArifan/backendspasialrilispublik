<?php

namespace Modules\Laporan\Http\Requests\Geolistrik;

use App\Services\FileStorageService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StoreSurveiGeolistrikRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && ($user->isPetugas() || $user->isAdmin());
    }

    protected function prepareForValidation(): void
    {
        // Fallback: Jika di Postman dikirim raw tapi Content-Type bukan application/json
        if (empty($this->all()) && ! empty($this->getContent())) {
            $rawJson = json_decode($this->getContent(), true);
            if (is_array($rawJson)) {
                $this->merge($rawJson);
            }
        }

        // 0. Otomatis bersihkan spasi tersembunyi di ujung nama key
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

        // Kompatibilitas field alternatif (legacy / frontend schema)
        if (! $this->has('tanggal_survei')) {
            $this->merge(['tanggal_survei' => now()->toDateString()]);
        }

        if (! $this->has('catatan_hasil') && $this->has('hasil_analisis')) {
            $catatan = (string) $this->input('hasil_analisis');
            if ($this->has('rekomendasi_pengeboran')) {
                $catatan .= "\nRekomendasi: ".$this->input('rekomendasi_pengeboran');
            }
            if ($this->has('kedalaman_potensial_meter')) {
                $catatan .= ' (Kedalaman: '.$this->input('kedalaman_potensial_meter').'m';
                if ($this->has('debit_perkiraan_liter_per_detik')) {
                    $catatan .= ', Debit: '.$this->input('debit_perkiraan_liter_per_detik').' L/s';
                }
                $catatan .= ')';
            }
            $this->merge(['catatan_hasil' => $catatan]);
        }

        if (! $this->has('titik_mata_air') && $this->has('koordinat_rekomendasi')) {
            $koor = $this->input('koordinat_rekomendasi');
            $coords = $koor['coordinates'] ?? (is_array($koor) && count($koor) === 2 ? $koor : null);
            if ($coords) {
                $this->merge([
                    'titik_mata_air' => [
                        [
                            'coordinates' => $coords,
                            'keterangan' => $this->input('rekomendasi_pengeboran', 'Titik rekomendasi akuifer sumur bor'),
                        ],
                    ],
                ]);
            }
        }

        // 1. Decode titik_mata_air jika terkirim berupa string JSON dari form-data
        if ($this->has('titik_mata_air') && is_string($this->input('titik_mata_air'))) {
            $decoded = json_decode($this->input('titik_mata_air'), true);
            if (is_array($decoded)) {
                $this->merge(['titik_mata_air' => $decoded]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'tanggal_survei' => 'required|date',
            'catatan_hasil' => 'required|string',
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
            'titik_mata_air' => 'nullable|array',
            'titik_mata_air.*.coordinates' => 'required_with:titik_mata_air|array|size:2',
            'titik_mata_air.*.coordinates.0' => 'numeric|between:-180,180',
            'titik_mata_air.*.coordinates.1' => 'numeric|between:-90,90',
            'titik_mata_air.*.keterangan' => 'nullable|string',
            'titik_mata_air.*.foto_scan' => 'nullable|string|max:100',
        ];
    }
}
