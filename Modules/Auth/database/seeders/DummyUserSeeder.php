<?php

namespace Modules\Auth\Database\Seeders;

use App\Services\WilayahResolver;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Modules\Auth\Models\User;
use Modules\Auth\Services\KeygenService;
use RuntimeException;

class DummyUserSeeder extends Seeder
{
    /**
     * Akun dummy (3 petugas lapangan & 18 warga) untuk mengisi kekosongan data.
     * Semua akun memakai domain @gmail.com dan password DEV: 'password'.
     *
     * Lokasi berupa titik di wilayah Kabupaten Jember. id_desa diisi otomatis
     * dari titik tersebut lewat WilayahResolver, sehingga seeder ini harus
     * dijalankan SETELAH data desa tersemai (MasterDataDatabaseSeeder);
     * bila tabel desa masih kosong, id_desa dibiarkan NULL.
     */
    private const DUMMY_USERS = [
        // 3 Petugas Lapangan
        [
            'id_role' => User::ROLE_PETUGAS,
            'email' => 'budi.santoso@gmail.com',
            'legacy_emails' => ['petugas@sinergispasial.id'],
            'nik' => '3509101200000002',
            'nama_panjang' => 'Budi Santoso',
            'alamat' => 'Jl. Kalimantan No. 1, Jember',
            'no_hp' => '081234567891',
            'password' => 'password',
            'latitude' => -8.1686,
            'longitude' => 113.7020,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_PETUGAS,
            'email' => 'agus.pratama@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000101',
            'nama_panjang' => 'Agus Pratama',
            'alamat' => 'Jl. Gajah Mada No. 45, Kaliwates, Jember',
            'no_hp' => '081234567801',
            'password' => 'password',
            'latitude' => -8.1812,
            'longitude' => 113.6765,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_PETUGAS,
            'email' => 'hendra.wijaya@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000102',
            'nama_panjang' => 'Hendra Wijaya',
            'alamat' => 'Jl. Dr. Soebandi No. 12, Patrang, Jember',
            'no_hp' => '081234567802',
            'password' => 'password',
            'latitude' => -8.1432,
            'longitude' => 113.7123,
            'is_active' => true,
        ],

        // 18 Warga (17 Aktif + 1 Nonaktif)
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'siti.aminah@gmail.com',
            'legacy_emails' => ['warga@sinergispasial.id'],
            'nik' => '3509101200000003',
            'nama_panjang' => 'Siti Aminah',
            'alamat' => 'Jl. Sumbersari No. 2, Jember',
            'no_hp' => '081234567892',
            'password' => 'password',
            'latitude' => -8.1753,
            'longitude' => 113.7236,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'ahmad.dahlan@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000201',
            'nama_panjang' => 'Ahmad Dahlan',
            'alamat' => 'Dusun Krajan, Desa Arjasa, Kec. Arjasa',
            'no_hp' => '081234567821',
            'password' => 'password',
            'latitude' => -8.1180,
            'longitude' => 113.7460,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'dewi.lestari@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000202',
            'nama_panjang' => 'Dewi Lestari',
            'alamat' => 'Jl. Puger No. 15, Balung Lor, Kec. Balung',
            'no_hp' => '081234567822',
            'password' => 'password',
            'latitude' => -8.2710,
            'longitude' => 113.5350,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'eko.prasetyo@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000203',
            'nama_panjang' => 'Eko Prasetyo',
            'alamat' => 'Dusun Krajan, Tugusari, Kec. Bangsalsari',
            'no_hp' => '081234567823',
            'password' => 'password',
            'latitude' => -8.1860,
            'longitude' => 113.5320,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'fajar.hidayat@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000204',
            'nama_panjang' => 'Fajar Hidayat',
            'alamat' => 'Dusun Karangrejo, Karangrejo, Kec. Gumukmas',
            'no_hp' => '081234567824',
            'password' => 'password',
            'latitude' => -8.3240,
            'longitude' => 113.4350,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'gita.gutawa@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000205',
            'nama_panjang' => 'Gita Permata',
            'alamat' => 'Dusun Panduman, Panduman, Kec. Jelbuk',
            'no_hp' => '081234567825',
            'password' => 'password',
            'latitude' => -8.0830,
            'longitude' => 113.7430,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'hadi.wijaya@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000206',
            'nama_panjang' => 'Hadi Wijaya',
            'alamat' => 'Jl. Raya Jenggawah No. 8, Kec. Jenggawah',
            'no_hp' => '081234567826',
            'password' => 'password',
            'latitude' => -8.2610,
            'longitude' => 113.6620,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'indah.permata@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000207',
            'nama_panjang' => 'Indah Permatasari',
            'alamat' => 'Jl. Stasiun Kalisat No. 20, Kec. Kalisat',
            'no_hp' => '081234567827',
            'password' => 'password',
            'latitude' => -8.1250,
            'longitude' => 113.8110,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'joko.susilo@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000208',
            'nama_panjang' => 'Joko Susilo',
            'alamat' => 'Jl. Diponegoro No. 14, Kencong, Kec. Kencong',
            'no_hp' => '081234567828',
            'password' => 'password',
            'latitude' => -8.2780,
            'longitude' => 113.3750,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'kurniawan.dwi@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000209',
            'nama_panjang' => 'Kurniawan Dwi',
            'alamat' => 'Dusun Sumbersalak, Sumbersalak, Kec. Ledokombo',
            'no_hp' => '081234567829',
            'password' => 'password',
            'latitude' => -8.1560,
            'longitude' => 113.8810,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'lukman.hakim@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000210',
            'nama_panjang' => 'Lukman Hakim',
            'alamat' => 'Jl. Raung No. 5, Mayang, Kec. Mayang',
            'no_hp' => '081234567830',
            'password' => 'password',
            'latitude' => -8.1920,
            'longitude' => 113.7840,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'megawati.putri@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000211',
            'nama_panjang' => 'Mega Permata',
            'alamat' => 'Dusun Suco, Suco, Kec. Mumbulsari',
            'no_hp' => '081234567831',
            'password' => 'password',
            'latitude' => -8.2570,
            'longitude' => 113.7440,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'nurul.hidayati@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000212',
            'nama_panjang' => 'Nurul Hidayati',
            'alamat' => 'Jl. Kertosari No. 11, Kertosari, Kec. Pakusari',
            'no_hp' => '081234567832',
            'password' => 'password',
            'latitude' => -8.1630,
            'longitude' => 113.7710,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'putra.perdana@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000213',
            'nama_panjang' => 'Putra Perdana',
            'alamat' => 'Jl. Pantai Puger, Puger Kulon, Kec. Puger',
            'no_hp' => '081234567833',
            'password' => 'password',
            'latitude' => -8.3620,
            'longitude' => 113.4730,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'rini.astuti@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000214',
            'nama_panjang' => 'Rini Astuti',
            'alamat' => 'Dusun Rambigundam, Rambigundam, Kec. Rambipuji',
            'no_hp' => '081234567834',
            'password' => 'password',
            'latitude' => -8.2030,
            'longitude' => 113.6140,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'samsul.arifin@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000215',
            'nama_panjang' => 'Samsul Arifin',
            'alamat' => 'Jl. Tanggul No. 9, Semboro, Kec. Semboro',
            'no_hp' => '081234567835',
            'password' => 'password',
            'latitude' => -8.2170,
            'longitude' => 113.4420,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'tri.wahyudi@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000216',
            'nama_panjang' => 'Tri Wahyudi',
            'alamat' => 'Dusun Sidomulyo, Sidomulyo, Kec. Silo',
            'no_hp' => '081234567836',
            'password' => 'password',
            'latitude' => -8.2430,
            'longitude' => 113.9050,
            'is_active' => true,
        ],
        [
            'id_role' => User::ROLE_WARGA,
            'email' => 'ratna.nonaktif@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000217',
            'nama_panjang' => 'Ratna Wulandari',
            'alamat' => 'Dusun Sumberwaru, Sumberwaru, Kec. Sukowono',
            'no_hp' => '081234567837',
            'password' => 'password',
            'latitude' => -8.0810,
            'longitude' => 113.8240,
            'is_active' => false, // Nonaktif untuk testing login akun terblokir
        ],
        [
            'id' => 'WRG2510000001',
            'id_role' => User::ROLE_WARGA,
            'email' => 'warga.arsip2025@gmail.com',
            'legacy_emails' => [],
            'nik' => '3509101200000218',
            'nama_panjang' => 'Slamet Riyadi',
            'alamat' => 'Jl. Gajah Mada No. 18, Kaliwates, Jember',
            'no_hp' => '081234567838',
            'password' => 'password',
            'latitude' => -8.1825,
            'longitude' => 113.6752,
            'is_active' => true,
            'created_at' => '2025-10-01 01:00:00', // 2025-10-01 08:00 WIB (Arsip 2025)
        ],
    ];

    public function run(): void
    {
        if (! Schema::hasTable('users')) {
            throw new RuntimeException(
                'Tabel "users" belum ada. Jalankan "php artisan migrate" terlebih dahulu.'
            );
        }

        $desaTersedia = Schema::hasTable('desa')
            && DB::table('desa')->whereNull('deleted_at')->exists();

        if (! $desaTersedia) {
            $this->command?->warn(
                'Tabel "desa" masih kosong; id_desa akun dummy akan NULL. '
                .'Jalankan MasterDataDatabaseSeeder lebih dulu bila ingin diisi otomatis.'
            );
        }

        foreach (self::DUMMY_USERS as $data) {
            $email = strtolower($data['email']);
            $legacyEmails = array_map('strtolower', $data['legacy_emails'] ?? []);

            // Cek apakah akun sudah ada lewat ID eksplisit, email baru, email lama, atau NIK
            $existingUser = User::query()
                ->where(function ($q) use ($email, $legacyEmails, $data) {
                    if (! empty($data['id'])) {
                        $q->where('id', $data['id'])->orWhereRaw('LOWER(email) = ?', [$email]);
                    } else {
                        $q->whereRaw('LOWER(email) = ?', [$email]);
                    }
                    if (! empty($legacyEmails)) {
                        $q->orWhereIn(DB::raw('LOWER(email)'), $legacyEmails);
                    }
                    $q->orWhere('nik', $data['nik']);
                })
                ->first();

            if ($existingUser) {
                $updates = [];
                if (strtolower($existingUser->email) !== $email) {
                    $updates['email'] = $email;
                }
                if ($existingUser->nama_panjang !== $data['nama_panjang']) {
                    $updates['nama_panjang'] = $data['nama_panjang'];
                }
                if ((bool) $existingUser->is_active !== (bool) $data['is_active']) {
                    $updates['is_active'] = $data['is_active'];
                }

                if (! empty($updates)) {
                    $existingUser->update($updates);
                    $this->command?->info("Akun {$existingUser->id} diperbarui: " . implode(', ', array_keys($updates)) . " ({$email}).");
                } else {
                    $this->command?->warn("Akun {$email} ({$existingUser->id}) sudah ada dan sesuai, dilewati.");
                }

                continue;
            }

            $resolusi = app(WilayahResolver::class)->resolve($data['latitude'], $data['longitude']);

            // KeygenService::createUser memakai INSERT mentah, jadi password
            // harus di-hash manual (tidak lewat cast model).
            $user = KeygenService::createUser([
                'id' => $data['id'] ?? null,
                'id_role' => $data['id_role'],
                'id_desa' => $resolusi['id_desa'] ?? null,
                'nik' => $data['nik'],
                'email' => $email,
                'nama_panjang' => $data['nama_panjang'],
                'password' => Hash::make($data['password']),
                'alamat' => $data['alamat'],
                'no_hp' => $data['no_hp'],
                'is_active' => $data['is_active'],
            ], [
                'type' => 'Point',
                // Urutan GeoJSON wajib [longitude, latitude].
                'coordinates' => [$data['longitude'], $data['latitude']],
            ]);

            if (! empty($data['created_at'])) {
                DB::table('users')
                    ->where('id', $user->id)
                    ->update([
                        'created_at' => $data['created_at'],
                        'updated_at' => $data['created_at'],
                    ]);
            }

            $this->command?->info("Akun dummy {$data['id_role']} dibuat: {$user->id} ({$email}).");
        }
    }
}
