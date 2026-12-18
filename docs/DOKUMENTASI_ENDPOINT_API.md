# 📚 Katalog Lengkap Endpoint API Sinergi Spasial

> Dokumen ini memuat seluruh endpoint REST API, aturan otorisasi/role pengguna, parameter query, serta skema request body yang dibutuhkan.

## 👥 Ringkasan Role & Hak Akses

| Kode Role | Nama Role | Keterangan Akses |
| :--- | :--- | :--- |
| `PUBLIC` | Publik / Guest | Tidak membutuhkan token login (Bisa diakses siapa saja). |
| `wrg` | Warga | Akun masyarakat Jember (Input laporan kekeringan, permohonan air, geolistrik, kelola profil). |
| `ptg` | Petugas Lapangan | Petugas BPBD yang ditugaskan (Input survei lapangan, lihat tugas yang didelegasikan). |
| `adm` | Admin BPBD | Staf BPBD (Verifikasi laporan, screening, penugasan petugas, manajemen data). |
| `sadm` | Super Admin | Akses tak terbatas (Termasuk manajemen akun pengguna dan log aktivitas). |

---

## 📌 Kelompok: Profil

### `GET` /api/v1/profile
**Summary:** Lihat profil sendiri  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  
**Deskripsi:** Mengembalikan resource akun pemilik token (tanpa pembungkus `success`/`data`). Field `nik`, `alamat`, dan `no_hp` hanya muncul untuk pemilik akun atau Super Admin.  

---

### `PUT` /api/v1/profile
**Summary:** Perbarui profil (PUT)  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  

**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `email` | `string` | Opsional | superadmin@sinergispasial.id |
| `nama_panjang` | `string` | Opsional | Super Administrator |
| `nik` | `string` | Opsional | 3509101200000001 |
| `alamat` | `string` | Opsional | Kantor BPBD Kabupaten Jember |
| `no_hp` | `string` | Opsional | 081234567890 |
| `id_desa` | `string` | Opsional | 35.09.08.2004 |
| `lokasi` | `string` | Opsional | - |
| `current_password` | `string` | Opsional | password |
| `password` | `string` | Opsional | PasswordBaru123 |
| `password_confirmation` | `string` | Opsional | PasswordBaru123 |


---

### `PATCH` /api/v1/profile
**Summary:** Perbarui profil (PATCH)  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  

**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `nama_panjang` | `string` | Opsional | Super Administrator |
| `no_hp` | `string` | Opsional | 081234567890 |


---

## 📌 Kelompok: Admin - Pengguna

### `GET` /api/v1/admin/users/{user}
**Summary:** Detail satu pengguna  
**Hak Akses (Auth):** 🔒 **`adm` (Admin)** atau **`sadm` (Super Admin)**  
**Deskripsi:** Mengembalikan resource akun tanpa pembungkus. Admin BPBD dilarang membuka akun `adm`/`sadm` (403).  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `user` | path | `string` | Ya | ID pengguna 20 karakter (contoh: WRG20261000000000001). |


---

### `PUT` /api/v1/admin/users/{user}
**Summary:** Perbarui data pengguna  
**Hak Akses (Auth):** 🔒 **`adm` (Admin)** atau **`sadm` (Super Admin)**  
**Deskripsi:** Memperbarui data pengguna.
- Admin BPBD: Dapat mengubah Warga dan Petugas, termasuk menaikkan warga jadi petugas (atau sebaliknya).
  TIDAK BISA mengubah warga/petugas menjadi Admin.
- Super Admin: Memiliki wewenang penuh memperbarui akun Admin BPBD, Petugas, dan Warga.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `user` | path | `string` | Ya | ID pengguna 20 karakter (contoh: WRG20261000000000001). |


**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `id_role` | `string` | Opsional | ptg |
| `id_desa` | `string` | Opsional | 35.09.08.2004 |
| `lokasi` | `string` | Opsional | - |
| `nik` | `string` | Opsional | 3509101200000002 |
| `email` | `string` | Opsional | petugas2@sinergispasial.id |
| `nama_panjang` | `string` | Opsional | Budi Santoso |
| `password` | `string` | Opsional | RahasiaBaru123 |
| `alamat` | `string` | Opsional | - |
| `no_hp` | `string` | Opsional | 081234567893 |
| `is_active` | `boolean` | Opsional | 1 |


---

### `DELETE` /api/v1/admin/users/{user}
**Summary:** Hapus akun pengguna (soft delete)  
**Hak Akses (Auth):** 🔒 **`adm` (Admin)** atau **`sadm` (Super Admin)**  
**Deskripsi:** Token akun dicabut, email lama dicatat lebih dulu di `log_aktivitas_admin`, lalu email diubah menjadi `deleted+<id>@deleted.invalid` agar NIK/email bisa dipakai ulang. Akun sendiri (422) dan akun Super Admin (422) tidak dapat dihapus lewat endpoint ini. Admin BPBD hanya boleh menghapus `wrg`/`ptg` (403).  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `user` | path | `string` | Ya | ID pengguna 20 karakter (contoh: WRG20261000000000001). |


