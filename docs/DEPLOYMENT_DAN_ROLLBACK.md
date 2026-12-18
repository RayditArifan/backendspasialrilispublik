# Panduan Build, Deployment, Rollback & Evaluasi Konfigurasi

Dokumen ini merupakan prosedur operasional standar (*Standard Operating Procedure*) untuk proses *build*, *deployment*, pemulihan darurat (*rollback*), serta evaluasi manajemen konfigurasi pada layanan back-end **Spatial Data Service (SDS) - Sinergi Spasial** (`backendspasial`).

- **Arsitektur Produksi (*Decoupled*):**
  - **Backend API:** Laravel 13 (`^13.17`, PHP `8.4.28`) pada **Shared/Cloud Hosting cPanel CloudLinux 8 LVE** (Jagoan Hosting), misal subdomain `https://api.sijangkar.com` dengan *Document Root* `/home/<user_cpanel>/backendspasial/public` (kode sumber di luar `public_html`).
  - **Database Spasial:** **Neon Serverless PostgreSQL 18.7 + PostGIS** region `AWS ap-southeast-1` (ekstensi `postgis` & `pgcrypto` aktif), terpisah dari cPanel yang umumnya hanya menyediakan MySQL/MariaDB.
  - **Frontend:** Aplikasi Next.js terpisah yang mengakses REST API `/api/v1` menggunakan **JWT Bearer Token** (`php-open-source-saver/jwt-auth`, `supports_credentials = false`).
- **Referensi Terkait:** [README.md](../README.md), [CHANGELOG.md](../CHANGELOG.md), [API_TESTING_SWAGGER.md](API_TESTING_SWAGGER.md), dan [MIGRASI_SEEDER_WILAYAH.md](MIGRASI_SEEDER_WILAYAH.md).

---

## 1. Prasyarat Infrastruktur (cPanel CloudLinux 8 + Neon PostgreSQL)

Pastikan seluruh komponen berikut aktif sebelum menjalankan deployment:

| Komponen | Kebutuhan Minimum | Keterangan di Proyek |
|---|---|---|
| **PHP** | `^8.4` | Aktifkan melalui *CloudLinux PHP Selector* / *EasyApache*: `pdo_pgsql`, `pgsql`, `gd`, `intl`, `mbstring`, `xml`, `bcmath`, `zip`, `fileinfo`, dan **`sodium`** (wajib untuk `lcobucci/jwt`). Jika terjadi konflik driver MySQL (`pdo_mysql skipped as conflicting`), gunakan varian native (`nd_pdo_mysql` / `nd_mysqli` / `mysqlnd`). |
| **Composer** | Versi `2.x` (teruji `2.11.4`) | Mendukung `wikimedia/composer-merge-plugin` untuk membaca `Modules/*/composer.json`. Pada shared hosting dengan `diseval`, pasang di user-space (`~/bin/composer`) via `curl`, verifikasi SHA-384, dan jalankan dengan `-d allow_url_fopen=1`. |
| **Database** | PostgreSQL + PostGIS (Neon 18.7) | Pastikan akses outbound port `5432` terbuka dari cPanel ke Neon serta ekstensi `postgis` dan `pgcrypto` aktif. |
| **Web Server** | Apache / LiteSpeed (cPanel) | Pertahankan `.htaccess` cPanel (atau amankan sebelum `git checkout`), `php.ini`, `.user.ini`, dan `.well-known/` (AutoSSL). Pastikan header `Authorization` diteruskan ke PHP. |
| **Raster Engine *(Opsional)*** | `uv` + Python `3.12` | Pasang `uv` di `~/.local/bin` (user-space) dan Python `3.12` (`uv python install 3.12`) untuk menghindari error *syntax* Python `3.6` bawaan CloudLinux 8; berkas [.python-version](../.python-version) sudah menyematkan `3.12`. |

