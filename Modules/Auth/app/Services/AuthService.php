<?php

namespace Modules\Auth\Services;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Models\User;

class AuthService
{
    /**
     * Register umum warga; role selalu di-hardcode 'wrg' agar tidak bisa di-override
     * dari request client, mencegah privilege escalation saat pendaftaran.
     */
    public function daftarkanPengguna(array $data): User
    {
        $lokasi = $data['lokasi'] ?? null;
        unset(
            $data['lokasi'],
            $data['password_confirmation'],
            $data['id_role'],
            $data['pernyataan_kebenaran'],
            $data['setuju_pernyataan']
        );

        $data['id_role'] = User::ROLE_WARGA;
        $data['password'] = Hash::make($data['password']);
        $data['is_active'] = true;

        /** @var User $user */
        $user = KeygenService::createUser($data, $lokasi);

        return $user;
    }

    /**
     * Login menggunakan password check dan menghasilkan Sanctum Bearer Token.
     */
    public function otentikasiMasuk(Request $request): array
    {
        $credentials = [
            'email' => $request->input('email'),
            'password' => $request->input('password'),
        ];

        /** @var User|null $user */
        $user = User::query()->whereRaw('LOWER(email) = ?', [strtolower($credentials['email'])])->first();

        if (! $user) {
            throw new AuthenticationException('Akun belum terdaftar');
        }

        if (! $user->is_active) {
            throw new AuthenticationException('Akun tidak aktif, hubungi admin.');
        }

        if (! Hash::check($credentials['password'], $user->password)) {
            throw new AuthenticationException('Email/password salah. Silakan coba lagi');
        }

        // Buat JWT Token
        $token = auth('api')->login($user);

        return [
            'user' => $user,
            'token' => $token,
        ];
    }
}
