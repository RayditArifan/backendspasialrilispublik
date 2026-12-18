<?php

namespace Modules\Auth\Http\Requests;

use App\Services\OsmGeocodingService;
use App\Traits\ResolvesWilayahFromLokasi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Modules\Auth\Models\User;

class CreateManagedUserRequest extends FormRequest
{
    use ResolvesWilayahFromLokasi;

    protected function prepareForValidation(): void
    {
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

        if ($this->has('email')) {
            $this->merge(['email' => strtolower((string) $this->input('email'))]);
        }

        // Convert latitude & longitude jika dikirim langsung
        $latitude = $this->input('latitude');
        $longitude = $this->input('longitude');
        if ($latitude !== null && $longitude !== null && ! $this->has('lokasi')) {
            $this->merge([
                'lokasi' => [
                    'type' => 'Point',
                    'coordinates' => [(float) $longitude, (float) $latitude],
                ],
            ]);
        }

        // Lokasi & wilayah desa relevan untuk warga dan petugas lapangan; role admin
        // tidak boleh membawa keduanya.
        if (! in_array($this->input('id_role'), ['ptg', 'wrg'], true)) {
            return;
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
                    // Gagal geocode tidak memblokir pembuatan user
                }
            }
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->hasAdminAccess() ?? false;
    }

    public function rules(): array
    {
        $requiresWilayah = in_array($this->input('id_role'), ['ptg', 'wrg'], true);

        return [
            'id_role' => ['required', 'in:adm,ptg,wrg'],
            // Warga dan Petugas wajib terikat desa; admin tidak boleh membawa id_desa.
            'id_desa' => $requiresWilayah
                ? ['required', 'string', 'exists:desa,id']
                : ['prohibited'],
            'nik' => ['required', 'string', 'size:16', 'unique:users,nik'],
            'email' => ['required', 'string', 'email', 'max:64'],
            'nama_panjang' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'min:8', 'max:100', 'confirmed', Password::min(8)->mixedCase()->numbers()],
            'password_confirmation' => ['required', 'string'],
            'alamat' => ['required', 'string'],
            'no_hp' => ['required', 'string', 'max:13'],
            // Lokasi juga untuk warga dan petugas; admin tidak boleh mengirimkannya.
            'lokasi' => $requiresWilayah
                ? ['required', 'array:type,coordinates']
                : ['prohibited'],
            'lokasi.type' => $requiresWilayah ? ['required', 'in:Point'] : [],
            'lokasi.coordinates' => $requiresWilayah ? ['required', 'array', 'size:2'] : [],
            'lokasi.coordinates.*' => $requiresWilayah ? ['required', 'numeric'] : [],
        ];
    }

    public function messages(): array
    {
        return [
            'id_role.required' => 'Lengkapi data',
            'id_role.in' => 'Role tidak valid',
            'id_desa.required' => 'Lengkapi data',
            'nik.required' => 'Lengkapi data',
            'nik.size' => 'NIK harus 16 digit',
            'nik.unique' => 'NIK sudah digunakan',
            'email.required' => 'Lengkapi data',
            'email.email' => 'Format email tidak valid',
            'nama_panjang.required' => 'Lengkapi data',
            'password.required' => 'Lengkapi data',
            'password_confirmation.required' => 'Lengkapi data',
            'alamat.required' => 'Lengkapi data',
            'no_hp.required' => 'Lengkapi data',
            'lokasi.required' => 'Lengkapi data',
            'lokasi.type.required' => 'Lengkapi data',
            'lokasi.coordinates.required' => 'Lengkapi data',
            'id_desa.prohibited' => 'Role admin tidak boleh memiliki wilayah desa',
            'lokasi.prohibited' => 'Role admin tidak boleh memiliki lokasi',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $currentUser = $this->user();
            if ($currentUser && $currentUser->id_role === User::ROLE_ADMIN) {
                if ($this->input('id_role') !== User::ROLE_PETUGAS) {
                    $validator->errors()->add('id_role', 'Akses ditolak: Admin BPBD hanya berhak membuat akun Petugas Lapangan (ptg). Akun warga mendaftar secara mandiri melalui registrasi publik.');

                    return;
                }
            }

            $email = strtolower((string) $this->input('email'));
            if (DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                $validator->errors()->add('email', 'Email sudah ada, harap menggunakan email lain');
            }

            // Pemeriksaan lokasi/wilayah berlaku untuk petugas dan warga.
            if (! in_array($this->input('id_role'), ['ptg', 'wrg'], true)) {
                return;
            }

            $lokasi = $this->input('lokasi');
            if (empty($lokasi)) {
                return;
            }

            $coordinates = $this->input('lokasi.coordinates');
            if (! is_array($coordinates) || count($coordinates) !== 2) {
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

            $desaId = $this->input('id_desa');
            if (empty($desaId)) {
                $validator->errors()->add('lokasi', $this->pesanLokasiDiLuarWilayah());
            } else {
                if (! $this->titikSesuaiDesa((string) $desaId, (float) $lng, (float) $lat)) {
                    $validator->errors()->add('id_desa', 'Titik lokasi tidak berada di dalam batas poligon wilayah desa yang dipilih, dan bukan desa terdekat dari titik tersebut.');
                }
            }
        });
    }
}