---

### `PATCH` /api/v1/admin/users/{user}
**Summary:** Perbarui data pengguna (PATCH)  
**Hak Akses (Auth):** 🔒 **`adm` (Admin)** atau **`sadm` (Super Admin)**  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `user` | path | `string` | Ya | ID pengguna 20 karakter (contoh: WRG20261000000000001). |


**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `is_active` | `boolean` | Opsional |  |
| `nama_panjang` | `string` | Opsional | - |
| `no_hp` | `string` | Opsional | - |


---

### `GET` /api/v1/admin/users
**Summary:** Daftar pengguna (Admin BPBD & Super Admin)  
**Hak Akses (Auth):** 🔒 **`adm` (Admin)** atau **`sadm` (Super Admin)**  
**Deskripsi:** Guard `admin-access`: hanya `adm` dan `sadm`. Admin BPBD hanya melihat akun `wrg` dan `ptg` (filter di luar wewenang menghasilkan daftar kosong), sedangkan Super Admin melihat semua peran. Urut `created_at` menurun.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `q` | query | `string` | Tidak | Pencarian bebas pada nama, email, atau NIK. |
| `role` | query | `string` | Tidak | Filter peran pengguna. |
| `is_active` | query | `boolean` | Tidak | Filter status aktif akun. |
| `per_page` | query | `integer` | Tidak | Jumlah baris per halaman. Maksimal 100, bawaan 25. |
| `page` | query | `integer` | Tidak | Nomor halaman (paginator Laravel). |


---

### `POST` /api/v1/admin/users
**Summary:** Buat akun pengguna baru  
**Hak Akses (Auth):** 🔒 **`adm` (Admin)** atau **`sadm` (Super Admin)**  
**Deskripsi:** Field yang wajib bergantung pada `id_role`: untuk `ptg`/`wrg`, `id_desa` dan `lokasi` WAJIB; untuk `adm`, keduanya DILARANG (422 "Role admin tidak boleh memiliki wilayah desa"). Admin BPBD tidak boleh membuat akun `adm`/`sadm` (403). Akun baru tidak bisa berperan `sadm`.  

**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `id_role` | `string` | **WAJIB** | ptg |
| `id_desa` | `string` | Opsional | 35.09.08.2004 |
| `lokasi` | `string` | Opsional | Wajib untuk `ptg`/`wrg`, dilarang untuk `adm`. |
| `nik` | `string` | **WAJIB** | 3509101200000002 |
| `email` | `string` | **WAJIB** | petugas2@sinergispasial.id |
| `nama_panjang` | `string` | **WAJIB** | Budi Santoso |
| `password` | `string` | **WAJIB** | Rahasia123 |
| `password_confirmation` | `string` | **WAJIB** | Rahasia123 |
| `alamat` | `string` | **WAJIB** | Jl. Kalimantan No. 1, Jember |
| `no_hp` | `string` | **WAJIB** | 081234567893 |


---

## 📌 Kelompok: Authentication

### `POST` /api/v1/register
**Summary:** Registrasi warga baru  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Membuat akun warga. Field `id_role` sengaja ditolak: akun baru selalu berperan `wrg`. `lokasi` wajib berupa GeoJSON Point dan titiknya harus berada di dalam wilayah Kabupaten Jember; `id_desa` boleh dikirim manual atau dibiarkan kosong agar di-resolve dari koordinat. Pada `multipart/form-data`, `lokasi` boleh dikirim sebagai string JSON. Batas laju: 5 permintaan per menit per IP.  

**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `email` | `string` | **WAJIB** | budi.warga@example.com |
| `password` | `string` | **WAJIB** | Password123 |
| `password_confirmation` | `string` | **WAJIB** | Password123 |
| `nama_panjang` | `string` | **WAJIB** | Budi Warga |
| `alamat` | `string` | **WAJIB** | Dusun Krajan RT 02 / RW 05, Antirogo |
| `no_hp` | `string` | **WAJIB** | 081234567899 |
| `nik` | `string` | **WAJIB** | 3509101200000009 |
| `lokasi` | `string` | **WAJIB** | - |
| `pernyataan_kebenaran` | `boolean` | **WAJIB** | 1 |
| `id_desa` | `string` | Opsional | 35.09.20.1006 |


---

### `POST` /api/v1/auth/register
**Summary:** Registrasi warga baru (alias lama)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Alias kompatibilitas frontend lama. Gunakan `/api/v1/register`.  

**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `email` | `string` | **WAJIB** | budi.warga@example.com |
| `password` | `string` | **WAJIB** | Rahasia123 |
| `password_confirmation` | `string` | **WAJIB** | Rahasia123 |
| `nama_panjang` | `string` | **WAJIB** | Budi Warga |
| `alamat` | `string` | **WAJIB** | Dusun Krajan RT 02 / RW 05, Antirogo |
| `no_hp` | `string` | **WAJIB** | 081234567899 |
| `nik` | `string` | **WAJIB** | 3509101200000009 |
| `lokasi` | `string` | **WAJIB** | - |


