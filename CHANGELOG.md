# Changelog

Seluruh perubahan penting pada layanan back-end **Spatial Data Service (SDS) - Sinergi Spasial** (`backendspasial`) didokumentasikan pada berkas ini.

Format penulisan mengacu pada [Keep a Changelog](https://keepachangelog.com/id-ID/1.1.0/) dan penomoran versi mengikuti [Semantic Versioning](https://semver.org/).

---

## [Unreleased]

---

## [1.0.0] - 2026-12-17 — Rilis Resmi Produksi

Rilis resmi perdana **Spatial Data Service (SDS) - Sinergi Spasial** (`backendspasial`) siap produksi (*production-ready*), mencakup seluruh fondasi autentikasi, manajemen wilayah & WebGIS, pelaporan/survei kekeringan, droping air, geolistrik, analisis potensi kekeringan raster, riwayat penugasan petugas, serta pengamanan arsitektur *decoupled* (cPanel + Neon PostgreSQL/PostGIS + proxy BFF).

### Added
- **Riwayat Penugasan Tim Petugas / RWP (`Modules/Laporan`):**
  - Menambahkan tabel dan migrasi `riwayat_penugasan_petugas` (`RiwayatPenugasan`, ID prefix `RWP`) beserta *backfill* dari penugasan eksisting dan seeder dummy pada `LaporanDummyDataSeeder`.
  - Menambahkan endpoint pemantauan lintas laporan `GET /api/v1/riwayat-penugasan` (dengan filter `jenis_laporan`, `id_laporan`, `id_petugas`, `ditugaskan_oleh`, `sumber`, `tahun`, `tanggal_dari`, `tanggal_sampai`), endpoint riwayat per laporan (`GET /api/v1/laporan-kekeringan/{id}/riwayat-penugasan`, `GET /api/v1/laporan-droping-air/{id}/riwayat-penugasan`, `GET /api/v1/laporan-geolistrik/{id}/riwayat-penugasan`), serta pengelolaan catatan & hapus khusus Admin (`PUT/DELETE /api/v1/riwayat-penugasan/{id}`).
  - Mencatat riwayat penugasan secara otomatis melalui `SyncsTimPetugas` saat admin melakukan `feedback` atau `tugaskan`, disertai suite uji [tests/Feature/RiwayatPenugasanTest.php](tests/Feature/RiwayatPenugasanTest.php).
- **Hardening Keamanan API, CORS & Proxy Frontend (Lapisan B):**
  - Menambahkan middleware [app/Http/Middleware/VerifyFrontendProxyKey.php](app/Http/Middleware/VerifyFrontendProxyKey.php) untuk memvalidasi header `X-Frontend-Key` (`FRONTEND_PROXY_SECRET`, `FRONTEND_PROXY_SKIP_ROUTES`) ketika API diakses melalui server proxy frontend resmi, beserta pengujian [tests/Feature/FrontendProxyKeyTest.php](tests/Feature/FrontendProxyKeyTest.php).
  - Menambahkan dukungan `TRUSTED_PROXIES` pada [config/app.php](config/app.php) dan `AppServiceProvider` untuk konfigurasi *reverse proxy* produksi.
  - Menambahkan [config/cors.php](config/cors.php) untuk mengunci `allowed_origins` secara dinamis lewat `CORS_ALLOWED_ORIGINS` / `FRONTEND_URL` (`supports_credentials = false`).
- **Kesiapan Build, CI/CD & Runtime Produksi (PHP 8.4 + cPanel + Neon):**
  - Menambahkan workflow CI pre-deploy [.github/workflows/pre-deploy-check.yml](.github/workflows/pre-deploy-check.yml) untuk validasi build Composer `--no-dev`, generate OpenAPI Swagger, dan *caching* konfigurasi/rute/view produksi.
  - Menambahkan [.python-version](.python-version) (`3.12`) untuk konsistensi *raster engine* `uv` pada CloudLinux 8.
  - Menambahkan `Modules/AnalisisPotensiKekeringan/resources/views/.gitkeep` agar `php artisan optimize` (`view:cache`) berjalan bersih pasca-deploy.
- **Dokumentasi Proyek & Runbook Resmi:**
  - Membuka pelacakan direktori `docs/` dari `.gitignore` dan menyertakan dokumentasi lengkap: [docs/DOKUMENTASI_ENDPOINT_API.md](docs/DOKUMENTASI_ENDPOINT_API.md), [docs/DOKUMENTASI_PERUBAHAN_BACKEND.md](docs/DOKUMENTASI_PERUBAHAN_BACKEND.md), [docs/DEPLOYMENT_DAN_ROLLBACK.md](docs/DEPLOYMENT_DAN_ROLLBACK.md), [docs/API_TESTING_SWAGGER.md](docs/API_TESTING_SWAGGER.md), [docs/cara-pakai-swagger.html](docs/cara-pakai-swagger.html), dan [docs/MIGRASI_SEEDER_WILAYAH.md](docs/MIGRASI_SEEDER_WILAYAH.md) beserta indeks tautan di [README.md](README.md).

### Changed
- **Upgrade Platform PHP 8.4:** Meningkatkan kebutuhan versi PHP ke `8.4` pada [composer.json](composer.json), `composer.lock`, workflow CI [.github/workflows/ci.yml](.github/workflows/ci.yml), dan dokumentasi.
- **Kewajiban Foto Laporan (*Breaking Change*) & Konsolidasi Migrasi:**
  - Mewajibkan kolom `foto` laporan kekeringan, droping air, dan geolistrik tidak kosong (`NOT NULL`) pada validasi Form Request, Service, skema OpenAPI ([app/OpenApi/Schemas.php](app/OpenApi/Schemas.php)), dan migrasi basis data.
  - Mengonsolidasikan file migrasi duplikat (`17 -> 8` berkas migrasi).
- **Pembaruan Seeder & Aset Dummy (`LaporanDummyDataSeeder`):**
  - Menambahkan data dummy survei lapangan droping air secara sinkron dengan status, petugas, volume air, dan kronologi permohonan.
  - Menambahkan aset `dummy-kekeringan-tanah.webp` dan `dummy-survei-lapangan.webp`, mengganti lampiran PDF dummy survei lapangan kekeringan ke format WebP, serta menyelaraskan entri penolakan admin agar berbasis deskripsi substantif.
- **Konfigurasi OpenAPI `--no-dev`, Route & `.env.example`:**
  - Mengecualikan direktori `Modules/*/tests` di `scanOptions.exclude` pada [config/l5-swagger.php](config/l5-swagger.php) agar `l5-swagger:generate` berhasil tanpa PHPUnit.
  - Mengubah definisi route `/` di [routes/web.php](routes/web.php) menjadi `Route::view('/', 'welcome')` agar kompatibel dengan `php artisan route:cache`.
  - Menyelaraskan [.env.example](.env.example) ke `pgsql` beserta variabel produksi (`DB_SSLMODE`, `CORS_ALLOWED_ORIGINS`, `FRONTEND_PROXY_SECRET`, `TRUSTED_PROXIES`).
- **Dokumentasi Deployment Decoupled:** Memperbarui [docs/DEPLOYMENT_DAN_ROLLBACK.md](docs/DEPLOYMENT_DAN_ROLLBACK.md), [docs/API_TESTING_SWAGGER.md](docs/API_TESTING_SWAGGER.md), dan [README.md](README.md) untuk arsitektur cPanel CloudLinux 8 + Neon Serverless PostgreSQL 18.7/PostGIS.

### Fixed
- **Otorisasi Detail Laporan Petugas & Aksi RWP (`Modules/Laporan`):**
  - Membatasi akses detail laporan kekeringan (`LaporanKekeringanController::detailLaporan`) dan permohonan geolistrik (`LaporanGeolistrikController::detailPermohonan`) untuk peran Petugas Lapangan (`ptg`) agar hanya dapat mengakses laporan yang ditugaskan kepadanya (`assignedToPetugas`).
  - Membatasi aksi ubah catatan dan hapus entri riwayat penugasan (`PUT/DELETE /api/v1/riwayat-penugasan/{id}`) khusus untuk Admin.
- **Validasi Cache pada CI Pre-Deploy:** Mengganti `php artisan optimize:clear` dengan `config:clear`, `route:clear`, dan `event:clear` pada [.github/workflows/pre-deploy-check.yml](.github/workflows/pre-deploy-check.yml) agar validasi build CI tidak membutuhkan koneksi basis data.

### Security
- **Proteksi Endpoint & Akses Peran:** Menerapkan verifikasi secret header `X-Frontend-Key` melalui `VerifyFrontendProxyKey`, pembatasan asal permintaan lintas domain via `CORS_ALLOWED_ORIGINS`, dukungan `TRUSTED_PROXIES`, dan penegakan *scoping* otorisasi detail laporan untuk `ptg`.

---

## [0.3.6] - 2026-12-12

### Changed
- **Aset & Data Dummy Survei Geolistrik (`Modules/Laporan`):** Menambahkan varian gambar scan resistivitas WebP (`dummy-geolistrik-scan-2.webp`, `dummy-geolistrik-scan-3.webp`, `dummy-geolistrik-tidak-layak.webp`) beserta thumbnail-nya pada `LaporanDummyDataSeeder`, mengganti lampiran PDF dummy pada 13 data `survei_geolistrik` menjadi gambar scan WebP, serta memperbarui uraian `catatan_hasil` dan `keterangan` titik mata air agar mudah dipahami masyarakat awam.

### Fixed
- **Pengujian Fitur Peta Spasial:** Penyesuaian skenario uji pada `tests/Feature/PetaSpasialTest.php`.

---

## [0.3.5] - 2026-12-11

### Added
- **Survei Lapangan & Rekap Volume Droping Air (`Modules/Laporan`):**
  - Menambahkan tabel dan migrasi `survei_droping_air` (termasuk kolom geometri `Point` + indeks GIST) beserta endpoint `POST /api/v1/laporan-droping-air/{id}/survei` untuk petugas lapangan.
  - Menambahkan endpoint `GET /api/v1/laporan-droping-air/rekap-volume` khusus Admin/Super Admin (dengan filter tahun, kecamatan, dan tujuan) serta indeks optimasi rekap.
- **CRUD Katalog Data Spasial & Repository Pattern (`Modules/MasterData`):**
  - Menambahkan tabel `katalog_data`, model `KatalogData`, `KatalogDataSeeder` (6 dataset resmi), Form Request (`StoreKatalogRequest`, `UpdateKatalogRequest`), serta rute `GET /api/v1/katalog/{id}` dan `POST/PUT/DELETE /api/v1/katalog` khusus Admin/Super Admin.
  - Menerapkan **Repository Pattern** (`KatalogDataRepositoryInterface`, `EloquentKatalogDataRepository` dengan *caching* & invalidasi otomatis, `ConfigKatalogDataRepository`) via Dependency Injection di `MasterDataServiceProvider` dan `KatalogDataService`.
- **Dukungan Thumbnail WebP (`FileStorageService` & WebGIS):** Menambahkan pembuatan thumbnail WebP (maks. 360x360 px di subfolder `thumbs/`), perintah Artisan `media:generate-thumbnails` (`GenerateMediaThumbnailsCommand`), serta properti URL thumbnail pada model laporan dan feed GeoJSON `PetaSpasialController`.
- **Continuous Integration (CI):** Menambahkan workflow GitHub Actions (`.github/workflows/ci.yml`) dengan layanan `postgis/postgis:16-3.4`, PHP 8.3, `uv`, migrasi otomatis, dan eksekusi `php artisan test`, serta penambahan pengujian (`KatalogCrudTest`, `KatalogDataRepositoryTest`, `GenerateMediaThumbnailsCommandTest`, dan *guard* skip tes raster saat `uv` belum terpasang).

### Changed
- **Pemisahan ID Masking & Nomor Tiket:** Memisahkan field `id` terenkripsi (untuk *routing* URL) dengan field `nomor_tiket` asli (untuk tampilan *front-end* dan filter query `nomor_tiket`), termasuk pembaruan layer GeoJSON dan dokumentasi OpenAPI Swagger.
- **Kompresi & Penggantian Media:** Mendukung kompresi dokumentasi multi-format serta penggantian gambar WebP katalog di `FileStorageService`, sekaligus perapian gaya kode dengan Laravel Pint.

---

## [0.3.4] - 2026-12-10

### Changed
- **Integrasi Branch & Konfigurasi Sub-Modul:** Penggabungan pembaruan branch `habib` ke `modul-potensi-kekeringan` dan konfigurasi `wikimedia/composer-merge-plugin` (`Modules/*/composer.json`) di `composer.json` agar autoload sub-modul terbaca otomatis.

---

## [0.3.3] - 2026-12-09

### Added
- **Modul Analisis Potensi Kekeringan (`Modules/AnalisisPotensiKekeringan`):**
  - Menambahkan pemrosesan raster GeoTIFF (`AnalisisPotensiKekeringan_Jember.tif`) menggunakan skrip Python (`process_raster.py` dengan `rasterio`, `jenkspy`) memakai metode klasifikasi *Natural Breaks (Jenks)* 3 kelas (*Rendah*, *Sedang*, *Tinggi*) dan render PNG transparan.
  - Menambahkan tabel migrasi `analisis_potensi_kekeringan`, perintah Artisan `analisis-kekeringan:proses-raster` (`ProsesRasterPotensiKekeringanCommand`), seeder `AnalisisPotensiKekeringanDatabaseSeeder`, `AnalisisPotensiKekeringanTest`, serta endpoint publik `GET /api/v1/analisis-potensi-kekeringan`, `/aktif`, `/{kode}`, dan `/{kode}/image`.

---

## [0.3.2] - 2026-12-02

### Added
- **Normalisasi Tim Multi-Petugas ke Tabel Pivot 3NF (`Modules/Laporan`):**
  - Menambahkan 3 tabel pivot (`laporan_kekeringan_petugas`, `laporan_droping_air_petugas`, `laporan_geolistrik_petugas`) beserta migrasi *backfill* dari kolom lama (`id_petugas` / `petugas_ids`), relasi `belongsToMany`, validasi `sync()` minimal 2 petugas pada `/feedback` dan `/tugaskan`, serta pembaruan `PetaSpasialController`, `LaporanDummyDataSeeder`, dan Swagger.
- **Tujuan Droping Air Baru:** Menambahkan tujuan droping air `TDA04` (*Peternakan*) melalui migrasi dan `TujuanDropingAirSeeder`.

### Security
- Menambahkan *guard anti-double-submit* (1 laporan = 1 survei) pada `KekeringanService` dan `GeolistrikService`, serta memperkuat proteksi PII pelapor warga pada respon publik dan akses non-berhak.

---

## [0.3.1] - 2026-12-01

### Changed
- **Optimasi Status Survei & Validasi Multi-Petugas:** Menghitung status survei langsung pada query SQL, mengondisikan *appends* model geolistrik, menambahkan normalisasi input feedback/penugasan multi-petugas, serta memperbarui endpoint autentikasi, laporan, dan masker peta.

---

## [0.3.0] - 2026-11-30 — Sprint 3: Droping Air, Geolistrik, Penugasan Petugas & Hardening Sistem

### Added
- **Pengajuan & Validasi Droping Air (`Modules/Laporan`):**
  - Endpoint pengajuan bantuan droping air bersih oleh warga (`POST /api/v1/laporan-droping-air`) beserta tujuan droping, volume air, foto, dan lokasi geometri.
  - Endpoint daftar, detail, dan validasi perubahan status pengajuan oleh Admin/Super Admin (`GET /api/v1/laporan-droping-air`, `POST .../feedback`), serta master data `/api/v1/tujuan-droping-air` dan `/api/v1/status-pengaduan`.
- **Pengajuan, Validasi & Survei Geolistrik (`Modules/Laporan`):**
  - Endpoint pengajuan survei geolistrik oleh warga (`POST /api/v1/laporan-geolistrik`), pemantauan daftar/detail, dan validasi status pengajuan oleh Admin/Super Admin (`POST .../feedback`).
  - Endpoint input hasil survei geolistrik & titik mata air oleh Petugas Lapangan (`POST /api/v1/laporan-geolistrik/{id}/survei`) dan katalog publik titik mata air/sumur bor (`GET /api/v1/titik-mata-air`).
- **Integrasi Layer Mitigasi & Batas Kabupaten ke WebGIS:** Penyatuan feed GeoJSON permohonan geolistrik dan titik mata air (`/api/v1/peta/sebaran-mata-air`), layer sebaran droping air (`/api/v1/peta/sebaran-droping-air`), serta layer batas kabupaten (`/api/v1/peta/batas-kabupaten` dan `/poligon-kabupaten`) via PostGIS `ST_Union` dengan cache 24 jam.
- **Penugasan Petugas Lapangan:** Endpoint `POST /tugaskan` pada laporan kekeringan, droping air, dan geolistrik disertai pembatasan akses data (*scoping*) khusus Petugas Lapangan (`ptg`).
- **Filter Tahun & Dokumentasi Pengujian:** Penambahan filter `?tahun=` pada daftar laporan/peta, penyelarasan arsip data dummy 2025–2026, dokumentasi OpenAPI/Swagger (`l5-swagger`), panduan pengujian Swagger (`docs/API_TESTING_SWAGGER.md`), serta *test suite* PHPUnit dengan isolasi database uji `backendspasial_testing` dan *safety guard*.

### Changed
- **Alur Screening Awal & Status Laporan:** Penerapan tahapan *screening* awal admin sebelum survei lapangan, standarisasi `status_laporan` dengan *backward compatibility* `status_efektif`, serta konsolidasi trait model dan FormRequest (`HasFotoList`, `InteractsWithFeedback`).
- **Optimasi Performa WebGIS & Query:** Refactoring builder GeoJSON pada `PetaSpasialController` dari Eloquent menjadi Query Builder (`DB::table`), penambahan *Cache Versioning* + header anti-cache, *cache* 24 jam untuk poligon wilayah/master data, serta indeks B-Tree untuk pencarian tiket laporan (`KKR`, `DRP`, `GEO`).
- **Penyimpanan Media Anti-Scraping:** Kompresi gambar upload ke WebP (maks. 1280px) dengan pola penamaan terstruktur `Prefix-YYYY-MM-RandomID10.ext` di `FileStorageService`.
- **Standarisasi Endpoint & Integritas Transaksi:** Penghapusan method `PATCH` menjadi `PUT` konsisten pada profil dan manajemen pengguna, penyeragaman struktur JSON droping air/geolistrik, serta penambahan `lockForUpdate()` untuk mencegah *race condition*.

### Security
- **ID Masking Deterministik:** Implementasi `MaskOutgoingResponse` dan `DecryptRouteParameters` dengan synthetic IV, proteksi *anti-tampering*, dan dukungan rotasi kunci (`ID_MASKING_KEY`).
- **Migrasi Autentikasi JWT:** Penerapan token JWT (`php-open-source-saver/jwt-auth`) beserta konfigurasi *refresh token*, *single active session* saat login, dan pengamanan query spasial menggunakan *prepared statement*.

---

## [0.2.0] - 2026-11-05 — Sprint 2: Peta WebGIS, Pelaporan & Survei Kekeringan, dan Katalog Data

### Added
- **Peta Laporan & Peta Mitigasi WebGIS (`Modules/MasterData`):**
  - Endpoint feed GeoJSON publik (`/api/v1/peta/laporan-daerah`, `/sebaran-kekeringan`, `/sebaran-droping-air`, `/sebaran-mata-air`, `/sebaran-embung`, `/poligon-kecamatan`, `/poligon-desa`) untuk mendukung pengaturan layer peta, filter per kecamatan, serta filter radius sekitar pengguna (`latitude`, `longitude`, `radius_km`).
  - Layanan *geocoding* alamat & koordinat berbasis OpenStreetMap (`/api/v1/geocode/reverse` dan `/api/v1/geocode/search`).
- **Pelaporan & Validasi Kekeringan (`Modules/Laporan`):**
  - Endpoint pelaporan bencana kekeringan oleh Tamu/Warga (`POST /api/v1/laporan-kekeringan`) dengan dukungan unggah foto, koordinat, nomor referensi tiket, dan auto-deteksi desa/kecamatan.
  - Endpoint verifikasi & umpan balik laporan oleh Admin (`POST /api/v1/laporan-kekeringan/{id}/feedback`), dukungan unggah dokumen surat tugas, serta validasi status laporan berdasarkan hasil survei lapangan.
- **Survei Lapangan Kekeringan:** Endpoint input dan pemantauan survei kondisi kekeringan oleh Petugas Lapangan (`POST/GET /api/v1/survei-lapangan`).
- **Katalog Data Spasial:** Endpoint publik `GET /api/v1/katalog` (6 dataset resmi: Batas Wilayah, Embung, Analisis Kekeringan, Sumber Air, Lokasi Droping Air, Survei Geolistrik) serta katalog `/api/v1/katalog/embung`.

---

## [0.1.0] - 2026-10-02 — Sprint 1: Autentikasi, Manajemen Pengguna (RBAC), Profil & Fondasi Spasial

### Added
- **Autentikasi & Keamanan Akun (`Modules/Auth`):**
  - Registrasi akun Warga (`POST /api/v1/register`) lengkap dengan validasi data dan lokasi geometri.
  - Login (`POST /api/v1/login`) dan Logout (`POST /api/v1/logout`) untuk Admin, Warga, dan Petugas Lapangan dengan pesan validasi terstandar skenario Sprint 1.
  - Alur Lupa & Reset Kata Sandi via email (`POST /api/v1/password/forgot`, `POST /api/v1/password/reset`) beserta *rate limiting*.
- **Manajemen Pengguna & RBAC:**
  - Pengelolaan akun (tambah Admin BPBD/Petugas Lapangan/Warga, lihat daftar & detail, ubah, hapus akun) melalui `/api/v1/admin/users` dengan pembatasan hak akses peran (`sadm`, `adm`, `ptg`, `wrg`).
  - Pencatatan riwayat audit aktivitas admin pada `/api/v1/admin/log-aktivitas`.
- **Manajemen Profil:** Endpoint melihat dan memperbarui data profil beserta lokasi pengguna (`GET/PUT /api/v1/profile`, `GET /api/v1/me`).
- **Fondasi Basis Data Spasial & Master Wilayah:**
  - Skema PostgreSQL + PostGIS, penomoran ID terstruktur (`KeygenService`), seeder 31 kecamatan & 248 desa Kabupaten Jember (kode PUM), serta layanan resolusi koordinat ke batas desa (`WilayahResolver`, `/api/v1/wilayah/resolve`, `/api/v1/desa`).
