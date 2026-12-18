<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Komponen parameter OpenAPI
 */
#[OA\Parameter(
    parameter: 'page',
    name: 'page',
    in: 'query',
    description: 'Nomor halaman (paginator Laravel). Bawaan 1.',
    required: false,
    schema: new OA\Schema(type: 'integer', minimum: 1),
)]
#[OA\Parameter(
    parameter: 'per_page',
    name: 'per_page',
    in: 'query',
    description: 'Jumlah baris per halaman. Maksimal 100, bawaan 25.',
    required: false,
    schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100),
)]
#[OA\Parameter(
    parameter: 'per_page_20',
    name: 'per_page',
    in: 'query',
    description: 'Jumlah baris per halaman. Maksimal 100, bawaan 20.',
    required: false,
    schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100),
)]
#[OA\Parameter(
    parameter: 'per_page_50',
    name: 'per_page',
    in: 'query',
    description: 'Jumlah baris per halaman. Maksimal 200, bawaan 50.',
    required: false,
    schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200),
)]
#[OA\Parameter(
    parameter: 'q',
    name: 'q',
    in: 'query',
    description: 'Pencarian bebas pada nama, email, atau NIK (opsional, contoh: `siti` atau `budi`).',
    required: false,
    schema: new OA\Schema(type: 'string', maxLength: 100),
)]
#[OA\Parameter(
    parameter: 'role_filter',
    name: 'role',
    in: 'query',
    description: 'Filter peran pengguna (opsional: `adm`, `wrg`, `ptg`, `sadm`).',
    required: false,
    schema: new OA\Schema(type: 'string', enum: ['adm', 'wrg', 'ptg', 'sadm']),
)]
#[OA\Parameter(
    parameter: 'is_active_filter',
    name: 'is_active',
    in: 'query',
    description: 'Filter status aktif akun (opsional): `1` (aktif) atau `0` (nonaktif). Wajib kirim `1`/`0` pada query string karena validasi Laravel menolak teks `true`/`false`.',
    required: false,
    schema: new OA\Schema(type: 'integer', enum: [1, 0]),
)]
#[OA\Parameter(
    parameter: 'id_desa_filter',
    name: 'id_desa',
    in: 'query',
    description: 'Filter opsional berdasarkan kode PUM desa/kelurahan (kdepum). Contoh seeded: `35.09.19.1004` (Kaliwates), `35.09.21.1002` (Sumbersari), `35.09.08.2004` (Puger Kulon).',
    required: false,
    schema: new OA\Schema(type: 'string'),
)]
#[OA\Parameter(
    parameter: 'id_kecamatan_filter',
    name: 'id_kecamatan',
    in: 'query',
    description: 'Filter opsional berdasarkan kode PUM kecamatan (kdcpum). Contoh: `35.09.19` (Kaliwates), `35.09.21` (Sumbersari), `35.09.08` (Puger).',
    required: false,
    schema: new OA\Schema(type: 'string'),
)]
#[OA\Parameter(
    parameter: 'lat',
    name: 'lat',
    in: 'query',
    description: 'Lintang WGS84. Contoh di dalam Kabupaten Jember (Jemberlor, Patrang).',
    required: true,
    schema: new OA\Schema(type: 'number', format: 'float', minimum: -90, maximum: 90, example: -8.1686),
)]
#[OA\Parameter(
    parameter: 'lng',
    name: 'lng',
    in: 'query',
    description: 'Bujur WGS84. Contoh di dalam Kabupaten Jember (Jemberlor, Patrang).',
    required: true,
    schema: new OA\Schema(type: 'number', format: 'float', minimum: -180, maximum: 180, example: 113.7020),
)]
#[OA\Parameter(
    parameter: 'q_alamat',
    name: 'q',
    in: 'query',
    description: 'Kata kunci alamat, minimal 3 karakter (OpenStreetMap Nominatim).',
    required: true,
    schema: new OA\Schema(type: 'string', minLength: 3, maxLength: 200, example: 'Antirogo Jember'),
)]
#[OA\Parameter(
    parameter: 'user_id',
    name: 'user',
    in: 'path',
    description: 'ID pengguna 13 karakter (atau token hasil masking). Contoh seeded: `WRG2611000001` (warga), `PTG2611000001` (petugas), `ADM2611000001` (admin).',
    required: true,
    schema: new OA\Schema(type: 'string', example: 'WRG2611000001'),
)]
#[OA\Parameter(
    parameter: 'laporan_id',
    name: 'id',
    in: 'path',
    description: 'ID tiket laporan kekeringan (atau token hasil masking). Contoh seeded: `KKR261000001` (dalam_survei), `KKR261000002` (diterima_awal), `KKR261000004` (menunggu).',
    required: true,
    schema: new OA\Schema(type: 'string', example: 'KKR261000001'),
)]
#[OA\Parameter(
    parameter: 'droping_air_id',
    name: 'id',
    in: 'path',
    description: 'ID tiket permohonan droping air (atau token hasil masking). Contoh seeded: `DRP261000001` (SP03), `DRP261000002` (SP02), `DRP261000003` (SP01 Menunggu).',
    required: true,
    schema: new OA\Schema(type: 'string', example: 'DRP261000003'),
)]
#[OA\Parameter(
    parameter: 'geolistrik_id',
    name: 'id',
    in: 'path',
    description: 'ID tiket permohonan geolistrik (atau token hasil masking). Contoh seeded: `GEO261000001`.',
    required: true,
    schema: new OA\Schema(type: 'string', example: 'GEO261000001'),
)]
#[OA\Parameter(
    parameter: 'survei_lapangan_id',
    name: 'id',
    in: 'path',
    description: 'ID catatan survei lapangan (atau token hasil masking). Contoh seeded: `SLK261100001`.',
    required: true,
    schema: new OA\Schema(type: 'string', example: 'SLK261100001'),
)]
#[OA\Parameter(
    parameter: 'nomor_referensi_filter',
    name: 'nomor_referensi',
    in: 'query',
    description: 'Filter pencarian berdasarkan ID tiket asli (pencarian parsial ILIKE) maupun token utuh hasil ID masking (otomatis didekripsi menjadi pencarian eksak). Bisa juga memakai parameter `id` atau `nomor_tiket`.',
    required: false,
    schema: new OA\Schema(type: 'string'),
)]
#[OA\Parameter(
    parameter: 'status_filter',
    name: 'status',
    in: 'query',
    description: 'Filter opsional status pengaduan droping air (`SP01`: Menunggu, `SP02`: Sedang Diproses, `SP03`: Selesai, `SP04`: Ditolak).',
    required: false,
    schema: new OA\Schema(type: 'string', enum: ['SP01', 'SP02', 'SP03', 'SP04']),
)]
#[OA\Parameter(
    parameter: 'tujuan_filter',
    name: 'tujuan',
    in: 'query',
    description: 'Filter opsional tujuan droping air (`TDA01`: Kebutuhan Rumah Tangga, `TDA02`: Kebun / Pertanian, `TDA03`: Lainnya, `TDA04`: Peternakan).',
    required: false,
    schema: new OA\Schema(type: 'string', enum: ['TDA01', 'TDA02', 'TDA03', 'TDA04']),
)]
#[OA\Parameter(
    parameter: 'aksi_filter',
    name: 'aksi',
    in: 'query',
    description: 'Filter opsional jenis aksi pada log audit (`create_user`, `update_user`, `delete_user`, `tugaskan_petugas`, `tugaskan_petugas_droping_air`, `tugaskan_petugas_geolistrik`).',
    required: false,
    schema: new OA\Schema(type: 'string', enum: ['create_user', 'update_user', 'delete_user', 'tugaskan_petugas', 'tugaskan_petugas_droping_air', 'tugaskan_petugas_geolistrik']),
)]
#[OA\Parameter(
    parameter: 'id_admin_filter',
    name: 'id_admin',
    in: 'query',
    description: 'Filter opsional ID admin pelaku aksi (mendukung ID asli DB contoh `ADM2611000001` maupun token hasil masking).',
    required: false,
    schema: new OA\Schema(type: 'string'),
)]
#[OA\Parameter(
    parameter: 'target_id_filter',
    name: 'target_id_user',
    in: 'query',
    description: 'Filter opsional ID pengguna yang menjadi target aksi (mendukung ID asli DB contoh `PTG2611000001` maupun token hasil masking).',
    required: false,
    schema: new OA\Schema(type: 'string'),
)]
#[OA\Parameter(
    parameter: 'id_laporan_filter',
    name: 'id_laporan',
    in: 'query',
    description: 'Filter opsional survei berdasarkan ID laporan kekeringan (mendukung ID asli `KKR261000001` maupun token hasil masking).',
    required: false,
    schema: new OA\Schema(type: 'string'),
)]
#[OA\Parameter(
    parameter: 'lat_optional',
    name: 'latitude',
    in: 'query',
    description: 'Lintang titik pusat pencarian radius opsional (bisa juga `lat`, contoh: `-8.1686`). Harus diisi bersama `longitude`.',
    required: false,
    schema: new OA\Schema(type: 'number', format: 'float', minimum: -90, maximum: 90),
)]
#[OA\Parameter(
    parameter: 'lng_optional',
    name: 'longitude',
    in: 'query',
    description: 'Bujur titik pusat pencarian radius opsional (bisa juga `lng`, contoh: `113.7020`). Harus diisi bersama `latitude`.',
    required: false,
    schema: new OA\Schema(type: 'number', format: 'float', minimum: -180, maximum: 180),
)]
#[OA\Parameter(
    parameter: 'radius_km_filter',
    name: 'radius_km',
    in: 'query',
    description: 'Radius pencarian spasial opsional dalam kilometer (default 10 km, minimal 0.1 km). Dipakai bersama `latitude` & `longitude`.',
    required: false,
    schema: new OA\Schema(type: 'number', format: 'float'),
)]
#[OA\Parameter(
    parameter: 'kecamatan_nama_filter',
    name: 'kecamatan',
    in: 'query',
    description: 'Filter opsional embung berdasarkan nama kecamatan (case-insensitive), contoh: `Ambulu`, `Puger`, `Sumbersari`.',
    required: false,
    schema: new OA\Schema(type: 'string'),
)]
#[OA\Parameter(
    parameter: 'tahun_filter',
    name: 'tahun',
    in: 'query',
    description: 'Filter opsional berdasarkan tahun dibuatnya laporan/data (zona waktu WIB, contoh: `2026`). Kosongkan untuk menampilkan seluruh tahun.',
    required: false,
    schema: new OA\Schema(type: 'integer', minimum: 2000, maximum: 2100, example: 2026),
)]
class Parameters
{
    //
}
