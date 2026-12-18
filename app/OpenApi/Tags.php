<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Daftar tag OpenAPI beserta deskripsinya.
 *
 * Tag dideklarasikan lewat atribut OA\OpenApi (properti `tags`) karena
 * OA\Tag yang berdiri sendiri pada sebuah kelas tidak dikenali analyser,
 * sedangkan OA\Tag yang ditumpuk pada satu kelas hanya menyisakan yang pertama.
 */
#[OA\OpenApi(
    tags: [
        new OA\Tag(name: 'Authentication', description: 'Registrasi, login, lupa/atur ulang password, dan sesi token. (Catatan: rute alias lama `/api/v1/auth/*` tetap aktif untuk kompatibilitas mundur frontend).'),
        new OA\Tag(name: 'Profil', description: 'Melihat dan memperbarui profil akun yang sedang login.'),
        new OA\Tag(name: 'Admin - Pengguna', description: 'Manajemen akun pengguna oleh Admin BPBD dan Super Admin.'),
        new OA\Tag(name: 'Admin - Log Audit', description: 'Riwayat aksi admin pada manajemen pengguna.'),
        new OA\Tag(name: 'Master Data Wilayah', description: 'Daftar desa dan resolusi koordinat ke wilayah desa/kecamatan.'),
        new OA\Tag(name: 'Geocoding', description: 'Pencarian lokasi alamat dan deteksi alamat lengkap dari titik koordinat.'),
        new OA\Tag(name: 'Katalog Data Spasial', description: 'Katalog dataset geoportal resmi JANGKAR dan titik embung.'),
        new OA\Tag(name: 'Peta Spasial', description: 'Feed GeoJSON untuk WebGIS: layer sebaran laporan, poligon desa, dan poligon kecamatan.'),
        new OA\Tag(name: 'Laporan Kekeringan', description: 'Pelaporan kekeringan oleh warga/tamu dan verifikasi oleh admin.'),
        new OA\Tag(name: 'Droping Air', description: 'Permohonan bantuan droping air bersih dan verifikasi armadanya.'),
        new OA\Tag(name: 'Geolistrik', description: 'Permohonan survei geolistrik, hasil survei, dan katalog titik mata air.'),
        new OA\Tag(name: 'Survei Lapangan', description: 'Catatan hasil survei lapangan oleh petugas.'),
    ],
)]
class Tags
{
    //
}