---

### `POST` /api/v1/login
**Summary:** Login pengguna  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Menukar email dan password dengan Bearer token Sanctum. Batas laju: 5 percobaan per menit per kombinasi IP + email.  

**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `email` | `string` | **WAJIB** | superadmin@sinergispasial.id |
| `password` | `string` | **WAJIB** | password |


---

### `POST` /api/v1/auth/login
**Summary:** Login pengguna (alias lama)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Alias kompatibilitas frontend lama. Gunakan `/api/v1/login`.  

**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `email` | `string` | **WAJIB** | superadmin@sinergispasial.id |
| `password` | `string` | **WAJIB** | password |


---

### `GET` /api/v1/me
**Summary:** Profil akun yang sedang login  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  
**Deskripsi:** Mengembalikan data akun pemilik token beserta relasi role dan desa.  

---

### `GET` /api/v1/auth/me
**Summary:** Profil akun yang sedang login (alias lama)  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  
**Deskripsi:** Alias kompatibilitas frontend lama. Gunakan `/api/v1/me`.  

---

### `POST` /api/v1/logout
**Summary:** Logout (cabut seluruh token)  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  
**Deskripsi:** Menghapus SEMUA token milik akun, bukan hanya token perangkat ini. Setelah dipanggil, semua sesi harus login ulang.  

---

### `POST` /api/v1/auth/logout
**Summary:** Logout (alias lama)  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  
**Deskripsi:** Alias kompatibilitas frontend lama. Gunakan `/api/v1/logout`.  

---

### `POST` /api/v1/password/forgot
**Summary:** Kirim tautan reset password  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Mengirim email berisi token reset ke alamat yang terdaftar. Batas laju ketat: 2 permintaan per 30 menit per IP (anti-spam SMTP). Pada lingkungan lokal, set `MAIL_MAILER=log` lalu ambil `token=` dari `storage/logs/laravel.log`.  

**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `email` | `string` | **WAJIB** | warga@sinergispasial.id |


---

### `POST` /api/v1/password/reset
**Summary:** Atur ulang password dengan token  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Memakai token dari email reset. Batas laju: 5 percobaan per menit per IP.  

**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `token` | `string` | **WAJIB** | a1b2c3d4e5f6 |
| `email` | `string` | **WAJIB** | warga@sinergispasial.id |
| `password` | `string` | **WAJIB** | PasswordBaru123 |
| `password_confirmation` | `string` | **WAJIB** | PasswordBaru123 |


---

## 📌 Kelompok: Admin - Log Audit

### `GET` /api/v1/admin/log-aktivitas
**Summary:** Riwayat log audit admin  
**Hak Akses (Auth):** 🔒 **`adm` (Admin)** atau **`sadm` (Super Admin)**  
**Deskripsi:** Guard `admin-access`: hanya `adm` dan `sadm`. Menampilkan aksi `create_user`, `update_user`, dan `delete_user` beserta pelaku dan targetnya, diurutkan dari `waktu` terbaru.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `aksi` | query | `string` | Tidak | Filter jenis aksi pada log audit. |
| `id_admin` | query | `string` | Tidak | Filter ID admin pelaku aksi. |
| `target_id_user` | query | `string` | Tidak | Filter ID pengguna yang menjadi target aksi. |
| `per_page` | query | `integer` | Tidak | Jumlah baris per halaman. Maksimal 100, bawaan 25. |
| `page` | query | `integer` | Tidak | Nomor halaman (paginator Laravel). |


---

## 📌 Kelompok: Droping Air

### `GET` /api/v1/laporan-droping-air
**Summary:** Daftar permohonan droping air  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  
**Deskripsi:** Warga hanya melihat permohonannya sendiri; Admin, Super Admin, dan Petugas melihat semuanya. Urut `tanggal_pelaporan` menurun.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `nomor_referensi` | query | `string` | Tidak | Filter pencarian berdasarkan template ID tiket laporan (misal: KKR261100001). |
| `status` | query | `string` | Tidak | Filter status pengaduan droping air (SP01: Menunggu, SP02: Sedang Diproses, SP03: Selesai, SP04: Ditolak). |
| `tujuan` | query | `string` | Tidak | Filter tujuan droping air (TDA01: Kebutuhan Rumah Tangga, TDA02: Kebun / Pertanian, TDA03: Lainnya). |
| `id_desa` | query | `string` | Tidak | Filter berdasarkan kode PUM desa/kelurahan (kdepum), mis. `35.09.08.2004`. |
| `per_page` | query | `integer` | Tidak | Jumlah baris per halaman. Maksimal 100, bawaan 25. |
| `page` | query | `integer` | Tidak | Nomor halaman (paginator Laravel). |


---

