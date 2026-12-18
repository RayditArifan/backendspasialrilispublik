# backendspasial
Aturan Codespace (Boleh ditambah/dikurangin)
1. Selalu Dokumentasikan kode yang dipush di sini, untuk memudahkan maintenance dan perbaikan bug

## Dokumentasi & Uji API (Swagger)

Seluruh endpoint API (`/api/v1/**`) didokumentasikan dengan atribut OpenAPI pada
controller, dan dapat dicoba langsung dari Swagger UI:


php artisan l5-swagger:generate  atau: composer swagger
php artisan serve --host=127.0.0.1 --port=8000


- Swagger UI: <http://127.0.0.1:8000/api/documentation>
- Spesifikasi mentah: <http://127.0.0.1:8000/docs>

Langkah lengkap mengetes API — prasyarat data, akun uji, urutan skenario,
pengujian unggah berkas dan rate limit, sampai daftar temuan bug — ada di
[docs/API_TESTING_SWAGGER.md](docs/API_TESTING_SWAGGER.md).

## Daftar Dokumentasi

| Dokumen | Keterangan |
|---|---|
| [CHANGELOG.md](CHANGELOG.md) | Riwayat rilis per versi (Sprint 1–3 dan pembaruan berkala) |
| [docs/DOKUMENTASI_ENDPOINT_API.md](docs/DOKUMENTASI_ENDPOINT_API.md) | Katalog lengkap endpoint REST API, aturan role, dan skema request/response |
| [docs/DOKUMENTASI_PERUBAHAN_BACKEND.md](docs/DOKUMENTASI_PERUBAHAN_BACKEND.md) | Catatan refactoring WebGIS, optimasi query, dan pembaruan arsitektur back-end |
| [docs/DEPLOYMENT_DAN_ROLLBACK.md](docs/DEPLOYMENT_DAN_ROLLBACK.md) | Panduan *build*, deployment VPS cPanel, backup `pg_dump`, *rollback*, dan evaluasi konfigurasi |
| [docs/API_TESTING_SWAGGER.md](docs/API_TESTING_SWAGGER.md) | Runbook pengujian API dengan Swagger UI dan daftar kredensial uji |
| [docs/cara-pakai-swagger.html](docs/cara-pakai-swagger.html) | Panduan visual penggunaan Swagger UI |
| [docs/MIGRASI_SEEDER_WILAYAH.md](docs/MIGRASI_SEEDER_WILAYAH.md) | Dokumentasi migrasi dan seeder data wilayah `kecamatan` dan `desa` (kode PUM) |

## Setup Singkat (Lokal / Development & Produksi)

Prasyarat utama: **PHP 8.4+** (`pdo_pgsql`, `pgsql`, `gd`, `intl`, `sodium`), **Composer 2**, **PostgreSQL + PostGIS** (lokal atau Neon Serverless), serta opsional **`uv`** + **Python 3.12** ([.python-version](.python-version)) bila menjalankan ulang pemrosesan raster GeoTIFF melalui `php artisan analisis-kekeringan:proses-raster`.

```bash
composer install
composer dump-autoload
cp .env.example .env
# Atur DB_CONNECTION=pgsql, kredensial PostgreSQL/Neon (DB_SSLMODE=require bila cloud),
# ID_MASKING_KEY, dan CORS_ALLOWED_ORIGINS
php artisan key:generate
php artisan jwt:secret
php artisan storage:link   # Pada cPanel tanpa exec(), pakai ln -s ke public/storage
php artisan migrate --seed # Untuk produksi awal tanpa dummy transaksi, jalankan seeder master saja
php artisan l5-swagger:generate
```

Untuk menjalankan suite pengujian otomatis (memerlukan database uji `backendspasial_testing` dengan ekstensi PostGIS sesuai [phpunit.xml](phpunit.xml)):

```bash
php artisan test
```
