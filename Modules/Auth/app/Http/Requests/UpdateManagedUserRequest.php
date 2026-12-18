<?php

namespace Modules\Auth\Http\Requests;

use App\Traits\ResolvesWilayahFromLokasi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Modules\Auth\Models\User;

class UpdateManagedUserRequest extends FormRequest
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

        $lokasi = $this->input('lokasi');
        if (is_array($lokasi) && isset($lokasi['coordinates'][0], $lokasi['coordinates'][1])) {
            $this->tetapkanDesaDariKoordinat($lokasi['coordinates']);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_role' => ['sometimes', 'in:adm,ptg,wrg'],
            'id_desa' => ['sometimes', 'nullable', 'string', 'exists:desa,id'],
            'nik' => ['sometimes', 'string', 'size:16'],
            'email' => ['sometimes', 'string', 'email', 'max:64'],
            'nama_panjang' => ['sometimes', 'string', 'max:100'],
            'password' => ['sometimes', 'string', 'min:8', 'max:100'],
            'alamat' => ['sometimes', 'string'],
            'no_hp' => ['sometimes', 'string', 'max:13'],
            'is_active' => ['sometimes', 'boolean'],
            'lokasi' => ['sometimes', 'nullable', 'array:type,coordinates'],
            'lokasi.type' => ['required_with:lokasi', 'in:Point'],
            'lokasi.coordinates' => ['required_with:lokasi', 'array', 'size:2'],
            'lokasi.coordinates.*' => ['required_with:lokasi', 'numeric'],
        ];
    }

    public function messages(): array
    {
        return [
            'id_role.in' => 'Role yang dipilih tidak valid',
            'nik.size' => 'NIK harus 16 digit',
            'email.email' => 'Format email tidak valid',
            'password.min' => 'Password minimal 8 karakter',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            /** @var User|null $currentUser */
            $currentUser = $this->user();
            /** @var User|null $targetUser */
            $targetUser = $this->route('user');

            if (! $currentUser || ! $targetUser) {
                return;
            }

            // Batasan Hak Akses Berdasarkan Role:
            // 1. Admin BPBD hanya boleh mengelola Warga (wrg) dan Petugas Lapangan (ptg)
            if ($currentUser->id_role === User::ROLE_ADMIN) {
                if (in_array($targetUser->id_role, [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN], true)) {
                    $validator->errors()->add('user', 'Akses ditolak: Admin BPBD tidak berhak mengubah akun Admin atau Super Admin.');

                    return;
                }

                // Admin boleh menaikkan warga jadi petugas atau sebaliknya, TAPI TIDAK BISA menjadikan admin
                if ($this->has('id_role') && in_array($this->input('id_role'), [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN], true)) {
                    $validator->errors()->add('id_role', 'Akses ditolak: Admin BPBD tidak dapat menaikkan peran pengguna menjadi Admin atau Super Admin.');

                    return;
                }
            }

            // 2. Super Admin boleh mengelola Admin, Petugas, dan Warga, tapi tidak bisa membuat Super Admin baru lewat sini
            if ($currentUser->id_role === User::ROLE_SUPER_ADMIN) {
                if ($targetUser->id_role === User::ROLE_SUPER_ADMIN && $targetUser->id !== $currentUser->id) {
                    $validator->errors()->add('user', 'Akses ditolak: Tidak dapat mengubah akun Super Admin lain.');

                    return;
                }
                if ($this->has('id_role') && $this->input('id_role') === User::ROLE_SUPER_ADMIN) {
                    $validator->errors()->add('id_role', 'Tidak dapat menetapkan peran Super Admin melalui endpoint ini.');

                    return;
                }
            }

            // Validasi keunikan email jika diubah
            if ($this->has('email')) {
                $email = strtolower((string) $this->input('email'));
                if (DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->where('id', '!=', $targetUser->id)->exists()) {
                    $validator->errors()->add('email', 'Email sudah ada, harap menggunakan email lain.');
                }
            }

            // Validasi keunikan NIK jika diubah
            if ($this->has('nik')) {
                $nik = (string) $this->input('nik');
                if (DB::table('users')->where('nik', $nik)->where('id', '!=', $targetUser->id)->exists()) {
                    $validator->errors()->add('nik', 'NIK sudah digunakan.');
                }
            }
        });
    }
}
