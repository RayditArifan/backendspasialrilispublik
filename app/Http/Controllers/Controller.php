<?php

namespace App\Http\Controllers;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'API Sinergi Spasial Backend',
    description: "Dokumentasi REST API Sinergi Spasial - Pelaporan Kekeringan, Droping Air, Geolistrik, dan Data Spasial Kab. Jember.\n\n**Panduan Singkat Demo Swagger:**\n1. Panggil `POST /api/v1/login` dengan akun seeder (password semua akun dummy: `password`):\n   - Super Admin: `superadmin@sinergispasial.id`\n   - Admin BPBD: `admin@sinergispasial.id`\n   - Petugas Lapangan: `budi.santoso@gmail.com`\n   - Warga: `siti.aminah@gmail.com`\n2. Salin `data.access_token` lalu klik tombol **Authorize** di kanan atas dan tempel token (tanpa awalan `Bearer `).\n3. **Catatan ID Masking (Deterministik SIV):** Response JSON menyamarkan field `id` dan ID relasi secara deterministik dan konsisten di seluruh endpoint menggunakan pola Synthetic IV + AES-128-CTR + HMAC-SHA256 untuk kebutuhan URL/routing API, sedangkan field **`nomor_tiket`** tetap menampilkan kode tiket asli (mis. `KKR261000001`, `DRP261000003`, `GEO261000001`) agar mudah dibaca di UI Frontend. Untuk path parameter (`{id}`, `{user}`), filter query (`id`, `nomor_tiket`, `nomor_referensi`, `id_admin`, `target_id_user`, `id_laporan`), maupun payload relasi body, API mendukung baik ID asli maupun token tersamar."
)]
#[OA\Server(
    url: L5_SWAGGER_CONST_HOST,
    description: 'Server API Utama (Localhost)'
)]
#[OA\Server(
    url: 'http://127.0.0.1:8000',
    description: 'Server API Utama (127.0.0.1)'
)]
#[OA\SecurityScheme(
    securityScheme: 'sanctum',
    type: 'http',
    scheme: 'bearer',
    bearerFormat: 'JWT',
    description: 'Masukkan JWT Bearer Token dari `data.access_token` hasil login (tempel token saja tanpa kata Bearer).'
)]
abstract class Controller
{
    //
}