### Penataan Direktori & Keamanan di cPanel
1. **Simpan source code di luar `public_html`**, misalnya pada `/home/<user_cpanel>/backendspasial`, agar `.env`, `storage/`, dan `Modules/` tidak dapat diakses dari browser.
2. **Arahkan Document Root** domain/subdomain API (mis. `api.sijangkar.com`) ke `/home/<user_cpanel>/backendspasial/public`.
3. Pastikan izin direktori `storage/` dan `bootstrap/cache/` dapat ditulis oleh user web server (`755` atau `775`).

### Variabel Lingkungan Produksi (`.env`) yang Wajib Diperiksa
| Variabel | Nilai Produksi yang Disarankan | Catatan |
|---|---|---|
| `APP_ENV` | `production` | Menonaktifkan mode pengembangan. |
| `APP_DEBUG` | `false` | Mencegah kebocoran *stack trace* dan konfigurasi saat terjadi error. |
| `APP_URL` | `https://api.<domain-anda>` | Harus sesuai domain publik agar URL aset/storage valid. |
| `FRONTEND_URL` | `https://<domain-frontend-expo>` | URL aplikasi WebGIS Next.js. |
| `CORS_ALLOWED_ORIGINS` | `https://<domain-frontend-expo>` | Daftar origin diizinkan oleh [config/cors.php](../config/cors.php) (dipisah koma bila lebih dari satu). |
| `L5_SWAGGER_CONST_HOST` | `https://api.<domain-anda>` | Basis URL server yang tampil pada Swagger UI. |
| `DB_CONNECTION`, `DB_SSLMODE` | `pgsql`, `require` | Wajib SSL saat terhubung ke Neon Serverless PostgreSQL. |
| `DB_PASSWORD` | `'endpoint=<endpoint-id>$<password>'` | Untuk `libpq` CloudLinux 8 yang belum mengirim TLS SNI, awali password dengan `endpoint=<id>$` dan bungkus kutip tunggal `'...'` agar `$` tidak diinterpolasi Dotenv. |
| `APP_KEY`, `JWT_SECRET`, `ID_MASKING_KEY` | Di-generate unik di server | Jangan mengganti `ID_MASKING_KEY` di tengah operasional tanpa rencana rotasi karena memengaruhi token ID terenkripsi yang sedang beredar. |

---

## 2. Diagram Alur Release, Deployment & Rollback

```mermaid
flowchart TD
    A["Persiapan Rilis & Cek CI Hijau"] --> B["Backup DB (pg_dump) & Media (storage/app/public)"]
    B --> C["Aktifkan Mode Maintenance (artisan down)"]
    C --> D["Tarik Kode Tag/Branch Target & Build Composer"]
    D --> E["Jalankan Migrasi Aman (artisan migrate --force)"]
    E --> F["Regenerasi Swagger & Optimasi Cache (artisan optimize)"]
    F --> G["Nonaktifkan Maintenance (artisan up) & Smoke Test"]
    G --> H{"Smoke Test Lolos?"}
    H -- Ya --> I["Deployment Selesai & Pantau Log"]
    H -- Tidak --> J["Aktifkan Kembali artisan down"]
    J --> K["Rollback Kode ke Tag Stabil Sebelumnya"]
    K --> L["Rollback Migrasi atau Restore pg_dump"]
    L --> M["Clear Cache, artisan optimize & artisan up"]
```

---

## 3. Bagian A — Deployment Awal (*Fresh Deployment* di cPanel + Neon)

Gunakan tahapan ini saat memasang sistem pertama kali dari nol di cPanel Jagoan Hosting dengan database Neon.

1. **Siapkan Basis Data PostgreSQL + PostGIS di Neon (atau VPS)**
   Buat database pada konsol Neon (`ap-southeast-1`), pastikan port `5432` dapat diakses outbound dari cPanel, lalu aktifkan ekstensi wajib:
   ```sql
   CREATE EXTENSION IF NOT EXISTS postgis;
   CREATE EXTENSION IF NOT EXISTS pgcrypto;
   ```