### `POST` /api/v1/laporan-droping-air
**Summary:** Ajukan permohonan droping air  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  
**Deskripsi:** Wajib login (semua peran). Daftar `id_tujuan_droping` diambil dari GET /api/v1/tujuan-droping-air (TDA01, TDA02, TDA03) dan `id_status_pengaduan` diisi otomatis (SP01). Bila `id_desa` kosong, desa di-resolve dari koordinat.  

**Request Body:**

* **Content-Type:** `multipart/form-data`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `id_tujuan_droping` | `string` | **WAJIB** | TDA01 |
| `volume_air` | `number` | **WAJIB** | 5000 |
| `deskripsi` | `string` | **WAJIB** | Air bersih untuk 15 KK di RT 03, sumur dan sungai kering. |
| `id_desa` | `string` | Opsional | 35.09.08.2004 |
| `latitude` | `number` | Opsional | -8.1724 |
| `longitude` | `number` | Opsional | 113.7001 |
| `alamat_lokasi` | `string` | Opsional | Dusun Krajan RT 03 |
| `foto` | `file (binary)` | Opsional | Pilih file foto (JPG, PNG, WebP maks 100 KB). |

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `id_tujuan_droping` | `string` | **WAJIB** | TDA01 |
| `volume_air` | `number` | **WAJIB** | 5000 |
| `deskripsi` | `string` | **WAJIB** | Air bersih untuk 15 KK di RT 03, sumur dan sungai kering. |
| `id_desa` | `string` | Opsional | 35.09.08.2004 |
| `lokasi` | `string` | Opsional | - |
| `alamat_lokasi` | `string` | Opsional | Dusun Krajan RT 03 |
| `foto_url` | `array` | Opsional | Maksimal 5 URL foto, panjang maksimal 100 karakter per URL. |


---

### `GET` /api/v1/laporan-droping-air/{id}
**Summary:** Detail permohonan droping air  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  
**Deskripsi:** Warga dilarang membuka permohonan milik orang lain (403).  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id` | path | `string` | Ya | Template ID tiket laporan (misal: KKR261100001, DRP261100001, GEO261100001). |


---

### `POST` /api/v1/laporan-droping-air/{id}/feedback
**Summary:** Verifikasi permohonan droping air (Admin)  
**Hak Akses (Auth):** 🔒 **`adm` (Admin)** atau **`sadm` (Super Admin)**  
**Deskripsi:** Admin BPBD atau Super Admin memberikan verifikasi dan disposisi armada droping air.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id` | path | `string` | Ya | Template ID tiket laporan (misal: KKR261100001, DRP261100001, GEO261100001). |


**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `jenis_feedback` | `string` | **WAJIB** | diterima |
| `pesan_feedback` | `string` | **WAJIB** | Armada dikerahkan besok pagi pukul 08.00. |
| `volume_air` | `number` | Opsional | 5000 |
| `lampiran` | `file (binary)` | Opsional | - |


---

### `POST` /api/v1/laporan-droping-air/{id}/tugaskan
**Summary:** Tugaskan petugas lapangan ke permohonan droping air (Admin)  
**Hak Akses (Auth):** 🔒 **`adm` (Admin)** atau **`sadm` (Super Admin)**  
**Deskripsi:** Hanya peran `adm` atau `sadm` yang berhak menugaskan petugas. Petugas yang ditugaskan harus ber-role `ptg`. Aksi ini dicatat ke log audit admin.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id` | path | `string` | Ya | Template ID tiket laporan (misal: KKR261100001, DRP261100001, GEO261100001). |


**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `id_petugas` | `string` | **WAJIB** | USR-2609-00003 |


---

### `GET` /api/v1/tujuan-droping-air
**Summary:** Daftar tujuan droping air (publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Master data statis untuk mengisi pilihan saat mengajukan permohonan.  

---

### `GET` /api/v1/status-pengaduan
**Summary:** Daftar status pengaduan (publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Master data status untuk badge status pada frontend.  

---

## 📌 Kelompok: Geolistrik

### `GET` /api/v1/laporan-geolistrik
**Summary:** Daftar permohonan geolistrik  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  
**Deskripsi:** Warga hanya melihat permohonannya sendiri. Setiap baris menyertakan `latest_feedback` dan `latest_survei` agar frontend bisa menampilkan status terakhir.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id_desa` | query | `string` | Tidak | Filter berdasarkan kode PUM desa/kelurahan (kdepum), mis. `35.09.08.2004`. |
| `per_page` | query | `integer` | Tidak | Jumlah baris per halaman. Maksimal 100, bawaan 25. |
| `page` | query | `integer` | Tidak | Nomor halaman (paginator Laravel). |


---

### `POST` /api/v1/laporan-geolistrik
**Summary:** Ajukan permohonan survei geolistrik  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  
**Deskripsi:** Wajib login (semua peran). ID tiket permohonan berformat GEOYYMMXXXXX (12 karakter) dibuat otomatis saat pengajuan.  

**Request Body:**

