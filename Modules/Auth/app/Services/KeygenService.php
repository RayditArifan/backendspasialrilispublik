<?php

namespace Modules\Auth\Services;

use Illuminate\Support\Facades\DB;
use Modules\Auth\Models\User;

class KeygenService
{
    // Mapping prefix role 3 huruf (Hanya 3 role resmi)
    private const ROLE_PREFIX = [
        'adm' => 'ADM', // Admin
        'wrg' => 'WRG', // Warga
        'ptg' => 'PTG', // Petugas Lapangan
        'sadm' => 'SAD', // Super Admin
    ];

    /**
     * Format: [ROLE(3)][YY(2)][MM(2)][SEQ(6)]
     * Total: 3 + 2 + 2 + 6 = 13 karakter (VARCHAR(13))
     * Contoh: WRG2611000001, ADM2611000001
     */
    public static function generateUserId(?string $role = 'wrg'): string
    {
        $roleKey = strtolower((string) ($role ?? 'wrg'));
        $rolePrefix = self::ROLE_PREFIX[$roleKey] ?? strtoupper(substr($roleKey, 0, 3));
        $rolePrefix = str_pad($rolePrefix, 3, 'X');

        $datePrefix = now()->format('ym'); // YY (2) + MM (2)
        $fullPrefix = $rolePrefix.$datePrefix; // 3 + 2 + 2 = 7 karakter

        $lastId = DB::table('users')
            ->where('id', 'like', $fullPrefix.'%')
            ->whereRaw('LENGTH(id) = 13')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->value('id');

        $nextNumber = 1;
        if ($lastId && strlen($lastId) === 13) {
            $lastSeq = substr($lastId, 7, 6);
            if (ctype_digit($lastSeq)) {
                $nextNumber = ((int) $lastSeq) + 1;
            }
        }

        $seq = sprintf('%06d', $nextNumber);

        return $fullPrefix.$seq;
    }

    /**
     * Generator ID terpusat untuk entitas non-user tanpa tanda strip.
     *
     * @param string $table     Nama tabel
     * @param string $prefix    3 karakter kode entitas (misal: 'FLK', 'FBK', 'LOG')
     * @param string $pkColumn  Nama primary key (default: 'id')
     * @param bool   $daily     True jika menggunakan YYYYMMDD (untuk LOG), False jika YYMM (standar)
     * @param int    $seqDigits Jumlah digit nomor urut (5 untuk umum -> total 12 char, 6 untuk log -> total 17 char)
     */
    public static function generateEntityId(
        string $table,
        string $prefix,
        string $pkColumn = 'id',
        bool $daily = false,
        int $seqDigits = 5
    ): string {
        return self::generateEntityIds($table, $prefix, 1, $pkColumn, $daily, $seqDigits)[0];
    }

    /**
     * Generator batch ID berurutan untuk entitas non-user.
     */
    public static function generateEntityIds(
        string $table,
        string $prefix,
        int $count,
        string $pkColumn = 'id',
        bool $daily = false,
        int $seqDigits = 5
    ): array {
        if ($count <= 0) {
            return [];
        }

        $datePart = $daily ? now()->format('Ymd') : now()->format('ym');
        $fullPrefix = strtoupper($prefix) . $datePart;
        $targetLen = strlen($fullPrefix) + $seqDigits;

        $lastId = DB::table($table)
            ->where($pkColumn, 'like', $fullPrefix . '%')
            ->whereRaw("LENGTH({$pkColumn}::text) = ?", [$targetLen])
            ->orderByDesc($pkColumn)
            ->lockForUpdate()
            ->value($pkColumn);

        $nextNum = 1;
        if ($lastId && strlen($lastId) === $targetLen) {
            $lastSeq = substr($lastId, strlen($fullPrefix));
            if (ctype_digit($lastSeq)) {
                $nextNum = ((int) $lastSeq) + 1;
            }
        }

        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $ids[] = $fullPrefix . str_pad((string) ($nextNum + $i), $seqDigits, '0', STR_PAD_LEFT);
        }

        return $ids;
    }

    // Simpan user baru dan geometry PostGIS
    public static function createUser(array $data, array|string|null $lokasi = null): User
    {
        return DB::transaction(function () use ($data, $lokasi) {
            $role = $data['id_role'] ?? 'wrg';
            $data['id'] = $data['id'] ?? self::generateUserId($role);
            if ($lokasi !== null) {
                $geoJson = is_string($lokasi) ? $lokasi : json_encode($lokasi, JSON_THROW_ON_ERROR);

                DB::insert(
                    'INSERT INTO users (id, id_role, id_desa, nik, email, nama_panjang, password, alamat, no_hp, is_active, lokasi) '
                    .'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ST_SetSRID(ST_GeomFromGeoJSON(?), 4326))',
                    [
                        $data['id'], $data['id_role'], $data['id_desa'] ?? null, $data['nik'], strtolower($data['email']),
                        $data['nama_panjang'], $data['password'], $data['alamat'], $data['no_hp'],
                        $data['is_active'] ?? true, $geoJson,
                    ],
                );
            } else {
                DB::insert(
                    'INSERT INTO users (id, id_role, id_desa, nik, email, nama_panjang, password, alamat, no_hp, is_active, lokasi) '
                    .'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)',
                    [
                        $data['id'], $data['id_role'], $data['id_desa'] ?? null, $data['nik'], strtolower($data['email']),
                        $data['nama_panjang'], $data['password'], $data['alamat'], $data['no_hp'],
                        $data['is_active'] ?? true,
                    ],
                );
            }

            return User::query()->findOrFail($data['id']);
        });
    }
}