2. **Tarik Kode Private Repository & Amankan Berkas Bawaan cPanel**
   - Untuk *private repository* kolaborator di GitHub, gunakan HTTPS + **Classic Personal Access Token (PAT)** ber-scope `repo`.
   - Jika folder target di cPanel sudah berisi `.htaccess`, `php.ini`, `.user.ini`, atau `.well-known/` (AutoSSL), cadangkan `.htaccess` terlebih dahulu sebelum `git checkout` agar konfigurasi server dan SSL tidak tertimpa.
   - Jika `diseval` memblokir `composer dump-autoload` pasca terbentuknya `vendor/composer/installed.php`, cukup andalkan hasil `composer install --no-dev --optimize-autoloader` via user-space `~/bin/composer`:
   ```bash
   cd /home/<user_cpanel>
   git clone https://<github-user>:<classic-pat>@github.com/atsilaah/backendspasial.git backendspasial
   cd backendspasial
   php -d allow_url_fopen=1 ~/bin/composer install --no-dev --optimize-autoloader
   ```

3. **Konfigurasi `.env` & Generate Kunci Keamanan**
   ```bash
   cp .env.example .env
   # Sesuaikan APP_ENV=production, APP_DEBUG=false, APP_URL, FRONTEND_URL, CORS_ALLOWED_ORIGINS,
   # L5_SWAGGER_CONST_HOST, serta koneksi Neon:
   # DB_CONNECTION=pgsql, DB_HOST=<neon-host>, DB_SSLMODE=require,
   # DB_PASSWORD='endpoint=<endpoint-id>$<password>'
   php artisan key:generate
   php artisan jwt:secret
   ```
   > [!IMPORTANT]
   > - Isi `ID_MASKING_KEY` pada `.env` (mis. string acak 32+ karakter dari `openssl rand -base64 32`) agar enkripsi ID tiket konsisten di seluruh modul.
   > - Jika `php -r` dan `tinker` diblokir oleh `diseval`, buat string acak di mesin lokal (`openssl rand -base64 32`) lalu tempel langsung ke `.env`.

4. **Hubungkan Storage & Cek Izin Folder**
   ```bash
   php artisan storage:link
   chmod -R 775 storage bootstrap/cache
   ```
   Jika `exec()` dinonaktifkan di `disable_functions` sehingga `php artisan storage:link` gagal, buat *symlink* Linux secara manual:
   ```bash
   ln -s /home/<user_cpanel>/backendspasial/storage/app/public /home/<user_cpanel>/backendspasial/public/storage
   ```

5. **Jalankan Migrasi, Seeder Produksi vs Demo, & Build Dokumentasi API**
   ```bash
   php artisan migrate --force
   ```
   Pisahkan **seeder master produksi** (agar tabel transaksi `laporan_*`, `survei_*`, dan `feedback_*` tetap bersih) dari seeder dummy demo:
   ```bash
   php artisan db:seed --class="Modules\Auth\Database\Seeders\AuthDatabaseSeeder" --force
   php artisan db:seed --class="Modules\MasterData\Database\Seeders\MasterDataDatabaseSeeder" --force
   php artisan db:seed --class="Modules\Auth\Database\Seeders\SuperAdminSeeder" --force
   php artisan db:seed --class="Modules\MasterData\Database\Seeders\KatalogDataSeeder" --force
   php artisan db:seed --class="Modules\AnalisisPotensiKekeringan\Database\Seeders\AnalisisPotensiKekeringanDatabaseSeeder" --force
   ```
   *(Opsional — **khusus demo Expo / staging** bila ingin mengisi data dummy pengguna dan laporan, jalankan juga `DummyUserSeeder` dan `LaporanDummyDataSeeder` atau `php artisan db:seed --force`. Untuk seeder raster pada cPanel dengan Python bawaan 3.6, pastikan `uv` sudah terpasang di `~/.local/bin` dan Python `3.12` tersedia via [.python-version](../.python-version)).*

   Lalu bangun spesifikasi Swagger dan cache aplikasi:
   ```bash
   php artisan l5-swagger:generate
   php artisan optimize
   ```