* **Content-Type:** `multipart/form-data`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `deskripsi` | `string` | **WAJIB** | Permohonan survei geolistrik untuk rencana sumur bor pesantren, 300 santri kekurangan air. |
| `id_desa` | `string` | Opsional | 35.09.08.2004 |
| `latitude` | `number` | Opsional | -8.1724 |
| `longitude` | `number` | Opsional | 113.7001 |
| `alamat_lokasi` | `string` | Opsional | Jl. Kalimantan No. 12, Sumbersari |
| `foto` | `file (binary)` | Opsional | Pilih file foto (JPG, PNG, WebP maks 100 KB). |

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `deskripsi` | `string` | **WAJIB** | Permohonan survei geolistrik untuk rencana sumur bor pesantren, 300 santri kekurangan air. |
| `id_desa` | `string` | Opsional | 35.09.08.2004 |
| `lokasi` | `string` | Opsional | - |
| `alamat_lokasi` | `string` | Opsional | Jl. Kalimantan No. 12, Sumbersari |
| `foto_url` | `array` | Opsional | Maksimal 5 URL foto, panjang maksimal 100 karakter per URL. |


---

### `GET` /api/v1/laporan-geolistrik/{id}
**Summary:** Detail permohonan geolistrik  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  
**Deskripsi:** Menyertakan seluruh feedback dan hasil survei beserta titik mata air temuan. Warga hanya dapat membuka permohonan miliknya (404 bila bukan miliknya).  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id` | path | `string` | Ya | Template ID tiket laporan (misal: KKR261100001, DRP261100001, GEO261100001). |


---

### `POST` /api/v1/laporan-geolistrik/{id}/feedback
**Summary:** Telaah permohonan geolistrik (Admin)  
**Hak Akses (Auth):** 🔒 **`adm` (Admin)** atau **`sadm` (Super Admin)**  
**Deskripsi:** Hanya Admin/Super Admin. Gunakan `revisi` bila permohonan perlu dilengkapi pemohon sebelum disurvei.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id` | path | `string` | Ya | Template ID tiket laporan (misal: KKR261100001, DRP261100001, GEO261100001). |


**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `jenis_feedback` | `string` | **WAJIB** | diterima |
| `pesan_feedback` | `string` | **WAJIB** | Permohonan disetujui, tim geolistrik dijadwalkan minggu depan. |
| `lampiran` | `file (binary)` | Opsional | - |


---

### `POST` /api/v1/laporan-geolistrik/{id}/tugaskan
**Summary:** Tugaskan petugas lapangan ke permohonan geolistrik (Admin)  
**Hak Akses (Auth):** 🔒 **`adm` (Admin)** atau **`sadm` (Super Admin)**  
**Deskripsi:** Hanya peran `adm` atau `sadm` yang berhak menugaskan petugas. Petugas yang ditugaskan harus ber-role `ptg`. Aksi ini dicatat ke log audit admin.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id` | path | `string` | Ya | Template ID tiket laporan (misal: KKR261100001, DRP261100001, GEO261100001). |


**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `id_petugas` | `string` | **WAJIB** | USR-2609-00003 |


---

### `POST` /api/v1/laporan-geolistrik/{id}/survei
**Summary:** Simpan hasil survei geolistrik (Petugas)  
**Hak Akses (Auth):** 🔒 **`ptg` (Petugas Lapangan)** atau **`adm` / `sadm`**  
**Deskripsi:** Hanya Petugas Lapangan atau Admin. Menyertakan catatan teknis akuifer dan temuan titik mata air bila ada.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id` | path | `string` | Ya | Template ID tiket laporan (misal: KKR261100001, DRP261100001, GEO261100001). |


**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `tanggal_survei` | `string` | **WAJIB** | 2026-09-29 |
| `catatan_hasil` | `string` | **WAJIB** | Akuifer terdeteksi pada kedalaman 60 meter dengan debit potensial 2 l/s. |
| `dokumentasi` | `string` | Opsional | PDF/JPEG/PNG/WebP maksimal 5 MB (multipart). |
| `titik_mata_air` | `array` | Opsional | Titik temuan mata air / rekomendasi sumur bor. |


---

### `GET` /api/v1/titik-mata-air
**Summary:** Katalog publik titik mata air  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Sebaran seluruh titik mata air / sumur bor hasil geolistrik beserta laporan dan petugasnya. Bawaan 50 baris per halaman, maksimal 200.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `per_page` | query | `integer` | Tidak | Jumlah baris per halaman. Maksimal 100, bawaan 25. |
| `page` | query | `integer` | Tidak | Nomor halaman (paginator Laravel). |


---

## 📌 Kelompok: Laporan Kekeringan

