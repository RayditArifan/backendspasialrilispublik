<?php

namespace Modules\Auth\Http\Requests;

use App\Services\OsmGeocodingService;
use App\Traits\ResolvesWilayahFromLokasi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class UpdateProfileRequest extends FormRequest
{
    use ResolvesWilayahFromLokasi;

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => strtolower((string) $this->input('email'))]);
        }

        if ($this->has('lokasi') && is_string($this->input('lokasi'))) {
            $decoded = json_decode($this->input('lokasi'), true);
            if (is_array($decoded)) {
                $this->merge(['lokasi' => $decoded]);
            }
        }

        // Auto-detect id_desa dari koordinat (titik di celah antar poligon
        // tetap dipetakan ke desa terdekat sebagai perkiraan).
        $lokasi = $this->input('lokasi');
        if (is_array($lokasi) && isset($lokasi['coordinates'][0], $lokasi['coordinates'][1])) {
            [$lng, $lat] = $lokasi['coordinates'];
            $this->tetapkanDesaDariKoordinat($lokasi['coordinates']);

            // Auto-fill alamat dari OSM reverse geocoding jika belum diisi
            if (empty($this->input('alamat'))) {
                try {
                    $osm = app(OsmGeocodingService::class);
                    $geo = $osm->reverseGeocode((float) $lat, (float) $lng);
                    $resolvedAlamat = $geo['alamat_lengkap'] ?? $geo['display_name'] ?? null;
                    if (! empty($resolvedAlamat)) {
                        $this->merge(['alamat' => $resolvedAlamat]);
                    }
                } catch (\Throwable) {
                    // Gagal geocode tidak memblokir update profil
                }
            }
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['sometimes', 'string', 'email', 'max:64'],
            'nama_panjang' => ['sometimes', 'string', 'max:100'],
            'nik' => ['sometimes', 'string', 'size:16'],
            'alamat' => ['sometimes', 'string'],
            'no_hp' => ['sometimes', 'string', 'max:13'],
            'current_password' => ['required_with:password', 'string'],
            'password' => ['nullable', 'string', 'min:8', 'max:100', 'confirmed', Password::min(8)->mixedCase()->numbers()],
            'password_confirmation' => ['required_with:password', 'string'],
            'id_desa' => ['nullable', 'string', 'exists:desa,id'],
            'lokasi' => ['sometimes', 'array:type,coordinates'],
            'lokasi.type' => ['nullable', 'in:Point'],
            'lokasi.coordinates' => ['nullable', 'array', 'size:2'],
            'lokasi.coordinates.*' => ['nullable', 'numeric'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.email' => 'Harap isi sesuai format',
            'nik.size' => 'Harap isi sesuai format',
            'no_hp.max' => 'Harap isi sesuai format',
            'current_password.required_with' => 'Data tidak boleh kosong',
            'password_confirmation.required_with' => 'Data tidak boleh kosong',
            'password.confirmed' => 'Harap isi sesuai format',
            'password.min' => 'Harap isi sesuai format',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $user = $this->user();
            $email = strtolower((string) $this->input('email'));
            if ($this->has('email') && DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->where('id', '!=', $user->id)->exists()) {
                $validator->errors()->add('email', 'Email sudah digunakan.');
            }

            $nik = $this->input('nik');
            if ($this->has('nik') && DB::table('users')->where('nik', $nik)->where('id', '!=', $user->id)->exists()) {
                $validator->errors()->add('nik', 'NIK sudah digunakan.');
            }

            $coordinates = $this->input('lokasi.coordinates');
            if (! $this->has('lokasi') || ! is_array($coordinates) || count($coordinates) !== 2) {
                return;
            }

            [$lng, $lat] = $coordinates;
            if (! is_numeric($lng) || ! is_numeric($lat)) {
                $validator->errors()->add('lokasi', 'Koordinat lokasi harus angka valid.');

                return;
            }

            if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                $validator->errors()->add('lokasi', 'Koordinat lokasi di luar rentang WGS84 yang valid.');

                return;
            }

            $desaId = $this->input('id_desa') ?? $user->id_desa;
            if (in_array($user->id_role, ['wrg', 'ptg'], true) && empty($desaId)) {
                $validator->errors()->add('lokasi', $this->pesanLokasiDiLuarWilayah());
            } elseif (! empty($desaId)) {
                if (! $this->titikSesuaiDesa((string) $desaId, (float) $lng, (float) $lat)) {
                    $validator->errors()->add('id_desa', 'Titik lokasi tidak berada di dalam batas poligon wilayah desa yang dipilih, dan bukan desa terdekat dari titik tersebut.');
                }
            }
        });
    }
}