---

## 4. Bagian B — Prosedur Update Rilis (*Build, Backup, Deploy & Verification*)

Gunakan tahapan ini setiap kali menaikkan versi baru ke VPS produksi.

### Tahap 1 — Pra-Deploy & Backup Wajib
1. Pastikan seluruh pengecekan CI pada [.github/workflows/ci.yml](../.github/workflows/ci.yml) dan [.github/workflows/pre-deploy-check.yml](../.github/workflows/pre-deploy-check.yml) berstatus **hijau (lulus)** sebelum melakukan rilis.
2. **Backup PostgreSQL + PostGIS (Neon / VPS)** dengan `pg_dump` format custom (`-F c`) agar mendukung pemulihan selektif maupun penuh:
   ```bash
   mkdir -p /home/<user_cpanel>/backups
   pg_dump "postgresql://<db_user>:<db_password>@<db_host>:5432/<db_name>?sslmode=require" \
     -F c -b -v -f "/home/<user_cpanel>/backups/sds_db_$(date +%Y%m%d_%H%M%S).dump"
   ```
3. **Backup Media Upload (`storage/app/public`)**:
   ```bash
   tar -czf "/home/<user_cpanel>/backups/sds_media_$(date +%Y%m%d_%H%M%S).tar.gz" \
     -C /home/<user_cpanel>/backendspasial storage/app/public
   ```

### Tahap 2 — Maintenance Mode, Tarik Kode & Build
```bash
cd /home/<user_cpanel>/backendspasial
php artisan down --retry=60

git fetch --all --tags
git checkout <tag_atau_branch_rilis>   # contoh: git checkout v0.3.6 atau git pull origin main

php -d allow_url_fopen=1 ~/bin/composer install --no-dev --optimize-autoloader
```
*(Catatan: pada lingkungan tanpa `diseval`, jalankan `composer install --no-dev --optimize-autoloader && composer dump-autoload`. Jika ada perubahan tampilan Vite pada `resources/`, jalankan juga `npm ci && npm run build`).*

### Tahap 3 — Migrasi Aman, Sinkronisasi Media & Optimasi Cache
```bash
php artisan migrate:status
php artisan migrate --force
```
- Jika terdapat media lama sebelum fitur thumbnail aktif, jalankan backfill thumbnail:
  ```bash
  php artisan media:generate-thumbnails
  ```
- Regenerasi dokumentasi OpenAPI dan segarkan seluruh cache framework (mengakomodasi cache config, event, route, dan view sekaligus):
  ```bash
  php artisan l5-swagger:generate
  php artisan optimize:clear
  php artisan optimize
  php artisan up
  ```
> [!TIP]
> Setiap kali mengubah nilai pada `.env` (seperti `FRONTEND_URL` atau `L5_SWAGGER_CONST_HOST`), wajib jalankan `php artisan optimize:clear` lalu `php artisan optimize` agar perubahan terbaca oleh aplikasi.

### Tahap 4 — Verifikasi Pasca-Deploy (*Smoke Test* & CORS Preflight)
Lakukan pengecekan cepat langsung ke domain API produksi (mis. `https://api.sijangkar.com`):
1. Health check aplikasi: `GET https://api.<domain-anda>/up` → mengembalikan status `200 OK`.
2. Dokumentasi API: buka `https://api.<domain-anda>/api/documentation` → memastikan Swagger UI termuat.
3. Endpoint inti WebGIS & SDS:
   - `GET /api/v1/katalog`
   - `GET /api/v1/peta/laporan-daerah`
   - `GET /api/v1/analisis-potensi-kekeringan/aktif` dan `.../image`
