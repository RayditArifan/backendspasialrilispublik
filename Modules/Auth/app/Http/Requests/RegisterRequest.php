<?php

namespace Modules\Auth\Http\Requests;

use App\Services\OsmGeocodingService;
use App\Traits\ResolvesWilayahFromLokasi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class RegisterRequest extends FormRequest
{
    use ResolvesWilayahFromLokasi;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => strtolower((string) $this->input('email'))]);
        }

        if ($this->has('id_role')) {
            throw ValidationException::withMessages([
                'id_role' => ['Field id_role tidak diizinkan pada registrasi warga.'],
            ]);
        }

        // Parse lokasi jika dikirim sebagai string JSON pada multipart/form-data
        if ($this->has('lokasi') && is_string($this->input('lokasi'))) {
            $decoded = json_decode($this->input('lokasi'), true);
            if (is_array($decoded)) {
                $this->merge(['lokasi' => $decoded]);
            }
        }

        if ($this->has('setuju_pernyataan') && ! $this->has('pernyataan_kebenaran')) {
            $this->merge(['pernyataan_kebenaran' => $this->input('setuju_pernyataan')]);
        }

        // Auto-detect id_desa dari koordinat spasial jika id_desa belum dikirim.
        // Titik di celah antar poligon tetap dipetakan ke desa terdekat (perkiraan).
        $lokasi = $this->input('lokasi');
        if (is_array($lokasi) && isset($lokasi['coordinates'][0], $lokasi['coordinates'][1])) {
            [$lng, $lat] = $lokasi['coordinates'];
            $this->tetapkanDesaDariKoordinat($lokasi['coordinates']);

            // Auto-fill alamat dari hasil resolusi lokal jika belum diisi (instan ~0.001s).
            // Fallback ke OSM reverse geocoding hanya jika resolusi lokal tidak tersedia.
            if (empty($this->input('alamat'))) {
                $namaDesa = $this->resolusiWilayah['nama_desa'] ?? null;
                $namaKecamatan = $this->resolusiWilayah['nama_kecamatan'] ?? null;

                if ($namaDesa && $namaKecamatan) {
                    $this->merge(['alamat' => "Desa {$namaDesa}, Kecamatan {$namaKecamatan}, Kabupaten Jember"]);
                } else {
                    try {
                        $osm = app(OsmGeocodingService::class);
                        $geo = $osm->reverseGeocode((float) $lat, (float) $lng);
                        $resolvedAlamat = $geo['alamat_lengkap'] ?? $geo['display_name'] ?? null;
                        if (! empty($resolvedAlamat)) {
                            $this->merge(['alamat' => $resolvedAlamat]);
                        }
                    } catch (\Throwable) {
                        // Gagal geocode tidak memblokir registrasi
                    }
                }
            }
        }
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:64'],
            'password' => [
                'required',
                'string',
                'min:8',
                'max:100',
                'confirmed',
                Password::min(8)
                    ->letters()
                    ->numbers(),
            ],
            'password_confirmation' => ['required', 'string'],
            'nama_panjang' => ['required', 'string', 'max:100'],
            'alamat' => ['required', 'string'],
            'no_hp' => ['required', 'string', 'max:13'],
            'id_desa' => ['nullable', 'string', 'exists:desa,id'],
            'nik' => ['required', 'string', 'size:16', 'unique:users,nik'],
            'lokasi' => ['required', 'array'],
            'pernyataan_kebenaran' => ['required', 'accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'pernyataan_kebenaran.required' => 'Pernyataan kebenaran informasi wajib dicentang.',
            'pernyataan_kebenaran.accepted' => 'Anda wajib menyetujui pernyataan bahwa informasi yang disertakan adalah benar dan dapat dipertanggungjawabkan.',
            'password.min' => 'Password minimal harus 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $lokasi = $this->input('lokasi');

            if (! is_array($lokasi)) {
                $validator->errors()->add('lokasi', 'Lokasi wajib diisi.');

                return;
            }

            if (($lokasi['type'] ?? null) !== 'Point') {
                $validator->errors()->add('lokasi', 'Lokasi harus berupa GeoJSON Point.');
            }

            if (! isset($lokasi['coordinates']) || ! is_array($lokasi['coordinates']) || count($lokasi['coordinates']) !== 2) {
                $validator->errors()->add('lokasi', 'Koordinat lokasi harus berisi [longitude, latitude].');

                return;
            }

            [$longitude, $latitude] = $lokasi['coordinates'];

            if (! is_numeric($longitude) || ! is_numeric($latitude)) {
                $validator->errors()->add('lokasi', 'Koordinat lokasi harus angka valid.');

                return;
            }

            if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                $validator->errors()->add('lokasi', 'Koordinat lokasi di luar rentang WGS84 yang valid.');

                return;
            }

            if (DB::table('users')->whereRaw('LOWER(email) = ?', [strtolower((string) $this->input('email'))])->exists()) {
                $validator->errors()->add('email', 'Email sudah ada, harap menggunakan email lain');
            }

            $desaId = $this->input('id_desa');
            if (empty($desaId)) {
                $validator->errors()->add('lokasi', $this->pesanLokasiDiLuarWilayah());
            } else {
                $isInside = ($this->resolusiWilayah && ($this->resolusiWilayah['id_desa'] ?? null) === $desaId && ($this->resolusiWilayah['metode'] ?? null) === \App\Services\WilayahResolver::METODE_COVERS);

                if (! $isInside) {
                    $isInside = DB::table('desa')
                        ->where('id', $desaId)
                        ->whereRaw('ST_Covers(lokasi, ST_SetSRID(ST_MakePoint(?, ?), 4326))', [$longitude, $latitude])
                        ->exists();
                }

                if (! $isInside && ! $this->titikSesuaiDesa((string) $desaId, (float) $longitude, (float) $latitude)) {
                    $validator->errors()->add('id_desa', 'Titik lokasi tidak berada di dalam batas poligon wilayah desa yang dipilih, dan bukan desa terdekat dari titik tersebut.');
                }
            }
        });
    }
}