### `GET` /api/v1/laporan-kekeringan
**Summary:** Daftar laporan kekeringan  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  
**Deskripsi:** Admin, Super Admin, dan Petugas melihat semua laporan; warga hanya melihat laporannya sendiri. Urut `tanggal_pelaporan` menurun.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `nomor_referensi` | query | `string` | Tidak | Filter pencarian berdasarkan template ID tiket laporan (misal: KKR261100001). |
| `id_desa` | query | `string` | Tidak | Filter berdasarkan kode PUM desa/kelurahan (kdepum), mis. `35.09.08.2004`. |
| `per_page` | query | `integer` | Tidak | Jumlah baris per halaman. Maksimal 100, bawaan 25. |
| `page` | query | `integer` | Tidak | Nomor halaman (paginator Laravel). |


---

### `POST` /api/v1/laporan-kekeringan
**Summary:** Kirim laporan kekeringan (boleh tanpa login)  
**Hak Akses (Auth):** 🔓 **Publik / Warga** (Bisa tanpa token, atau pakai token `wrg`)  
**Deskripsi:** Endpoint PUBLIK. Bila dikirim tanpa token, `nama_pelapor` dan `kontak_pelapor` WAJIB. Bila login, keduanya diisi otomatis dari profil.  

**Request Body:**

* **Content-Type:** `multipart/form-data`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `deskripsi` | `string` | **WAJIB** | Sumur warga mengering sejak dua minggu terakhir, kebutuhan air bersih mendesak. |
| `nama_pelapor` | `string` | Opsional | Siti Aminah |
| `kontak_pelapor` | `string` | Opsional | 081234567892 |
| `id_desa` | `string` | Opsional | 35.09.08.2004 |
| `latitude` | `number` | Opsional | -8.1724 |
| `longitude` | `number` | Opsional | 113.7001 |
| `alamat_lokasi` | `string` | Opsional | Dusun Krajan RT 02 / RW 05 |
| `foto` | `file (binary)` | Opsional | Pilih file foto (JPG, PNG, WebP maks 100 KB). |

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `deskripsi` | `string` | **WAJIB** | Sumur warga mengering sejak dua minggu terakhir, kebutuhan air bersih mendesak. |
| `nama_pelapor` | `string` | Opsional | Siti Aminah |
| `kontak_pelapor` | `string` | Opsional | 081234567892 |
| `id_desa` | `string` | Opsional | 35.09.08.2004 |
| `lokasi` | `string` | Opsional | - |
| `alamat_lokasi` | `string` | Opsional | Dusun Krajan RT 02 / RW 05 |
| `foto_url` | `array` | Opsional | Maksimal 5 URL foto, panjang maksimal 100 karakter per URL. |


---

### `GET` /api/v1/laporan-kekeringan/{id}
**Summary:** Detail laporan kekeringan  
**Hak Akses (Auth):** 🔒 **Semua Role Login** (`wrg`, `ptg`, `adm`, `sadm`)  
**Deskripsi:** Menyertakan foto, seluruh feedback beserta lampirannya, dan hasil survei lapangan. UUID yang tidak ada menghasilkan 404.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id` | path | `string` | Ya | Template ID tiket laporan (misal: KKR261100001, DRP261100001, GEO261100001). |


---

### `POST` /api/v1/laporan-kekeringan/{id}/feedback
**Summary:** Verifikasi laporan kekeringan (Admin)  
**Hak Akses (Auth):** 🔒 **`adm` (Admin)** atau **`sadm` (Super Admin)**  
**Deskripsi:** Hanya peran `adm` yang lolos; peran lain mendapat 403. Feedback pertama yang berstatus `diterima` membuka jalan pembuatan survei lapangan (lihat POST /api/v1/survei-lapangan).  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id` | path | `string` | Ya | Template ID tiket laporan (misal: KKR261100001, DRP261100001, GEO261100001). |


**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `tahap_feedback` | `string` | Opsional | screening_awal |
| `jenis_feedback` | `string` | **WAJIB** | diterima |
| `pesan_feedback` | `string` | **WAJIB** | Laporan valid, survei lapangan dijadwalkan minggu ini. |
| `lampiran` | `file (binary)` | Opsional | Khusus multipart/form-data; PDF/JPEG/PNG/WebP maksimal 5 MB. |


---

### `POST` /api/v1/laporan-kekeringan/{id}/tugaskan
**Summary:** Tugaskan petugas lapangan ke laporan kekeringan (Admin)  
**Hak Akses (Auth):** 🔒 **`adm` (Admin)** atau **`sadm` (Super Admin)**  
**Deskripsi:** Hanya peran `adm` atau `sadm` yang berhak menugaskan petugas. Laporan harus berstatus `diterima_awal` (lolos screening awal) atau `dalam_survei`. Petugas yang ditugaskan harus ber-role `ptg`. Aksi ini dicatat ke log audit admin.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id` | path | `string` | Ya | Template ID tiket laporan (misal: KKR261100001, DRP261100001, GEO261100001). |


**Request Body:**

* **Content-Type:** `application/json`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `id_petugas` | `string` | **WAJIB** | USR-2609-00003 |


---

## 📌 Kelompok: Survei Lapangan

### `GET` /api/v1/survei-lapangan
**Summary:** Daftar survei lapangan  
**Hak Akses (Auth):** 🔒 **`ptg` (Petugas Lapangan)** atau **`adm` / `sadm`**  
**Deskripsi:** Petugas hanya melihat survei miliknya; Admin dan Super Admin melihat semuanya. Urut `tanggal_survei` menurun.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id_laporan` | query | `string` | Tidak | Filter survei berdasarkan ID laporan kekeringan. |
| `per_page` | query | `integer` | Tidak | Jumlah baris per halaman. Maksimal 100, bawaan 25. |
| `page` | query | `integer` | Tidak | Nomor halaman (paginator Laravel). |