4. **Uji *CORS Preflight* (`OPTIONS`):** pastikan origin asing ditolak (tanpa header `Access-Control-Allow-Origin`) sedangkan origin resmi frontend diizinkan:
   ```bash
   curl -i -s -X OPTIONS -H "Origin: https://evil.com" -H "Access-Control-Request-Method: GET" \
     https://api.<domain-anda>/api/v1/katalog
   curl -i -s -X OPTIONS -H "Origin: https://<domain-frontend-expo>" -H "Access-Control-Request-Method: GET" \
     https://api.<domain-anda>/api/v1/katalog
   ```
5. Periksa log aplikasi untuk memastikan tidak ada galat 500 baru:
   ```bash
   tail -n 50 storage/logs/laravel.log
   ```

---

## 5. Bagian C — Prosedur Rollback (Pemulihan Darurat)

Jika *Smoke Test* gagal atau ditemukan *bug* kritis setelah rilis, lakukan langkah pemulihan berikut secara berurutan:

1. **Aktifkan Mode Pemeliharaan & Kembalikan Kode**
   ```bash
   cd /home/<user_cpanel>/backendspasial
   php artisan down --retry=60

   git checkout <tag_atau_commit_stabil_sebelumnya>
   composer install --no-dev --optimize-autoloader
   composer dump-autoload
   ```

2. **Pulihkan Skema & Data PostgreSQL (Pilih Sesuai Jenis Perubahan Migrasi)**
   - **Skenario 1 — Migrasi baru bersifat aditif dan memiliki `down()` yang aman:**
     ```bash
     php artisan migrate:rollback --step=<jumlah_batch_atau_langkah> --force
     ```
   - **Skenario 2 — Migrasi mengubah/menghapus kolom atau menjalankan DDL `DB::unprepared`** *(contoh: normalisasi kolom `id_petugas` ke tabel pivot)*:
     Jangan gunakan `migrate:rollback` parsial; lakukan **restore penuh** dari berkas `pg_dump` yang dibuat pada Tahap 1:
     ```bash
     pg_restore --clean --if-exists --no-owner -U <db_user> -h 127.0.0.1 -p 5432 \
       -d <db_name> /home/<user_cpanel>/backups/sds_db_<timestamp>.dump
     ```
   - *(Opsional)* Jika ada berkas media yang terhapus/tertimpa selama rilis bermasalah, pulihkan arsip media:
     ```bash
     tar -xzf /home/<user_cpanel>/backups/sds_media_<timestamp>.tar.gz \
       -C /home/<user_cpanel>/backendspasial
     ```

3. **Bersihkan Cache, Hidupkan Aplikasi & Uji Ulang**
   ```bash
   php artisan optimize:clear
   php artisan l5-swagger:generate
   php artisan optimize
   php artisan up
   ```
   Ulangi *Smoke Test* pada Tahap 4 untuk memastikan layanan kembali normal.

---

## 6. Bagian D — Evaluasi Manajemen Konfigurasi & Deployment

Bagian ini merangkum hasil evaluasi proses *Configuration Management* dan *Deployment* selama pengembangan modul **Spatial Data Service (SDS)**:

