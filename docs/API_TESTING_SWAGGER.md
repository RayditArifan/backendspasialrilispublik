# Panduan Pengujian API dengan Swagger UI

Dokumen ini menjelaskan cara mengetes REST API Sinergi Spasial lewat Swagger UI
(`GET /api/documentation`). Semua langkah sudah dijalankan pada 29 September 2026
dan hasilnya ada di bagian [Hasil verifikasi](#hasil-verifikasi).

- Dokumen OpenAPI: [`storage/api-docs/api-docs.json`](../storage/api-docs/api-docs.json) (dihasilkan, tidak di-commit)
- UI: `http://127.0.0.1:8000/api/documentation`
- Spesifikasi mentah: `http://127.0.0.1:8000/docs`

---

## 1. Prasyarat

| Kebutuhan | Keterangan |
|---|---|
| PHP 8.4+ + ekstensi `pdo_pgsql`, `pgsql`, `gd`, `intl`, `sodium` | `php -v` (`sodium` wajib bagi JWT pada `--no-dev`) |
| PostgreSQL + PostGIS | Database `backendspasial` (lihat `.env`) |
| Aset Swagger UI | Sudah tersedia di `vendor/swagger-api/swagger-ui/dist/`; tidak perlu `vendor:publish` |
| Akun uji | Dibuat oleh seeder (lihat tabel kredensial di bawah) |

Setup dari awal:

```bash
php artisan migrate --force     # termasuk 2026_09_29_000001_add_uuid_max_aggregate_to_postgres
php artisan db:seed --force     # role, 31 kecamatan, 248 desa, 3 akun uji
php artisan l5-swagger:generate # menulis storage/api-docs/api-docs.json
php artisan serve --host=127.0.0.1 --port=8000
```

Pastikan data wilayah sudah terisi setelah seeder — semua alur spasial akan menolak
request jika tabel `desa` masih kosong:

```bash
php artisan tinker --execute="echo DB::table('desa')->count().' desa, '.DB::table('users')->count().' user';"
# harapan: 248 desa, 3 user
```

### Konfigurasi `.env` yang dipakai

```dotenv
# URL server yang tampil di UI Swagger. Sesuaikan dengan host yang sedang berjalan.
L5_SWAGGER_CONST_HOST=http://127.0.0.1:8000

# Token tidak hilang saat halaman UI di-refresh
L5_SWAGGER_UI_PERSIST_AUTHORIZATION=true
L5_SWAGGER_UI_DOC_EXPANSION=list

# Uji lupa/reset password tidak perlu SMTP:
# token reset muncul di storage/logs/laravel.log
MAIL_MAILER=log
```

Setelah mengubah `.env`:

```bash
php artisan config:clear
php artisan l5-swagger:generate
```

> Jika `L5_SWAGGER_GENERATE_ALWAYS=true`, spec di-regenerate setiap kali UI dibuka.
> Satu anotasi yang salah akan membuat UI menampilkan `500`. Saat menulis anotasi baru,
> lebih aman set `false` lalu generate manual.

### Kredensial uji (dari seeder)

Semua akun dummy dev memakai password seragam: `password`.

| Peran | Nama | Email | ID Asli | Keterangan |
|---|---|---|---|---|
| Super Admin (`sadm`) | Super Administrator | `superadmin@sinergispasial.id` | `SAD2609000001` | Akses penuh seluruh sistem & audit log |
| Admin BPBD (`adm`) | Admin JANGKAR | `admin@sinergispasial.id` | `ADM2611000001` | Verifikasi laporan, feedback, berita acara |
| Petugas Lapangan 1 (`ptg`) | Budi Santoso | `budi.santoso@gmail.com` | `PTG2611000001` | Koordinator Lapangan Sumbersari |
| Petugas Lapangan 2 (`ptg`) | Agus Pratama | `agus.pratama@gmail.com` | `PTG2611000002` | Petugas Lapangan Kaliwates |
| Petugas Lapangan 3 (`ptg`) | Hendra Wijaya | `hendra.wijaya@gmail.com` | `PTG2611000003` | Petugas Lapangan Patrang |
| Warga 1 (`wrg`) | Siti Aminah | `siti.aminah@gmail.com` | `WRG2611000001` | Warga Sumbersari |
| Warga 2 (`wrg`) | Ahmad Dahlan | `ahmad.dahlan@gmail.com` | `WRG2611000005` | Warga Arjasa |
| Warga 3 (`wrg`) | Dewi Lestari | `dewi.lestari@gmail.com` | `WRG2611000006` | Warga Balung Lor |
| Warga 4 (`wrg`) | Eko Prasetyo | `eko.prasetyo@gmail.com` | `WRG2611000007` | Warga Tugusari (Bangsalsari) |
| Warga 5 (`wrg`) | Fajar Hidayat | `fajar.hidayat@gmail.com` | `WRG2611000008` | Warga Karangrejo (Gumukmas) |
| Warga 6 (`wrg`) | Gita Permata | `gita.gutawa@gmail.com` | `WRG2611000009` | Warga Panduman (Jelbuk) |
| Warga 7 (`wrg`) | Hadi Wijaya | `hadi.wijaya@gmail.com` | `WRG2611000010` | Warga Jenggawah |
| Warga 8 (`wrg`) | Indah Permatasari | `indah.permata@gmail.com` | `WRG2611000011` | Warga Kalisat |
| Warga 9 (`wrg`) | Joko Susilo | `joko.susilo@gmail.com` | `WRG2611000012` | Warga Kencong |
| Warga 10 (`wrg`) | Kurniawan Dwi | `kurniawan.dwi@gmail.com` | `WRG2611000013` | Warga Sumbersalak (Ledokombo) |
| Warga 11 (`wrg`) | Lukman Hakim | `lukman.hakim@gmail.com` | `WRG2611000014` | Warga Mayang |
| Warga 12 (`wrg`) | Mega Permata | `megawati.putri@gmail.com` | `WRG2611000015` | Warga Suco (Mumbulsari) |
| Warga 13 (`wrg`) | Nurul Hidayati | `nurul.hidayati@gmail.com` | `WRG2611000016` | Warga Kertosari (Pakusari) |
| Warga 14 (`wrg`) | Putra Perdana | `putra.perdana@gmail.com` | `WRG2611000017` | Warga Puger Kulon (Puger) |
| Warga 15 (`wrg`) | Rini Astuti | `rini.astuti@gmail.com` | `WRG2611000018` | Warga Rambigundam (Rambipuji) |
| Warga 16 (`wrg`) | Samsul Arifin | `samsul.arifin@gmail.com` | `WRG2611000019` | Warga Semboro |
| Warga 17 (`wrg`) | Tri Wahyudi | `tri.wahyudi@gmail.com` | `WRG2611000020` | Warga Sidomulyo (Silo) |
| Warga 18 (`wrg`) | Ratna Wulandari | `ratna.nonaktif@gmail.com` | `WRG2611000021` | Warga Sumberwaru (`is_active = false` untuk uji login ditolak) |
| Warga Arsip 2025 (`wrg`) | Slamet Riyadi | `warga.arsip2025@gmail.com` | `WRG2510000001` | Akun warga arsip 2025 (`created_at` Okt 2025 untuk DRP25/GEO25) |

> **Catatan:** ID di response API otomatis disamarkan menggunakan deterministik Synthetic IV (SIV), namun path parameter dan filter query menerima baik ID asli di tabel maupun token tersamar.

---

## 2. Cara pakai UI

1. Buka `http://127.0.0.1:8000/api/documentation`.
2. Pilih operasi → **Try it out** → isi body → **Execute**.
   Contoh isian sudah terisi otomatis dari `example` pada anotasi.
3. Untuk endpoint yang butuh token:
   - Jalankan **POST /api/v1/login**, salin `data.access_token`.
   - Klik **Authorize** di kanan atas, tempel **token saja** (tanpa kata `Bearer `).
     Swagger UI menambahkan `Bearer ` sendiri karena skema `sanctum` bertipe `http`/`bearer`.
   - Token tetap bertahan setelah halaman di-refresh.

Catatan penting saat mengetes dari UI:

- **Endpoint ber-auth tanpa token menghasilkan 500, bukan 401.** Swagger UI mengirim
  `accept: */*`, dan middleware `auth` mencoba redirect ke `route('login')` yang tidak
  ada sehingga muncul `Route [login] not defined.` Tambahkan header
  `Accept: application/json` (mis. lewat curl) untuk mendapatkan `401` yang benar.
  Lihat [Temuan #1](#temuan-1--endpoint-ber-auth-tanpa-token-mengembalikan-500-bukan-401).
- **File upload** hanya bisa jika body didefinisikan `multipart/form-data`; UI akan
  menampilkan tombol *Choose file*.
- **Field bersarang** (mis. `lokasi.coordinates`) harus diisi di dalam editor JSON di UI.
- **Rate limit** cepat tercapai (lihat [bagian 5](#5-menguji-rate-limit)). Reset kuota: `php artisan cache:clear`.

---

## 3. Urutan pengujian

Jalankan berurutan karena tiap langkah bergantung pada langkah sebelumnya.

### Langkah 1 — endpoint publik (tanpa token)

| Operasi | Ekspektasi |
|---|---|
| `GET /api/v1/status-pengaduan` | `200`, 4 status (`menunggu`, `proses`, `selesai`, `ditolak`) |
| `GET /api/v1/tujuan-droping-air` | `200`, 3 tujuan (`kebun`, `rumah`, `lain`) |
| `GET /api/v1/desa?per_page=5` | `200`, 248 baris total |
| `GET /api/v1/wilayah/resolve?lat=-8.1686&lng=113.7020` | `200`, `perkiraan=false`, `jarak_meter=0` |
| `GET /api/v1/wilayah/resolve?lat=-6.2&lng=106.8` | `404` "di luar wilayah Kabupaten Jember" |
| `GET /api/v1/geocode/search?q=Antirogo Jember` | `200` (butuh internet; sumber OpenStreetMap) |
| `GET /api/v1/geocode/reverse?lat=-8.1686&lng=113.7020` | `200` |
| `GET /api/v1/peta/laporan-daerah` | `200`, `data.statistik` + 3 layer GeoJSON |
| `GET /api/v1/peta/poligon-kecamatan` | `200`, 31 fitur |
| `GET /api/v1/peta/poligon-desa?id_kecamatan=<uuid>` | `200`, poligon desa |
| `GET /api/v1/titik-mata-air` | `200` (katalog publik, 50 baris per halaman) |

### Langkah 2 — registrasi warga

`POST /api/v1/register` (publik). Field wajib: `email`, `password`,
`password_confirmation`, `nama_panjang`, `alamat`, `no_hp`, `nik` (16 digit),
`lokasi` (GeoJSON Point). `id_desa` boleh dikosongkan.

- Sukses → `201` `{"success":true,"message":"Akun berhasil dibuat", ...}`
- Email duplikat → `422` "Email sudah ada, harap menggunakan email lain"
- NIK duplikat → `422` "NIK sudah ada" (aturan `unique:users,nik`)
- `lokasi` di luar Jember → `422` pesan lokasi di luar wilayah
- `id_role` disertakan → `422` "Field id_role tidak diizinkan pada registrasi warga."
- 6 kali berturut-turut → `429` (kuota 5/menit/IP)

### Langkah 3 — login dan simpan token

`POST /api/v1/login` dengan akun Super Admin.

- Sukses → `200`, salin `data.access_token`, lalu klik **Authorize**.
- Password salah → `401` "Email/password salah. Silakan coba lagi"
- Email belum terdaftar → `401` "Akun belum terdaftar"
- Body kosong → `422` "Data tidak boleh kosong"
- Percobaan ke-6 dalam satu menit → `429`

### Langkah 4 — sesi dan profil

| Operasi | Ekspektasi |
|---|---|
| `GET /api/v1/me` | `200`, data akun + `role` + `desa` |
| `GET /api/v1/profile` | `200` (resource langsung, tanpa pembungkus `success`) |
| `POST /api/v1/profile` ubah `alamat` | `200` "Data berhasil diubah"; token tetap berlaku |
| `POST /api/v1/profile` ubah `email` | `200`, **seluruh token dicabut** → panggilan berikutnya `401`; login ulang dengan email baru |
| `POST /api/v1/logout` | `200` "Berhasil Logout"; setelah itu `GET /api/v1/me` → `401` (dengan `Accept: application/json`) |

### Langkah 5 — manajemen pengguna (Super Admin)

| Operasi | Ekspektasi |
|---|---|
| `GET /api/v1/admin/users?per_page=5` | `200`, koleksi `UserResource` + `meta`/`links` + `success` |
| `GET /api/v1/admin/users?role=ptg&is_active=1&q=siti` | `200` (filter opsional) |
| `POST /api/v1/admin/users` (`id_role=ptg` + `id_desa` + `lokasi`) | `201` "Akun berhasil dibuat." |
| `POST /api/v1/admin/users` (`id_role=adm` + `id_desa`) | `422` "Role admin tidak boleh memiliki wilayah desa" + "Role admin tidak boleh memiliki lokasi" |
| `POST /api/v1/admin/users` (`id_role=ptg` tanpa `lokasi`) | `422` "Lengkapi data" |
| `GET /api/v1/admin/users/{user}` | `200` (resource langsung) |
| `PUT|PATCH|POST /api/v1/admin/users/{user}` | `200` "Data pengguna berhasil diperbarui." |
| `DELETE /api/v1/admin/users/{id_sendiri}` | `422` "Akun sendiri tidak dapat dihapus." |
| `DELETE /api/v1/admin/users/{id_super_admin}` | `422` "Akun super admin tidak dapat dihapus melalui endpoint ini." |
| `DELETE /api/v1/admin/users/{id}` | `200` "Akun berhasil dihapus"; email target berubah menjadi `deleted+<id>@deleted.invalid` |

`id_desa` harus kode PUM desa (mis. `35.09.08.2004` untuk Puger Kulon) yang poligonnya
memang melingkupi `lokasi`. Cara cepat mendapatkannya: `GET /api/v1/wilayah/resolve?lat=-8.1686&lng=113.7020`,
salin `data.id_desa`.

### Langkah 6 — otorisasi antar peran

| Skenario | Ekspektasi |
|---|---|
| Login `warga@sinergispasial.id` → `GET /api/v1/admin/users` | `403` "Akses ditolak: Hanya Admin BPBD atau Super Admin…" |
| Warga membuka `GET /api/v1/laporan-droping-air/{id}` milik orang lain | `403` "…Anda tidak memiliki wewenang melihat permohonan ini." |
| Warga `POST /api/v1/survei-lapangan` | `403` (hanya `ptg`/`adm`) |
| Warga `POST /api/v1/laporan-kekeringan/{id}/feedback` | `403` "Hanya Admin yang berhak memberikan feedback." |
| Akses endpoint ber-token tanpa `Authorization` | `401` "Unauthenticated." (wajib kirim `Accept: application/json`) |

### Langkah 7 — log audit

`GET /api/v1/admin/log-aktivitas?per_page=5` sebagai Super Admin.
Setiap `POST`/`PUT`/`DELETE` pada `/admin/users` mencatat satu baris
(`create_user`, `update_user`, `delete_user`) beserta pelaku, target, dan IP.
Filter tersedia: `aksi`, `id_admin`, `target_id_user`, `per_page`.

### Langkah 8 — laporan kekeringan, survey, dan verifikasi

1. `POST /api/v1/laporan-kekeringan` **tanpa token**: `nama_pelapor` dan
   `kontak_pelapor` wajib diisi. Sukses → `201` "Laporan kekeringan berhasil dikirim…".
   Salin `data.id`.
2. Login `sadm` → `POST /api/v1/laporan-kekeringan/{id}/feedback` →
   **`403` "Hanya Admin yang berhak memberikan feedback."** (lihat [Temuan #2](#temuan-2--super-admin-tidak-bisa-memberi-feedback-pada-laporan-kekeringan)).
   Buat akun `adm` dulu lalu pakai tokennya:
   `POST /api/v1/admin/users` dengan body
   `{"id_role":"adm","nik":"3509101200000961","email":"uji.admin.bpbd@example.com","nama_panjang":"Uji Admin BPBD","password":"Rahasia123","password_confirmation":"Rahasia123","alamat":"Kantor BPBD Jember","no_hp":"081234567961"}`
   (tanpa `id_desa` dan `lokasi`).
3. Dengan token `adm` → feedback `diterima` → `201`.
4. Login `ptg` → `POST /api/v1/survei-lapangan` → **saat ini `500`**, lihat [Temuan #3](#temuan-3--post-survei-lapangan-selalu-500).
5. Feedback `ditolak` pada laporan lain, lalu `POST /api/v1/survei-lapangan`
   untuk laporan itu → `422` "Survei hanya bisa dibuat untuk laporan yang berstatus \"diterima\"."
6. `GET /api/v1/laporan-kekeringan?per_page=5` (warga hanya melihat miliknya) dan
   `GET /api/v1/laporan-kekeringan/{id}` (menyertakan feedback + survei).

### Langkah 9 — droping air

1. Login `warga` → `POST /api/v1/laporan-droping-air`:
   `{"id_tujuan_droping":"rumah","volume_air":5000,"deskripsi":"Air untuk 15 KK","id_desa":"<uuid>","alamat_lokasi":"Dusun Krajan RT 03"}` → `201`.
   `volume_air: 0` → `422`.
2. Token `adm` → `POST /api/v1/laporan-droping-air/{id}/feedback` dengan
   `jenis_feedback: diterima` → `201` dan status berubah menjadi `proses`
   (`selesai` → `selesai`, `ditolak` → `ditolak`).
3. `GET /api/v1/laporan-droping-air?status=proses&tujuan=rumah&per_page=5` → `200`.

### Langkah 10 — geolistrik

1. Login `warga` → `POST /api/v1/laporan-geolistrik` (`deskripsi` wajib) → `201`.
2. Token `adm` → `POST /api/v1/laporan-geolistrik/{id}/feedback`
   (`diterima`/`ditolak`/`revisi`) → `201`.
3. Login `ptg` → `POST /api/v1/laporan-geolistrik/{id}/survei` (multipart):
   `tanggal_survei`, `catatan_hasil`, `dokumentasi` (file), dan opsional
   `titik_mata_air[0][coordinates][]=…` → `201`. Titik mata air baru akan muncul di
   `GET /api/v1/titik-mata-air` dan `GET /api/v1/peta/sebaran-mata-air`.

### Langkah 11 — lupa & atur ulang password

1. `POST /api/v1/password/forgot` dengan email terdaftar → `200`.
2. Ambil token dari log (karena `MAIL_MAILER=log`):
   ```bash
   grep -o "token=[A-Za-z0-9]\{20,\}" storage/logs/laravel.log | tail -1
   ```
3. `POST /api/v1/password/reset` dengan `token`, `email`, `password`,
   `password_confirmation` → `200` "Password berhasil diperbarui".
4. Login dengan password baru → `200`; password lama → `401`.
5. Ulangi reset dengan token yang sama → `422` (token sekali pakai).
6. Permintaan `forgot` ke-3 dalam 30 menit → `429` (kuota 2 per 30 menit per IP).

---

## 4. Unggah berkas dari UI

1. Pilih operasi multipart (mis. `POST /api/v1/laporan-kekeringan` saat tamu,
   `POST /api/v1/survei-lapangan`, `POST /api/v1/laporan-geolistrik/{id}/survei`).
2. **Try it out** → pada field array klik **Add string item** → ikon unggah → pilih file.
3. Batasan yang berlaku: JPEG/PNG/WebP (atau PDF untuk lampiran/dokumentasi),
   maksimal 5 MB per berkas, `foto`/`lampiran` maksimal 3–5 berkas.

Setara lewat curl:

```bash
curl -X POST http://127.0.0.1:8000/api/v1/laporan-geolistrik/$ID/survei \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -F "tanggal_survei=2026-09-29" \
  -F "catatan_hasil=Akuifer pada kedalaman 60 meter" \
  -F "dokumentasi=@berkas.png;type=image/png" \
  -F 'titik_mata_air[0][coordinates][]=113.7021' \
  -F 'titik_mata_air[0][coordinates][]=-8.1687' \
  -F 'titik_mata_air[0][keterangan]=Potensi akuifer'
```

Jangan tambahkan header `Content-Type: application/json` pada request multipart —
curl tidak bisa mengirim berkas jika header itu ada.

---

## 5. Rate limit

| Endpoint | Batas | Cara uji |
|---|---|---|
| `POST /api/v1/login` | 5/menit per IP + email | 6 kali password salah → `429` pada percobaan ke-6 |
| `POST /api/v1/register` | 5/menit per IP | 6 kali → `429` |
| `POST /api/v1/password/forgot` | 2 per 30 menit per IP | 3 kali → `429` |
| `POST /api/v1/password/reset` | 5/menit per IP | 6 kali → `429` |
| Endpoint ber-auth | 60/menit per pengguna | — |

Reset kuota tanpa ubah kode: `php artisan cache:clear`
(limiter memakai cache store `database`).

Saat `APP_DEBUG=true`, respons `429` menyertakan stack trace lengkap. Set
`APP_DEBUG=false` sebelum hasilnya ditunjukkan ke pihak luar.

---

## 6. Hasil verifikasi

Dijalankan 29 September 2026 pada `http://127.0.0.1:8000` dengan database dev
yang sudah di-seed. Cakupan spec saat verifikasi: **39 path / 51 operasi**, 11 tag,
39 komponen schema, 18 parameter, 6 respons bersama.

| # | Skenario | Hasil |
|---|---|---|
| 1 | `GET /status-pengaduan`, `/tujuan-droping-air`, `/desa`, `/peta/laporan-daerah`, `/titik-mata-air` | PASS `200` |
| 2 | `GET /wilayah/resolve` di dalam / di luar Jember | PASS `200` / `404` |
| 3 | `POST /register` warga baru | PASS `201` "Akun berhasil dibuat" |
| 4 | `POST /register` email duplikat | PASS `422` "Email sudah ada, harap menggunakan email lain" |
| 5 | `POST /login` (3 akun seeder) | PASS `200` + token |
| 6 | `GET /me` dengan token (dari UI Swagger, header `Bearer` terkirim) | PASS `200` |
| 7 | `GET /me` tanpa token **dengan** `Accept: application/json` | PASS `401` |
| 8 | `GET /me` tanpa token tanpa header `Accept` | FAIL `500` → [Temuan #1](#temuan-1--endpoint-ber-auth-tanpa-token-mengembalikan-500-bukan-401) |
| 9 | `POST /admin/users` (`ptg` + `id_desa` + `lokasi`) | PASS `201` |
| 10 | `POST /admin/users` (`adm` + `id_desa`) | PASS `422` "Role admin tidak boleh memiliki wilayah desa" |
| 11 | `GET /admin/users` sebagai warga | PASS `403` |
| 12 | `DELETE /admin/users/{diri sendiri}` | PASS `422` "Akun sendiri tidak dapat dihapus." |
| 13 | `DELETE /admin/users/{id}` | PASS `200` |
| 14 | `GET /admin/log-aktivitas` | PASS `200`, memuat `create_user` + `delete_user` |
| 15 | `POST /laporan-kekeringan` sebagai tamu | PASS `201` |
| 16 | Feedback laporan kekeringan oleh `sadm` | FAIL `403` → [Temuan #2](#temuan-2--super-admin-tidak-bisa-memberi-feedback-pada-laporan-kekeringan) |
| 17 | Feedback laporan kekeringan oleh `adm` | PASS `201` |
| 18 | `POST /survei-lapangan` (dengan berkas) | FAIL `500` → [Temuan #3](#temuan-3--post-survei-lapangan-selalu-500) |
| 19 | `POST /survei-lapangan` untuk laporan berstatus ditolak | PASS `422` "…harus berstatus diterima" |
| 20 | `POST /laporan-droping-air` + feedback `diterima` | PASS `201` (status menjadi `proses`) |
| 21 | `POST /laporan-geolistrik` + feedback + `/survei` (titik mata air) | PASS `201` |
| 22 | `POST /password/forgot` → token dari log → `POST /password/reset` | PASS `200`, token sekali pakai (`422` bila diulang) |
| 23 | Rate limit login (6×) dan forgot-password (3×) | PASS `429` |

Ringkasan: 21 dari 23 skenario sesuai harapan; 2 kegagalan berasal dari bug aplikasi,
bukan dari konfigurasi Swagger.

---

## 7. Temuan bug selama pengujian

Ketiga temuan ini ditemukan saat mengetes lewat Swagger UI dan HTTP langsung.
Belum diperbaiki (di luar lingkup pekerjaan dokumentasi ini).

### Temuan #1 — Endpoint ber-auth tanpa token mengembalikan 500, bukan 401

`GET /api/v1/me` tanpa `Authorization` menghasilkan `500 Route [login] not defined.` (`Symfony\Component\Routing\Exception\RouteNotFoundException`). Masalah ini muncul di Swagger UI (karena mengirim header `accept: */*`) dan curl tanpa header `Accept`. Jika ditambahkan header `Accept: application/json`, responsnya normal `401`.

Penyebabnya, middleware `auth` memanggil `redirectTo()` yang mengarah ke `route('login')`, sedangkan aplikasi ini murni API dan tidak memiliki rute login berbasis web. Akibatnya seluruh endpoint ber-token akan return 500 saat diakses tanpa header JSON (dan stack trace ikut terekspos jika `APP_DEBUG=true`).

Solusi: tambahkan middleware untuk memaksa `Accept: application/json` pada grup rute `api`, misalnya:

```php
// app/Http/Middleware/ForceJsonResponse.php
public function handle(Request $request, Closure $next): Response
{
    $request->headers->set('Accept', 'application/json');

    return $next($request);
}
```

lalu di `bootstrap/app.php`: `$middleware->api(prepend: [ForceJsonResponse::class]);`

### Temuan #2 — Super Admin tidak bisa memberi feedback pada laporan kekeringan

Request `POST /api/v1/laporan-kekeringan/{id}/feedback` menggunakan token `sadm` menghasilkan error `403` "Hanya Admin yang berhak memberikan feedback." Padahal di endpoint sejenis (seperti feedback droping air), Super Admin juga diizinkan.

Hal ini terjadi karena `LaporanController::berikanFeedback()` hanya mengecek `$admin->isAdmin()`, di mana method tersebut hanya bernilai true untuk role `adm` saja (berbeda dengan `LaporanDropingAirController` yang menerima `[ROLE_ADMIN, ROLE_SUPER_ADMIN]`).

Solusi: samakan pemeriksaannya dengan modul droping air:
`if (! $admin || (! $admin->isAdmin() && ! $admin->isSuperAdmin()))`

### Temuan #3 — `POST /survei-lapangan` selalu 500

Setiap request ke endpoint ini selalu gagal `500` dengan pesan `SQLSTATE[23502] … null value in column "lokasi" of relation "survei_lapangan"`, baik saat menyertakan berkas, koordinat lokasi, maupun tanpa lokasi.

Penyebabnya, kolom `survei_lapangan.lokasi` di database berstatus `NOT NULL`. Namun `SurveiLapanganController::simpanSurvei()` menghapus `lokasi` dari payload (`unset($validated['lokasi'])`) dan baru mencoba menulis geometri lewat query `UPDATE` setelah `SurveiLapangan::create()`. Akibatnya perintah `INSERT` pasti gagal lebih dulu. Selain itu validasi request masih `nullable|array`, sehingga tidak memberi peringatan awal.

Dampaknya modul survei lapangan saat ini belum bisa digunakan sama sekali dan alur penanganan laporan kekeringan terhenti di tahap verifikasi.

Solusi: langsung isi kolom geometri saat proses insert (misalnya dengan `DB::raw("ST_SetSRID(ST_MakePoint($lng, $lat), 4326)")`), serta ubah validasi `lokasi` menjadi `required` selama kolom database masih `NOT NULL`.

### Temuan #4 — Rute `apiResource masterdatas` masih berupa stub

Enam rute `api/v1/masterdatas` mengarah ke `MasterDataController::index/create/store/show/edit/update/destroy`,
yang mengembalikan `view('masterdata::index')` atau tidak melakukan apa pun. Endpoint ini
sengaja **tidak** didokumentasikan di Swagger. Perlu diputuskan: dihapus, diimplementasikan,
atau diberi penanda *deprecated*.

### Temuan #5 — Suite PHPUnit belum bisa dijalankan

`phpunit.xml` menunjuk database `Sinergi_spasial` dengan kredensial yang berbeda dari mesin
pengembangan ini, dan database test tersebut belum dibuat. Akibatnya seluruh pengujian
otomatis gagal di tahap koneksi (bukan karena kode). Perlu dibuatkan database test
tersendiri agar regresi bisa dijaga.

---

## 8. Menjaga dokumentasi tetap akurat

Setiap kali menambah atau mengubah rute:

1. Tambahkan/ubah atribut `#[OA\...]` pada method controller (path, `security`, `requestBody`, `responses`).
2. Jalankan `php artisan l5-swagger:generate` (atau `composer swagger`). Direktori `Modules/*/tests` sudah dikecualikan melalui `scanOptions.exclude` pada [config/l5-swagger.php](../config/l5-swagger.php) agar tetap berjalan bersih pada instalasi `--no-dev`.
   *(Catatan: perintah `php -r` di bawah ini ditujukan untuk mesin lokal/CI; pada shared hosting yang mengaktifkan `diseval`, verifikasi dilakukan dari lokal atau log CI).*
3. Periksa hasilnya:

   ```bash
   php -r '$d=json_decode(file_get_contents("storage/api-docs/api-docs.json"),true);
     $ops=0; foreach($d["paths"] as $p=>$i){foreach($i as $m=>$o){if(in_array($m,["get","post","put","patch","delete"]))$ops++;}}
     echo count($d["paths"])." path, ".$ops." operasi, ".count($d["tags"])." tag".PHP_EOL;'
   ```

4. Bandingkan dengan daftar rute asli agar tidak ada endpoint yang terlewat:

   ```bash
   php -r '$d=json_decode(file_get_contents("storage/api-docs/api-docs.json"),true); echo implode(PHP_EOL,array_keys($d["paths"]));' | sort > /tmp/spec.txt
   php artisan route:list --path=api/v1 --json | php -r '$r=json_decode(stream_get_contents(STDIN),true); $o=[]; foreach($r as $row){foreach(explode("|",$row["method"]) as $m){$m=strtolower(trim($m)); if(in_array($m,["head","options"]))continue; $o[]="/".$row["uri"];}} sort($o); echo implode(PHP_EOL,array_unique($o));' | sort > /tmp/rute.txt
   comm -13 /tmp/spec.txt /tmp/rute.txt   # rute yang belum terdokumentasi
   ```

5. `./vendor/bin/pint --test` pada berkas yang diubah.

Aturan praktis penulisan anotasi di proyek ini:

- Komponen yang dipakai ulang ada di `app/OpenApi/` (`Schemas.php`, `Parameters.php`, `Responses.php`, `Tags.php`).
- Rujuk komponen dengan `ref: '#/components/schemas/…'`, `'#/components/parameters/…'`, `'#/components/responses/…'`.
- Tulis nama komponen secara eksplisit pada argumen `schema:`/`parameter:`/`response:`
  agar rujukan tetap stabil ketika nama kelas berubah.
- `OA\Tag` tidak boleh ditumpuk pada satu kelas (hanya atribut pertama yang terpakai);
  daftar tag dideklarasikan lewat `OA\OpenApi(tags: [...])`. Tag yang tidak dipakai operasi
  mana pun akan dihapus otomatis oleh swagger-php.
- Rute multi-metode (`match(['post','put','patch'])`) didokumentasikan dengan satu
  `OA\PathItem` agar UI tidak menampilkan entri ganda.
- Cantumkan pesan galat asli berbahasa Indonesia pada `description` respons supaya
  frontend tahu teks yang harus ditampilkan.

---

## 9. Verifikasi *CORS Preflight* Produksi

Pada arsitektur *decoupled* (`api.sijangkar.com` + frontend Next.js), pastikan [config/cors.php](../config/cors.php) memblokir origin asing dan hanya mengembalikan `Access-Control-Allow-Origin` untuk `CORS_ALLOWED_ORIGINS` / `FRONTEND_URL`:

```bash
# Harapan: TIDAK mengandung header Access-Control-Allow-Origin
curl -i -s -X OPTIONS -H "Origin: https://evil.com" -H "Access-Control-Request-Method: GET" \
  https://api.sijangkar.com/api/v1/katalog

# Harapan: mengembalikan Access-Control-Allow-Origin sesuai FRONTEND_URL
curl -i -s -X OPTIONS -H "Origin: https://<domain-frontend>" -H "Access-Control-Request-Method: GET" \
  https://api.sijangkar.com/api/v1/katalog
```