---

### `POST` /api/v1/survei-lapangan
**Summary:** Simpan hasil survei lapangan  
**Hak Akses (Auth):** 🔒 **`ptg` (Petugas Lapangan)** atau **`adm` / `sadm`**  
**Deskripsi:** Hanya `ptg` atau `adm` (peran lain 403). Survei hanya boleh dibuat setelah laporan kekeringan lolos validasi awal admin (`diterima_awal`); laporan lain menghasilkan 422. `dokumentasi` WAJIB diunggah.  

**Request Body:**

* **Content-Type:** `multipart/form-data`

| Field | Tipe Data | Wajib | Contoh / Keterangan |
| :--- | :--- | :--- | :--- |
| `id_laporan` | `string` | **WAJIB** | ID laporan kekeringan (format KKRYYMMXXXXX, 12 karakter) yang sudah diterima. |
| `tanggal_survei` | `string` | **WAJIB** | 2026-09-29 |
| `kondisi_kekeringan` | `string` | **WAJIB** | Kritis |
| `hasil_survei` | `string` | **WAJIB** | Debit sumur 0,1 l/s; warga mengambil air dari sumber berjarak 2 km. |
| `rekomendasi` | `string` | Opsional | Droping air 5.000 liter per dua hari. |
| `dokumentasi` | `string` | **WAJIB** | PDF/JPEG/PNG/WebP maksimal 5 MB. WAJIB. |
| `lokasi` | `string` | Opsional | Boleh dikirim sebagai string JSON pada multipart. |


---

### `GET` /api/v1/survei-lapangan/{id}
**Summary:** Detail survei lapangan  
**Hak Akses (Auth):** 🔒 **`ptg` (Petugas Lapangan)** atau **`adm` / `sadm`**  
**Deskripsi:** Menyertakan laporan kekeringan yang disurvei beserta fotonya.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id` | path | `string` | Ya | Template ID tiket laporan (misal: KKR261100001, DRP261100001, GEO261100001). |


---

## 📌 Kelompok: Geocoding

### `GET` /api/v1/geocode/koordinat-ke-alamat
**Summary:** Deteksi Alamat dari Titik Koordinat (Publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Mengubah titik koordinat (lintang/latitude dan bujur/longitude) menjadi informasi rincian alamat lengkap yang mudah dipahami, meliputi nama jalan, desa/kelurahan, kecamatan, kabupaten, provinsi, hingga kode pos. Terintegrasi dengan batas wilayah resmi Kabupaten Jember dan OpenStreetMap Nominatim. Batas laju: 60 permintaan per menit.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `lat` | query | `number` | Ya | Lintang WGS84. Contoh di dalam Kabupaten Jember. |
| `lng` | query | `number` | Ya | Bujur WGS84. Contoh di dalam Kabupaten Jember. |


---

### `GET` /api/v1/geocode/cari-alamat
**Summary:** Pencarian Lokasi dari Teks Alamat (Publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Forward geocoding ke OpenStreetMap Nominatim. Kata kunci minimal 3 karakter. Batas laju: 60 permintaan per menit.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `q` | query | `string` | Ya | Kata kunci alamat, minimal 3 karakter (OpenStreetMap Nominatim). |


---

## 📌 Kelompok: Katalog Data Spasial

### `GET` /api/v1/katalog
**Summary:** Daftar katalog data spasial (Sprint 2)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Menampilkan 6 kartu katalog dataset spasial resmi JANGKAR (Batas Wilayah, Embung, Analisis Kekeringan, Sumber Air, Lokasi Droping Air, Survei Geolistrik). Saat pengguna memilih atau mengeklik detail, sistem langsung mengarahkan dan menampilkan layer tersebut pada WebGIS.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `kategori` | query | `string` | Tidak | Filter dataset berdasarkan kategori (contoh: "Sumber Daya Air", "Batas Wilayah", "Kegiatan Mitigasi") |
| `search` | query | `string` | Tidak | Cari dataset berdasarkan kata kunci judul atau deskripsi |


---

## 📌 Kelompok: Peta Spasial

### `GET` /api/v1/peta/laporan-daerah
**Summary:** Laporan Daerah / Rekapitulasi Peta Spasial (publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Menggabungkan seluruh layer sebaran laporan daerah (kekeringan, droping air, titik mata air) beserta statistik jumlah fitur per wilayah. Paling efisien dipakai saat inisialisasi peta dashboard.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id_desa` | query | `string` | Tidak | Filter berdasarkan kode PUM desa/kelurahan (kdepum), mis. `35.09.08.2004`. |