### 1. Aspek yang Sudah Berjalan Baik
- **Pengelolaan Source Code & Versioning:** Penggunaan GitHub Private Repository dengan pembagian branch fitur (`main`, `habib`, `modul-potensi-kekeringan`) dan dokumentasi histori perubahan terstruktur di [CHANGELOG.md](../CHANGELOG.md) (mengikuti *Keep a Changelog* dan *Semantic Versioning*).
- **Otomasi Continuous Integration (CI):** Penerapan dua workflow terpisah di GitHub Actions: [.github/workflows/ci.yml](../.github/workflows/ci.yml) (pengujian otomatis PHPUnit dengan `postgis/postgis:16-3.4` + PHP 8.4) dan [.github/workflows/pre-deploy-check.yml](../.github/workflows/pre-deploy-check.yml) (validasi build, lint, Swagger, & cache produksi).
- **Arsitektur Produksi Decoupled & Hardening CORS:** Pemisahan backend API (`api.sijangkar.com` di CloudLinux 8) dengan database spasial (**Neon Serverless PostgreSQL 18.7 + PostGIS**) serta penguncian origin CORS secara dinamis melalui [config/cors.php](../config/cors.php).
- **Keamanan Pengujian Basis Data:** Isolasi database uji `backendspasial_testing` pada [phpunit.xml](../phpunit.xml) disertai *safety guard* di [tests/TestCase.php](../tests/TestCase.php) yang memblokir eksekusi tes jika mengarah ke database non-testing.

### 2. Kendala Nyata di Produksi & Solusinya
- **Pembatasan Shared Hosting (`diseval` & `disable_functions`):** Ekstensi `diseval` memblokir `eval()`, `php -r`, `tinker`, serta `composer dump-autoload` pasca terbentuknya `vendor/composer/installed.php`, sementara `exec()` dinonaktifkan sehingga `php artisan storage:link` gagal. Solusinya adalah memasang Composer user-space (`~/bin/composer` + `-d allow_url_fopen=1`), mengandalkan `--optimize-autoloader` saat `composer install --no-dev`, dan membuat *symlink* `public/storage` manual via `ln -s`.
- **Koneksi Neon & `libpq` Lama CloudLinux 8:** Muncul galat `SQLSTATE[08006] ERROR: Endpoint ID is not specified` karena `libpq` bawaan OS belum mengirim TLS SNI. Solusinya tanpa mengubah *core* Laravel: menambahkan prefix `endpoint=<endpoint-id>$` pada `DB_PASSWORD` (dibungkus kutip tunggal `'...'` di `.env`) serta `DB_SSLMODE=require`.
- **Ekstensi PHP Selector (`sodium` & konflik MySQL):** `lcobucci/jwt` membutuhkan ekstensi `sodium` aktif pada PHP 8.4 agar `composer install --no-dev` sukses tanpa `composer update`, sedangkan konflik `pdo_mysql` diatasi dengan memilih varian *native driver* (`nd_pdo_mysql`/`nd_mysqli`/`mysqlnd`).
- **Python 3.6 Bawaan OS pada Raster Engine:** `process_raster.py` gagal dengan `SyntaxError: future feature annotations is not defined`. Solusinya adalah memasang `uv` di user-space (`~/.local/bin`) beserta Python 3.12 (`uv python install 3.12`) dan menyematkan [.python-version](../.python-version).
- **Kegagalan `view:cache` & `l5-swagger:generate` pada `--no-dev`:** `php artisan optimize` sempat gagal karena folder kosong `Modules/AnalisisPotensiKekeringan/resources/views` tidak ikut ter-track Git, dan `l5-swagger:generate` gagal membaca kelas `*Test` tanpa PHPUnit saat `--no-dev`. Solusinya adalah menambahkan `.gitkeep` pada folder `views` modul tersebut dan mengecualikan `Modules/*/tests` pada `scanOptions.exclude` di [config/l5-swagger.php](../config/l5-swagger.php).

### 3. Rekomendasi Peningkatan Berkelanjutan
1. **Penambahan Pengecekan Gaya Kode di CI:** Memastikan seluruh modul lolos `./vendor/bin/pint --test` agar konsistensi gaya kode Laravel Pint dapat diaktifkan penuh di CI sebelum *merge*.
2. **Standarisasi Tag Rilis & Backup Terjadwal:** Menetapkan *Git tag* resmi (`v1.0.0`) setelah seluruh revisi akhir selesai serta menjadwalkan *cron job* `pg_dump` berkala terhadap database Neon selama kegiatan Expo dan operasional mitra berlangsung.
