<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Komponen schema OpenAPI (bagian `components.schemas`).
 *
 * Berkas ini tidak berisi logika apa pun. Kelas hanya dipakai sebagai "rumah"
 * bagi atribut OA\Schema, lalu dipindai oleh `php artisan l5-swagger:generate`.
 *
 * Nama komponen ditulis eksplisit pada argumen `schema:` supaya rujukan
 * `#/components/schemas/...` di controller stabil walaupun nama kelas berubah.
 */
#[OA\Schema(
    schema: 'ErrorResponse',
    title: 'ErrorResponse',
    description: 'Format galat standar Laravel (validasi maupun error HTTP lain).',
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Email sudah ada, harap menggunakan email lain'),
        new OA\Property(
            property: 'errors',
            description: 'Hanya muncul pada galat validasi 422; kunci = nama field.',
            type: 'object',
            example: ['email' => ['Email sudah ada, harap menggunakan email lain']],
        ),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'ActionSuccess',
    title: 'ActionSuccess',
    description: 'Respons sukses umum tanpa data tambahan.',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'message', type: 'string', example: 'Berhasil Logout'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'GeoJsonPoint',
    title: 'GeoJsonPoint',
    description: 'Titik WGS84. Urutan koordinat selalu [longitude, latitude].',
    properties: [
        new OA\Property(property: 'type', type: 'string', enum: ['Point'], example: 'Point'),
        new OA\Property(
            property: 'coordinates',
            type: 'array',
            items: new OA\Items(type: 'number', format: 'double'),
            example: [113.7020, -8.1686],
        ),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'GeoJsonGeometry',
    title: 'GeoJsonGeometry',
    description: 'Geometri hasil ST_AsGeoJSON: Point, MultiPolygon, atau Polygon.',
    properties: [
        new OA\Property(property: 'type', type: 'string', example: 'Point'),
        new OA\Property(property: 'coordinates', type: 'array', items: new OA\Items(type: 'number'), example: [113.7020, -8.1686]),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'GeoJsonFeature',
    title: 'GeoJsonFeature',
    properties: [
        new OA\Property(property: 'type', type: 'string', example: 'Feature'),
        new OA\Property(property: 'geometry', ref: '#/components/schemas/GeoJsonGeometry'),
        new OA\Property(property: 'properties', type: 'object', additionalProperties: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'GeoJsonFeatureCollection',
    title: 'GeoJsonFeatureCollection',
    properties: [
        new OA\Property(property: 'type', type: 'string', example: 'FeatureCollection'),
        new OA\Property(property: 'features', type: 'array', items: new OA\Items(ref: '#/components/schemas/GeoJsonFeature')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PaginatorMeta',
    title: 'PaginatorMeta',
    description: 'Metadata paginator Laravel.',
    properties: [
        new OA\Property(property: 'current_page', type: 'integer', example: 1),
        new OA\Property(property: 'last_page', type: 'integer', example: 3),
        new OA\Property(property: 'per_page', type: 'integer', example: 25),
        new OA\Property(property: 'total', type: 'integer', example: 57),
        new OA\Property(property: 'from', type: 'integer', nullable: true, example: 1),
        new OA\Property(property: 'to', type: 'integer', nullable: true, example: 25),
        new OA\Property(property: 'path', type: 'string', example: 'http://127.0.0.1:8000/api/v1/admin/users'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PaginatorLinks',
    title: 'PaginatorLinks',
    properties: [
        new OA\Property(property: 'first', type: 'string', nullable: true, example: 'http://127.0.0.1:8000/api/v1/admin/users?page=1'),
        new OA\Property(property: 'last', type: 'string', nullable: true, example: 'http://127.0.0.1:8000/api/v1/admin/users?page=3'),
        new OA\Property(property: 'prev', type: 'string', nullable: true),
        new OA\Property(property: 'next', type: 'string', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'Role',
    title: 'Role',
    properties: [
        new OA\Property(property: 'id', type: 'string', enum: ['adm', 'wrg', 'ptg', 'sadm'], example: 'wrg'),
        new OA\Property(property: 'nama_role', type: 'string', maxLength: 16, example: 'Warga'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'UserRef',
    title: 'UserRef',
    description: 'Ringkasan akun yang disematkan pada laporan (relasi pelapor/admin/petugas).',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'WRG2611000001'),
        new OA\Property(property: 'nama_panjang', type: 'string', example: 'Siti Aminah'),
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 64, example: 'warga@sinergispasial.id'),
        new OA\Property(property: 'no_hp', type: 'string', nullable: true, example: '081234567892'),
        new OA\Property(property: 'id_role', type: 'string', nullable: true, example: 'wrg'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'UserResource',
    title: 'UserResource',
    description: 'Bentuk respons modul Auth. `nik`, `alamat`, dan `no_hp` hanya tampil untuk Super Admin atau pemilik akun. Password tidak pernah dikembalikan.',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'SAD2609000001'),
        new OA\Property(property: 'id_role', type: 'string', enum: ['adm', 'wrg', 'ptg', 'sadm'], example: 'sadm'),
        new OA\Property(property: 'role', ref: '#/components/schemas/Role', nullable: true),
        new OA\Property(property: 'id_desa', type: 'string', nullable: true, example: '35.09.21.1007', description: 'Kode PUM desa/kelurahan (kdepum); null untuk akun yang tidak terikat desa.'),
        new OA\Property(property: 'desa', ref: '#/components/schemas/DesaNested', nullable: true),
        new OA\Property(property: 'nik', type: 'string', nullable: true, example: '3509101200000001'),
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 64, example: 'superadmin@sinergispasial.id'),
        new OA\Property(property: 'nama_panjang', type: 'string', example: 'Super Administrator'),
        new OA\Property(property: 'alamat', type: 'string', nullable: true, example: 'Kantor Pemerintah Kabupaten Jember'),
        new OA\Property(property: 'no_hp', type: 'string', nullable: true, example: '081234567890'),
        new OA\Property(property: 'lokasi', ref: '#/components/schemas/GeoJsonPoint', nullable: true),
        new OA\Property(property: 'is_active', type: 'boolean', example: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'DesaNested',
    title: 'DesaNested',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: '35.09.21.1007', description: 'Kode PUM desa/kelurahan (kdepum).'),
        new OA\Property(property: 'id_kecamatan', type: 'string', example: '35.09.21', description: 'Kode PUM kecamatan (kdcpum).'),
        new OA\Property(property: 'nama_desa', type: 'string', example: 'Antirogo'),
        new OA\Property(property: 'nama_kecamatan', type: 'string', example: 'Sumbersari'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'Desa',
    title: 'Desa',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: '35.09.21.1007', description: 'Kode PUM desa/kelurahan (kdepum).'),
        new OA\Property(property: 'id_kecamatan', type: 'string', example: '35.09.21', description: 'Kode PUM kecamatan (kdcpum).'),
        new OA\Property(property: 'nama_desa', type: 'string', example: 'Antirogo'),
        new OA\Property(property: 'nama_kecamatan', type: 'string', example: 'Sumbersari'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PaginatedDesa',
    title: 'PaginatedDesa',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'data', type: 'object', properties: [
            new OA\Property(property: 'current_page', type: 'integer', example: 1),
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Desa')),
            new OA\Property(property: 'per_page', type: 'integer', example: 25),
            new OA\Property(property: 'total', type: 'integer', example: 248),
        ]),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'WilayahResolution',
    title: 'WilayahResolution',
    description: 'Hasil resolusi titik ke desa. `perkiraan` true berarti titik berada di celah antar poligon dan dipetakan ke desa terdekat dalam radius 300 meter.',
    properties: [
        new OA\Property(property: 'id_desa', type: 'string', example: '35.09.21.1007', description: 'Kode PUM desa/kelurahan (kdepum).'),
        new OA\Property(property: 'nama_desa', type: 'string', example: 'Antirogo'),
        new OA\Property(property: 'id_kecamatan', type: 'string', example: '35.09.21', description: 'Kode PUM kecamatan (kdcpum).'),
        new OA\Property(property: 'nama_kecamatan', type: 'string', example: 'Sumbersari'),
        new OA\Property(property: 'metode', type: 'string', enum: ['covers', 'terdekat'], example: 'covers'),
        new OA\Property(property: 'perkiraan', type: 'boolean', example: false),
        new OA\Property(property: 'jarak_meter', type: 'number', format: 'float', example: 0),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'AlamatKoordinatResult',
    title: 'AlamatKoordinatResult',
    description: 'Informasi rincian alamat lengkap hasil deteksi dari titik koordinat.',
    properties: [
        new OA\Property(property: 'alamat_lengkap', type: 'string', example: 'Jalan Sultan Agung, Jemberlor, Kecamatan Patrang, Kabupaten Jember, Jawa Timur 68137, Indonesia', description: 'Susunan alamat lengkap yang mudah dibaca.'),
        new OA\Property(property: 'jalan', type: 'string', nullable: true, example: 'Jalan Sultan Agung', description: 'Nama jalan atau jalur.'),
        new OA\Property(property: 'desa', type: 'string', nullable: true, example: 'Jemberlor', description: 'Nama desa atau kelurahan.'),
        new OA\Property(property: 'id_desa', type: 'string', nullable: true, example: '35.09.20.1006', description: 'Kode PUM resmi desa/kelurahan (bila dalam wilayah Jember).'),
        new OA\Property(property: 'kecamatan', type: 'string', nullable: true, example: 'Patrang', description: 'Nama kecamatan.'),
        new OA\Property(property: 'id_kecamatan', type: 'string', nullable: true, example: '35.09.20', description: 'Kode PUM resmi kecamatan (bila dalam wilayah Jember).'),
        new OA\Property(property: 'kabupaten_kota', type: 'string', nullable: true, example: 'Kabupaten Jember', description: 'Nama kabupaten atau kota.'),
        new OA\Property(property: 'provinsi', type: 'string', nullable: true, example: 'Jawa Timur', description: 'Nama provinsi.'),
        new OA\Property(property: 'kode_pos', type: 'string', nullable: true, example: '68137', description: 'Kode pos lokasi.'),
        new OA\Property(
            property: 'koordinat',
            type: 'object',
            properties: [
                new OA\Property(property: 'lat', type: 'number', format: 'float', example: -8.1686),
                new OA\Property(property: 'lng', type: 'number', format: 'float', example: 113.7020),
            ],
            description: 'Koordinat titik yang dicek.',
        ),
        new OA\Property(property: 'sumber', type: 'string', example: 'Batas Wilayah Jember & OpenStreetMap', description: 'Sumber data resolusi alamat.'),
        new OA\Property(property: 'display_name', type: 'string', example: 'Jalan Sultan Agung, Jemberlor, Kecamatan Patrang, Kabupaten Jember, Jawa Timur 68137, Indonesia', description: 'Alias kompatibilitas dari alamat_lengkap.'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'GeocodingResult',
    title: 'GeocodingResult',
    description: 'Hasil OpenStreetMap Nominatim yang dinormalisasi oleh OsmGeocodingService::search.',
    properties: [
        new OA\Property(property: 'alamat_lengkap', type: 'string', example: 'Antirogo, Kecamatan Sumbersari, Kabupaten Jember, Jawa Timur, Indonesia'),
        new OA\Property(property: 'jalan', type: 'string', nullable: true, example: 'Jalan Koptu Berlian'),
        new OA\Property(property: 'desa', type: 'string', nullable: true, example: 'Antirogo'),
        new OA\Property(property: 'kecamatan', type: 'string', nullable: true, example: 'Sumbersari'),
        new OA\Property(property: 'kabupaten_kota', type: 'string', nullable: true, example: 'Kabupaten Jember'),
        new OA\Property(property: 'provinsi', type: 'string', nullable: true, example: 'Jawa Timur'),
        new OA\Property(property: 'kode_pos', type: 'string', nullable: true, example: '68125'),
        new OA\Property(
            property: 'koordinat',
            type: 'object',
            properties: [
                new OA\Property(property: 'lat', type: 'number', format: 'float', example: -8.1492),
                new OA\Property(property: 'lng', type: 'number', format: 'float', example: 113.7385),
            ],
        ),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PetaAgregasi',
    title: 'PetaAgregasi',
    description: 'Laporan daerah / rekapitulasi spasial berisi statistik dan seluruh layer GeoJSON.',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'data', type: 'object', properties: [
            new OA\Property(property: 'statistik', type: 'object', properties: [
                new OA\Property(property: 'total_kekeringan', type: 'integer', example: 5),
                new OA\Property(property: 'total_droping_air', type: 'integer', example: 3),
                new OA\Property(property: 'total_titik_mata_air', type: 'integer', example: 3),
            ]),
            new OA\Property(property: 'layers', type: 'object', properties: [
                new OA\Property(property: 'kekeringan', ref: '#/components/schemas/GeoJsonFeatureCollection'),
                new OA\Property(property: 'droping_air', ref: '#/components/schemas/GeoJsonFeatureCollection'),
                new OA\Property(property: 'titik_mata_air', ref: '#/components/schemas/GeoJsonFeatureCollection'),
            ]),
        ]),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FotoLaporan',
    title: 'FotoLaporan',
    description: 'Jembatan backward-compatibility foto laporan berisi URL publik foto ukuran penuh dan versi thumbnail.',
    properties: [
        new OA\Property(property: 'url_foto', type: 'string', example: 'http://localhost:8000/storage/laporan/kekeringan/Kekeringan-2026-10-dummy00001.webp'),
        new OA\Property(property: 'url_thumbnail', type: 'string', example: 'http://localhost:8000/storage/laporan/kekeringan/thumbs/Kekeringan-2026-10-dummy00001.webp'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'LampiranFeedback',
    title: 'LampiranFeedback',
    description: 'Objek lampiran feedback yang disimpan tersemat di kolom JSONB `lampiran`.',
    properties: [
        new OA\Property(property: 'nama_file', type: 'string', nullable: true, example: 'berita-acara.pdf'),
        new OA\Property(property: 'url_file', type: 'string', example: 'feedback/laporan/FeedbackLaporan-2026-11-a8f9c2d1b4.pdf'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FeedbackLaporan',
    title: 'FeedbackLaporan',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'FBK261100001'),
        new OA\Property(property: 'id_laporan', type: 'string', example: 'KKR261000001'),
        new OA\Property(property: 'id_validator', type: 'string', example: 'ADM2611000001'),
        new OA\Property(property: 'tahap_feedback', type: 'string', enum: ['screening_awal', 'keputusan_akhir'], example: 'screening_awal', description: 'Tahap validasi: screening_awal (administrasi) atau keputusan_akhir (eksekusi pasca survei).'),
        new OA\Property(property: 'jenis_feedback', type: 'string', enum: ['diterima', 'ditolak'], example: 'diterima'),
        new OA\Property(property: 'pesan_feedback', type: 'string', example: 'Laporan valid, survei lapangan dijadwalkan.'),
        new OA\Property(property: 'waktu_feedback', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'validator', ref: '#/components/schemas/UserRef', nullable: true),
        new OA\Property(property: 'admin', ref: '#/components/schemas/UserRef', nullable: true),
        new OA\Property(property: 'lampiran', type: 'array', nullable: true, items: new OA\Items(ref: '#/components/schemas/LampiranFeedback')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FeedbackDropingAir',
    title: 'FeedbackDropingAir',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'FBD261100001'),
        new OA\Property(property: 'id_laporan_droping', type: 'string', example: 'DRP261000003'),
        new OA\Property(property: 'id_validator', type: 'string', example: 'ADM2611000001'),
        new OA\Property(property: 'jenis_feedback', type: 'string', enum: ['diterima', 'ditolak', 'selesai'], example: 'diterima'),
        new OA\Property(property: 'pesan_feedback', type: 'string', example: 'Armada dikerahkan besok pagi pukul 08.00.'),
        new OA\Property(property: 'volume_air', type: 'number', format: 'float', nullable: true, example: 5000),
        new OA\Property(property: 'waktu_feedback', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'validator', ref: '#/components/schemas/UserRef', nullable: true),
        new OA\Property(property: 'admin', ref: '#/components/schemas/UserRef', nullable: true),
        new OA\Property(property: 'lampiran', type: 'array', nullable: true, items: new OA\Items(ref: '#/components/schemas/LampiranFeedback')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'FeedbackGeolistrik',
    title: 'FeedbackGeolistrik',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'FBG261100001'),
        new OA\Property(property: 'id_laporan_geolistrik', type: 'string', example: 'GEO261000001'),
        new OA\Property(property: 'id_validator', type: 'string', example: 'ADM2611000001'),
        new OA\Property(property: 'jenis_feedback', type: 'string', enum: ['diterima', 'ditolak', 'revisi'], example: 'diterima'),
        new OA\Property(property: 'pesan_feedback', type: 'string', example: 'Permohonan disetujui, tim geolistrik dijadwalkan minggu depan.'),
        new OA\Property(property: 'waktu_feedback', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'validator', ref: '#/components/schemas/UserRef', nullable: true),
        new OA\Property(property: 'admin', ref: '#/components/schemas/UserRef', nullable: true),
        new OA\Property(property: 'lampiran', type: 'array', nullable: true, items: new OA\Items(ref: '#/components/schemas/LampiranFeedback')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'LaporanKekeringan',
    title: 'LaporanKekeringan',
    description: 'Baris tabel laporan_kekeringan + relasi yang dimuat controller. `lokasi` asli PostGIS ditampilkan sebagai `lokasi_parsed` (GeoJSON).',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'KKR261000001', description: 'Token ID ter-masking untuk URL/routing API.'),
        new OA\Property(property: 'nomor_tiket', type: 'string', example: 'KKR261000001', description: 'Nomor tiket asli (tidak dimask) untuk ditampilkan di UI Frontend.'),
        new OA\Property(property: 'id_user', type: 'string', nullable: true, example: 'WRG2611000001'),
        new OA\Property(property: 'id_desa', type: 'string', example: '35.09.19.1004', description: 'Kode PUM desa/kelurahan (kdepum).'),
        new OA\Property(property: 'deskripsi', type: 'string', example: 'Sumur warga mengering sejak dua minggu terakhir.'),
        new OA\Property(property: 'nama_pelapor', type: 'string', nullable: true, example: 'Siti Aminah'),
        new OA\Property(property: 'kontak_pelapor', type: 'string', maxLength: 13, nullable: true, example: '081234567892'),
        new OA\Property(property: 'tanggal_pelaporan', type: 'string', format: 'date', nullable: true, example: '2026-11-05'),
        new OA\Property(property: 'alamat_lokasi', type: 'string', example: 'Dusun Krajan RT 02 / RW 05'),
        new OA\Property(property: 'lokasi_parsed', ref: '#/components/schemas/GeoJsonPoint', nullable: true),
        new OA\Property(property: 'status_laporan', type: 'string', enum: ['menunggu', 'diterima_awal', 'dalam_survei', 'diterima', 'ditolak'], example: 'dalam_survei', description: 'Status laporan kekeringan terkini.'),
        new OA\Property(property: 'status_efektif', type: 'string', enum: ['menunggu', 'diterima_awal', 'dalam_survei', 'diterima', 'ditolak'], example: 'dalam_survei', deprecated: true, description: 'Deprecated: gunakan status_laporan.'),
        new OA\Property(property: 'pelapor', ref: '#/components/schemas/UserRef', nullable: true),
        new OA\Property(property: 'tim_petugas', type: 'array', items: new OA\Items(ref: '#/components/schemas/UserRef'), description: 'Daftar tim petugas lapangan yang ditugaskan lewat tabel pivot.'),
        new OA\Property(property: 'desa', ref: '#/components/schemas/DesaNested', nullable: true),
        new OA\Property(property: 'foto', type: 'array', items: new OA\Items(type: 'string', example: 'laporan/kekeringan/Kekeringan-2026-10-dummy00001.webp'), description: 'Daftar path/URL foto laporan (wajib minimal 1).'),
        new OA\Property(property: 'fotos', type: 'array', items: new OA\Items(ref: '#/components/schemas/FotoLaporan'), description: 'Jembatan backward-compatibility untuk frontend: array of object [{"url_foto": "..."}].'),
        new OA\Property(property: 'feedbacks', type: 'array', items: new OA\Items(ref: '#/components/schemas/FeedbackLaporan'), nullable: true),
        new OA\Property(property: 'survei_lapangan', type: 'array', items: new OA\Items(ref: '#/components/schemas/SurveiLapangan'), nullable: true),
        new OA\Property(property: 'latest_feedback', ref: '#/components/schemas/FeedbackLaporan', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PaginatedLaporanKekeringan',
    title: 'PaginatedLaporanKekeringan',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'data', type: 'object', properties: [
            new OA\Property(property: 'current_page', type: 'integer', example: 1),
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/LaporanKekeringan')),
            new OA\Property(property: 'per_page', type: 'integer', example: 25),
            new OA\Property(property: 'total', type: 'integer', example: 5),
        ]),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'LaporanDropingAir',
    title: 'LaporanDropingAir',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'DRP261000001', description: 'Token ID ter-masking untuk URL/routing API.'),
        new OA\Property(property: 'nomor_tiket', type: 'string', example: 'DRP261000001', description: 'Nomor tiket asli (tidak dimask) untuk ditampilkan di UI Frontend.'),
        new OA\Property(property: 'id_user', type: 'string', example: 'WRG2611000001'),
        new OA\Property(property: 'id_desa', type: 'string', example: '35.09.19.1004', description: 'Kode PUM desa/kelurahan (kdepum).'),
        new OA\Property(property: 'id_status_pengaduan', type: 'string', enum: ['SP01', 'SP02', 'SP03', 'SP04'], example: 'SP01'),
        new OA\Property(property: 'id_tujuan_droping', type: 'string', enum: ['TDA01', 'TDA02', 'TDA03', 'TDA04'], example: 'TDA01'),
        new OA\Property(property: 'deskripsi', type: 'string', example: 'Air bersih untuk 15 KK di RT 03.'),
        new OA\Property(property: 'alamat_lokasi', type: 'string', example: 'Dusun Krajan RT 03'),
        new OA\Property(property: 'lokasi_parsed', ref: '#/components/schemas/GeoJsonPoint', nullable: true),
        new OA\Property(property: 'volume_air', type: 'number', format: 'float', example: 5000),
        new OA\Property(property: 'tanggal_pelaporan', type: 'string', format: 'date', nullable: true, example: '2026-11-05'),
        new OA\Property(property: 'waktu_ubah_status', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'pelapor', ref: '#/components/schemas/UserRef', nullable: true),
        new OA\Property(property: 'tim_petugas', type: 'array', items: new OA\Items(ref: '#/components/schemas/UserRef'), description: 'Daftar tim petugas lapangan yang ditugaskan lewat tabel pivot.'),
        new OA\Property(property: 'desa', ref: '#/components/schemas/DesaNested', nullable: true),
        new OA\Property(property: 'status_pengaduan', type: 'string', nullable: true, example: 'Menunggu', description: 'Label nama status pengaduan.'),
        new OA\Property(property: 'tujuan_droping', type: 'string', nullable: true, example: 'Kebutuhan Rumah Tangga', description: 'Label nama tujuan droping air.'),
        new OA\Property(property: 'foto', type: 'array', items: new OA\Items(type: 'string', example: 'laporan/droping-air/Dropingair-2026-10-dummy00001.webp'), description: 'Daftar path/URL foto laporan (wajib minimal 1).'),
        new OA\Property(property: 'fotos', type: 'array', items: new OA\Items(ref: '#/components/schemas/FotoLaporan'), description: 'Jembatan backward-compatibility untuk frontend: array of object [{"url_foto": "..."}].'),
        new OA\Property(property: 'feedbacks', type: 'array', items: new OA\Items(ref: '#/components/schemas/FeedbackDropingAir'), nullable: true),
        new OA\Property(property: 'latest_feedback', ref: '#/components/schemas/FeedbackDropingAir', nullable: true),
        new OA\Property(property: 'survei_lapangan', type: 'array', items: new OA\Items(ref: '#/components/schemas/SurveiDropingAir'), nullable: true, description: 'Daftar lengkap hasil survei lapangan beserta lokasi_parsed (hanya dimuat pada endpoint detail permohonan).'),
        new OA\Property(property: 'latest_survei', ref: '#/components/schemas/SurveiDropingAir', nullable: true, description: 'Ringkasan survei lapangan terbaru tanpa geometri lokasi (hanya dimuat pada endpoint list permohonan).'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PaginatedLaporanDropingAir',
    title: 'PaginatedLaporanDropingAir',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'data', type: 'object', properties: [
            new OA\Property(property: 'current_page', type: 'integer', example: 1),
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/LaporanDropingAir')),
            new OA\Property(property: 'per_page', type: 'integer', example: 25),
            new OA\Property(property: 'total', type: 'integer', example: 3),
        ]),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'LaporanGeolistrik',
    title: 'LaporanGeolistrik',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'GEO261000001', description: 'Token ID ter-masking untuk URL/routing API.'),
        new OA\Property(property: 'nomor_tiket', type: 'string', example: 'GEO261000001', description: 'Nomor tiket asli (tidak dimask) untuk ditampilkan di UI Frontend.'),
        new OA\Property(property: 'id_user', type: 'string', example: 'WRG2611000001'),
        new OA\Property(property: 'id_desa', type: 'string', example: '35.09.21.1002', description: 'Kode PUM desa/kelurahan (kdepum).'),
        new OA\Property(property: 'deskripsi', type: 'string', example: 'Permohonan survei geolistrik untuk sumur bor pesantren.'),
        new OA\Property(property: 'alamat_lokasi', type: 'string', example: 'Jl. Kalimantan No. 12'),
        new OA\Property(property: 'lokasi_parsed', ref: '#/components/schemas/GeoJsonPoint', nullable: true),
        new OA\Property(property: 'tanggal_pelaporan', type: 'string', format: 'date', nullable: true, example: '2026-11-05'),
        new OA\Property(property: 'pelapor', ref: '#/components/schemas/UserRef', nullable: true),
        new OA\Property(property: 'tim_petugas', type: 'array', items: new OA\Items(ref: '#/components/schemas/UserRef'), description: 'Daftar tim petugas lapangan yang ditugaskan lewat tabel pivot.'),
        new OA\Property(property: 'desa', ref: '#/components/schemas/DesaNested', nullable: true),
        new OA\Property(property: 'foto', type: 'array', items: new OA\Items(type: 'string', example: 'laporan/geolistrik/Geolistrik-2026-10-dummy00001.webp'), description: 'Daftar path/URL foto laporan (wajib minimal 1).'),
        new OA\Property(property: 'fotos', type: 'array', items: new OA\Items(ref: '#/components/schemas/FotoLaporan'), description: 'Jembatan backward-compatibility untuk frontend: array of object [{"url_foto": "..."}].'),
        new OA\Property(property: 'feedbacks', type: 'array', items: new OA\Items(ref: '#/components/schemas/FeedbackGeolistrik'), nullable: true),
        new OA\Property(property: 'surveis', type: 'array', items: new OA\Items(ref: '#/components/schemas/SurveiGeolistrik'), nullable: true),
        new OA\Property(property: 'latest_feedback', ref: '#/components/schemas/FeedbackGeolistrik', nullable: true),
        new OA\Property(property: 'latest_survei', ref: '#/components/schemas/SurveiGeolistrik', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PaginatedLaporanGeolistrik',
    title: 'PaginatedLaporanGeolistrik',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'data', type: 'object', properties: [
            new OA\Property(property: 'current_page', type: 'integer', example: 1),
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/LaporanGeolistrik')),
            new OA\Property(property: 'per_page', type: 'integer', example: 25),
            new OA\Property(property: 'total', type: 'integer', example: 1),
        ]),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'SurveiDropingAir',
    title: 'SurveiDropingAir',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'SDA261200001'),
        new OA\Property(property: 'id_laporan_droping', type: 'string', example: 'DRP261000002'),
        new OA\Property(property: 'id_petugas', type: 'string', example: 'PTG2611000001'),
        new OA\Property(property: 'tanggal_survei', type: 'string', format: 'date', example: '2026-12-11'),
        new OA\Property(property: 'kondisi_lapangan', type: 'string', example: 'Akses truk tangki 5.000L lancar, tandon siap diisi.'),
        new OA\Property(property: 'hasil_survei', type: 'string', example: 'Terdapat 45 KK terdampak, kapasitas tandon 4.000 liter.'),
        new OA\Property(property: 'rekomendasi_volume_air', type: 'number', format: 'float', nullable: true, example: 4000),
        new OA\Property(property: 'rekomendasi', type: 'string', nullable: true, example: 'Segera kirim 1 armada tangki 4.000 liter.'),
        new OA\Property(property: 'dokumentasi', type: 'string', nullable: true, example: 'survei/droping-air/SurveiDropingAir-2026-12-a8f9c2d1b4.webp'),
        new OA\Property(property: 'dokumentasi_url', type: 'string', nullable: true, example: 'http://localhost:8000/storage/survei/droping-air/SurveiDropingAir-2026-12-a8f9c2d1b4.webp'),
        new OA\Property(property: 'dokumentasi_thumbnail_url', type: 'string', nullable: true, example: 'http://localhost:8000/storage/survei/droping-air/thumbs/SurveiDropingAir-2026-12-a8f9c2d1b4.webp', description: 'URL thumbnail bila dokumentasi berupa gambar; null jika PDF.'),
        new OA\Property(property: 'lokasi_parsed', ref: '#/components/schemas/GeoJsonPoint', nullable: true),
        new OA\Property(property: 'petugas', ref: '#/components/schemas/UserRef', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'SurveiLapangan',
    title: 'SurveiLapangan',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'SLK261100001'),
        new OA\Property(property: 'id_laporan', type: 'string', example: 'KKR261000001'),
        new OA\Property(property: 'id_petugas', type: 'string', example: 'PTG2611000001'),
        new OA\Property(property: 'tanggal_survei', type: 'string', format: 'date', example: '2026-10-01'),
        new OA\Property(property: 'kondisi_kekeringan', type: 'string', example: 'Kritis'),
        new OA\Property(property: 'hasil_survei', type: 'string', example: 'Debit sumur 0,08 l/s, perlu droping air segera.'),
        new OA\Property(property: 'rekomendasi', type: 'string', nullable: true, example: 'Droping air 5.000 liter per dua hari.'),
        new OA\Property(property: 'dokumentasi', type: 'string', example: 'survei/lapangan/SurveiLapangan-2026-11-a8f9c2d1b4.pdf'),
        new OA\Property(property: 'dokumentasi_url', type: 'string', nullable: true, example: 'http://localhost:8000/storage/survei/lapangan/SurveiLapangan-2026-11-a8f9c2d1b4.pdf'),
        new OA\Property(property: 'dokumentasi_thumbnail_url', type: 'string', nullable: true, example: null, description: 'URL thumbnail bila dokumentasi berupa gambar; null jika PDF.'),
        new OA\Property(property: 'lokasi_parsed', ref: '#/components/schemas/GeoJsonPoint', nullable: true),
        new OA\Property(property: 'petugas', ref: '#/components/schemas/UserRef', nullable: true),
        new OA\Property(property: 'laporan', type: 'object', nullable: true, description: 'Ringkasan laporan kekeringan yang disurvei.'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PaginatedSurveiLapangan',
    title: 'PaginatedSurveiLapangan',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'data', type: 'object', properties: [
            new OA\Property(property: 'current_page', type: 'integer', example: 1),
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/SurveiLapangan')),
            new OA\Property(property: 'per_page', type: 'integer', example: 25),
            new OA\Property(property: 'total', type: 'integer', example: 1),
        ]),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'SurveiGeolistrik',
    title: 'SurveiGeolistrik',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'SVG261100001'),
        new OA\Property(property: 'id_laporan_geolistrik', type: 'string', example: 'GEO261000001'),
        new OA\Property(property: 'id_petugas', type: 'string', example: 'PTG2611000001'),
        new OA\Property(property: 'tanggal_survei', type: 'string', format: 'date', example: '2026-10-05'),
        new OA\Property(property: 'catatan_hasil', type: 'string', nullable: true, example: 'Akuifer terdeteksi pada kedalaman 55 meter.'),
        new OA\Property(property: 'dokumentasi', type: 'string', nullable: true, example: 'survei/geolistrik/SurveiGeolistrik-2026-11-a8f9c2d1b4.pdf'),
        new OA\Property(property: 'dokumentasi_url', type: 'string', nullable: true, example: 'http://localhost:8000/storage/survei/geolistrik/SurveiGeolistrik-2026-11-a8f9c2d1b4.pdf'),
        new OA\Property(property: 'dokumentasi_thumbnail_url', type: 'string', nullable: true, example: null, description: 'URL thumbnail bila dokumentasi berupa gambar; null jika PDF.'),
        new OA\Property(property: 'waktu_input', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'petugas', ref: '#/components/schemas/UserRef', nullable: true),
        new OA\Property(property: 'titik_mata_air', type: 'array', items: new OA\Items(ref: '#/components/schemas/TitikMataAir')),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'TitikMataAir',
    title: 'TitikMataAir',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'TMA261100001'),
        new OA\Property(property: 'id_survei_geolistrik', type: 'string', example: 'SVG261100001'),
        new OA\Property(property: 'lokasi_parsed', ref: '#/components/schemas/GeoJsonPoint', nullable: true),
        new OA\Property(property: 'foto_scan', type: 'string', example: 'mata-air/MataAir-2026-10-dummy00001.webp'),
        new OA\Property(property: 'foto_scan_url', type: 'string', nullable: true, example: 'http://localhost:8000/storage/mata-air/MataAir-2026-10-dummy00001.webp'),
        new OA\Property(property: 'foto_scan_thumbnail_url', type: 'string', nullable: true, example: 'http://localhost:8000/storage/mata-air/thumbs/MataAir-2026-10-dummy00001.webp'),
        new OA\Property(property: 'keterangan', type: 'string', nullable: true, example: 'Potensi akuifer air tanah'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PaginatedTitikMataAir',
    title: 'PaginatedTitikMataAir',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'data', type: 'object', properties: [
            new OA\Property(property: 'current_page', type: 'integer', example: 1),
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/TitikMataAir')),
            new OA\Property(property: 'per_page', type: 'integer', example: 50),
            new OA\Property(property: 'total', type: 'integer', example: 2),
        ]),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'TujuanDropingAir',
    title: 'TujuanDropingAir',
    properties: [
        new OA\Property(property: 'id', type: 'string', enum: ['TDA01', 'TDA02', 'TDA03', 'TDA04'], example: 'TDA01'),
        new OA\Property(property: 'nama_tujuan', type: 'string', example: 'Kebutuhan Rumah Tangga'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'StatusPengaduan',
    title: 'StatusPengaduan',
    properties: [
        new OA\Property(property: 'id', type: 'string', enum: ['SP01', 'SP02', 'SP03', 'SP04'], example: 'SP01'),
        new OA\Property(property: 'status_pengaduan', type: 'string', example: 'Menunggu'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'LogAktivitasAdmin',
    title: 'LogAktivitasAdmin',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'LOG20261104000001'),
        new OA\Property(property: 'id_admin', type: 'string', example: 'ADM2611000001'),
        new OA\Property(property: 'target_id_user', type: 'string', nullable: true, example: 'PTG2611000001'),
        new OA\Property(property: 'aksi', type: 'string', maxLength: 50, enum: ['create_user', 'update_user', 'delete_user', 'tugaskan_petugas', 'tugaskan_petugas_droping_air', 'tugaskan_petugas_geolistrik'], example: 'tugaskan_petugas'),
        new OA\Property(property: 'detail', type: 'string', nullable: true, example: '{"email":"warga@sinergispasial.id","id_role":"wrg"}'),
        new OA\Property(property: 'ip_address', type: 'string', nullable: true, example: '127.0.0.1'),
        new OA\Property(property: 'waktu', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'admin', ref: '#/components/schemas/UserRef', nullable: true),
        new OA\Property(property: 'target_user', ref: '#/components/schemas/UserRef', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PaginatedLogAktivitas',
    title: 'PaginatedLogAktivitas',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'data', type: 'object', properties: [
            new OA\Property(property: 'current_page', type: 'integer', example: 1),
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/LogAktivitasAdmin')),
            new OA\Property(property: 'per_page', type: 'integer', example: 25),
            new OA\Property(property: 'total', type: 'integer', example: 2),
        ]),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'LoginResponse',
    title: 'LoginResponse',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'message', type: 'string', example: 'Login berhasil.'),
        new OA\Property(property: 'data', type: 'object', properties: [
            new OA\Property(property: 'user', ref: '#/components/schemas/UserRef'),
            new OA\Property(property: 'access_token', type: 'string', example: 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiJBRE0yNjExMDAwMDAxIn0.signature'),
            new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
        ]),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'RegisterResponse',
    title: 'RegisterResponse',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'message', type: 'string', example: 'Akun berhasil dibuat'),
        new OA\Property(property: 'data', ref: '#/components/schemas/UserResource'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'UserListResponse',
    title: 'UserListResponse',
    description: 'Koleksi UserResource terpaginasi. `success` ditambahkan lewat ->additional().',
    properties: [
        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/UserResource')),
        new OA\Property(property: 'links', ref: '#/components/schemas/PaginatorLinks'),
        new OA\Property(property: 'meta', ref: '#/components/schemas/PaginatorMeta'),
        new OA\Property(property: 'success', type: 'boolean', example: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'UserDetailResponse',
    title: 'UserDetailResponse',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'message', type: 'string', example: 'Data pengguna berhasil diperbarui.'),
        new OA\Property(property: 'data', ref: '#/components/schemas/UserResource'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'UserResourceWrapped',
    title: 'UserResourceWrapped',
    description: 'Pembungkus standar JsonResource Laravel `{ "data": UserResource }`.',
    properties: [
        new OA\Property(property: 'data', ref: '#/components/schemas/UserResource'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'KatalogItem',
    title: 'KatalogItem',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'katalog-embung'),
        new OA\Property(property: 'slug', type: 'string', example: 'embung'),
        new OA\Property(property: 'judul', type: 'string', example: 'Data Embung'),
        new OA\Property(property: 'kategori', type: 'string', example: 'Sumber Daya Air'),
        new OA\Property(property: 'deskripsi', type: 'string', example: 'Data sebaran titik penampung air permukaan (embung)...'),
        new OA\Property(property: 'deskripsi_singkat', type: 'string', example: 'Data sebaran titik penampung air permukaan (embung)...'),
        new OA\Property(property: 'tipe_geometri', type: 'string', nullable: true, example: 'Point'),
        new OA\Property(property: 'gambar', type: 'string', nullable: true, example: 'http://localhost:8000/storage/katalog/Katalog-2026-12-a8f9c2d1b4.webp'),
        new OA\Property(property: 'thumbnail_url', type: 'string', nullable: true, example: '/assets/thumbnails/katalog-embung.webp'),
        new OA\Property(property: 'layer_key', type: 'string', nullable: true, example: 'embung'),
        new OA\Property(property: 'geojson_endpoint', type: 'string', nullable: true, example: '/api/v1/peta/sebaran-embung'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'RiwayatPenugasanItem',
    title: 'RiwayatPenugasanItem',
    properties: [
        new OA\Property(property: 'id', type: 'string', example: 'RWP261200001'),
        new OA\Property(property: 'jenis_laporan', type: 'string', enum: ['kekeringan', 'droping_air', 'geolistrik'], example: 'droping_air'),
        new OA\Property(property: 'id_laporan', type: 'string', example: 'DRP261000001'),
        new OA\Property(property: 'nomor_tiket', type: 'string', example: 'DRP261000001'),
        new OA\Property(property: 'sumber', type: 'string', enum: ['feedback', 'tugaskan', 'backfill'], example: 'tugaskan'),
        new OA\Property(
            property: 'petugas_snapshot',
            type: 'array',
            items: new OA\Items(
                type: 'object',
                properties: [
                    new OA\Property(property: 'id', type: 'string', example: 'PTG2611000001'),
                    new OA\Property(property: 'nama_panjang', type: 'string', example: 'Budi Santoso'),
                ],
            ),
        ),
        new OA\Property(property: 'catatan', type: 'string', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'penugas', ref: '#/components/schemas/UserRef', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'PaginatedRiwayatPenugasan',
    title: 'PaginatedRiwayatPenugasan',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'data', type: 'object', properties: [
            new OA\Property(property: 'current_page', type: 'integer', example: 1),
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/RiwayatPenugasanItem')),
            new OA\Property(property: 'per_page', type: 'integer', example: 25),
            new OA\Property(property: 'total', type: 'integer', example: 2),
        ]),
    ],
    type: 'object',
)]
class Schemas
{
    //
}
