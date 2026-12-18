<?php

namespace Modules\Auth\Services;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Modules\Auth\Models\User;
use Modules\Auth\Notifications\ResetPasswordNotification;

class PasswordService
{
    /**
     * Kirim link reset password ke email.
     *
     * Pesan galat sengaja dibuat spesifik (mis. "Email belum terdaftar",
     * "Akun tidak aktif") agar pengguna tahu penyebab kegagalan, sesuai
     * skenario use case Reset Password.
     */
    public function kirimTautanReset(string $email): void
    {
        /** @var User|null $user */
        $user = User::query()->whereRaw('LOWER(email) = ?', [strtolower($email)])->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['Email belum terdaftar'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['Akun tidak aktif, hubungi admin.'],
            ]);
        }

        $status = Password::sendResetLink(['email' => strtolower($email)], function (User $user, string $token) {
            $user->notify(new ResetPasswordNotification($token));
        });

        if ($status === Password::RESET_THROTTLED) {
            throw ValidationException::withMessages([
                'email' => ['Terlalu banyak permintaan. Silakan tunggu beberapa saat sebelum mencoba lagi.'],
            ]);
        }
    }

    /**
     * Reset password menggunakan token yang dikirim via email.
     */
    public function prosesResetPassword(array $data): void
    {
        $status = Password::reset(
            [
                'email' => $data['email'],
                'password' => $data['password'],
                'password_confirmation' => $data['password_confirmation'],
                'token' => $data['token'],
            ],
            function (User $user, string $password): void {
                $user->password = Hash::make($password);
                $user->save();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'token' => match ($status) {
                    Password::INVALID_TOKEN => ['Token reset password tidak valid atau sudah kedaluwarsa.'],
                    Password::INVALID_USER => ['Tidak ditemukan akun dengan email tersebut.'],
                    default => ['Gagal mereset password. Silakan coba lagi.'],
                },
            ]);
        }
    }
}
