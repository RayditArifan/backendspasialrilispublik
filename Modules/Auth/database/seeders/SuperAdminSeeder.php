<?php

namespace Modules\Auth\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Auth\Models\User;

class SuperAdminSeeder extends Seeder
{
    /**
     * Akun super admin pertama (role sadm).
     *
     * Kredensial di bawah sengaja ditulis apa adanya supaya developer lain
     * bisa langsung login setelah "php artisan migrate" untuk keperluan tes.
     *
     * PERHATIAN: ini kredensial DEV-ONLY. WAJIB diganti sebelum dipakai di
     * lingkungan nyata, dan jangan pernah dipakai untuk produksi.
     */
    private const SUPER_ADMIN = [
        'id' => 'SAD2609000001',
        'email' => 'superadmin@sinergispasial.id',
        'nik' => '3509101200000001',
        'nama_panjang' => 'Super Administrator',
        'alamat' => 'Kantor Pemerintah Kabupaten Jember',
        'no_hp' => '081234567890',
        'password' => 'password',
    ];

    public function run(): void
    {
        $data = self::SUPER_ADMIN;
        $email = strtolower($data['email']);

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $this->command?->warn("Akun super admin sudah ada ({$email}), seeder dilewati.");

            return;
        }

        // Password di-hash otomatis oleh cast 'password' => 'hashed' pada model.
        User::create([
            'id' => $data['id'],
            'id_role' => User::ROLE_SUPER_ADMIN,
            'id_desa' => null,
            'nik' => $data['nik'],
            'email' => $email,
            'nama_panjang' => $data['nama_panjang'],
            'password' => $data['password'],
            'alamat' => $data['alamat'],
            'no_hp' => $data['no_hp'],
            'is_active' => true,
        ]);

        $this->command?->info("Super admin dibuat: {$data['id']} ({$email}).");
    }
}