---

### `GET` /api/v1/peta/sebaran-kekeringan
**Summary:** Layer sebaran laporan kekeringan (publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Maksimal 500 fitur terbaru, urut `tanggal_pelaporan` menurun. Mendukung filter id_desa, id_kecamatan, dan radius sekitar pengguna (lat, lng, radius_km).  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id_desa` | query | `string` | Tidak | Filter berdasarkan kode PUM desa/kelurahan (kdepum), mis. `35.09.08.2004`. |
| `id_kecamatan` | query | `string` | Tidak | Filter poligon desa berdasarkan kode PUM kecamatan (kdcpum), mis. `35.09.08`. |


---

### `GET` /api/v1/peta/sebaran-droping-air
**Summary:** Layer sebaran permohonan droping air (publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Mendukung filter id_desa, id_kecamatan, dan radius kegiatan mitigasi terdekat (lat, lng, radius_km).  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id_desa` | query | `string` | Tidak | Filter berdasarkan kode PUM desa/kelurahan (kdepum), mis. `35.09.08.2004`. |
| `id_kecamatan` | query | `string` | Tidak | Filter poligon desa berdasarkan kode PUM kecamatan (kdcpum), mis. `35.09.08`. |


---

### `GET` /api/v1/peta/sebaran-mata-air
**Summary:** Layer sebaran titik mata air (publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Mendukung filter id_desa, id_kecamatan, dan radius kegiatan mitigasi terdekat (lat, lng, radius_km).  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id_desa` | query | `string` | Tidak | Filter berdasarkan kode PUM desa/kelurahan (kdepum), mis. `35.09.08.2004`. |
| `id_kecamatan` | query | `string` | Tidak | Filter poligon desa berdasarkan kode PUM kecamatan (kdcpum), mis. `35.09.08`. |


---

### `GET` /api/v1/peta/poligon-kecamatan
**Summary:** Layer poligon batas kecamatan (publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Batas wilayah 31 kecamatan di Kabupaten Jember beserta nama kecamatannya.  

---

### `GET` /api/v1/peta/batas-kabupaten
**Summary:** Layer poligon batas kabupaten (publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Batas wilayah terluar Kabupaten Jember dalam format GeoJSON FeatureCollection untuk keperluan layer garis batas di WebGIS/peta.  

---

### `GET` /api/v1/peta/poligon-kabupaten
**Summary:** Layer poligon batas kabupaten (publik, alias)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Alias dari /api/v1/peta/batas-kabupaten.  

---

### `GET` /api/v1/peta/batas-kecamatan
**Summary:** Layer poligon batas kecamatan (publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Batas wilayah 31 kecamatan di Kabupaten Jember hasil konsolidasi single source dari tabel kecamatan.  

---

### `GET` /api/v1/peta/poligon-desa
**Summary:** Layer poligon batas desa (publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Batas wilayah 248 desa/kelurahan. Gunakan `id_kecamatan` bila hanya ingin memuat satu kecamatan agar respons lebih ringan.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `id_kecamatan` | query | `string` | Tidak | Filter poligon desa berdasarkan kode PUM kecamatan (kdcpum), mis. `35.09.08`. |


---

### `GET` /api/v1/peta/sebaran-embung
**Summary:** Layer titik sebaran embung (publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Layer GeoJSON titik inventarisasi embung di Kabupaten Jember untuk katalog data WebGIS.  

---

## 📌 Kelompok: Master Data Wilayah

### `GET` /api/v1/desa
**Summary:** Daftar desa (publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Daftar desa di Kabupaten Jember beserta kecamatannya, diurutkan berdasarkan nama desa. Dipakai frontend untuk mengisi pilihan wilayah.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `per_page` | query | `integer` | Tidak | Jumlah baris per halaman. Maksimal 100, bawaan 25. |
| `page` | query | `integer` | Tidak | Nomor halaman (paginator Laravel). |


---

### `GET` /api/v1/wilayah/resolve
**Summary:** Resolusi koordinat ke wilayah desa (publik)  
**Hak Akses (Auth):** `PUBLIC` (Tanpa Login)  
**Deskripsi:** Mencari desa yang poligonnya melingkupi titik. Bila titik berada di celah antar poligon (sungai, jalan, pesisir), dipetakan ke desa terdekat dalam radius 300 meter dan `perkiraan` bernilai true.  

**Parameter (Path / Query):**

| Nama Parameter | In | Tipe | Wajib | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| `lat` | query | `number` | Ya | Lintang WGS84. Contoh di dalam Kabupaten Jember. |
| `lng` | query | `number` | Ya | Bujur WGS84. Contoh di dalam Kabupaten Jember. |


---

