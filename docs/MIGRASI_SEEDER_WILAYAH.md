# Migrasi & Seeder Data Wilayah — `kecamatan` dan `desa`

Dokumen ini **khusus** membahas dua tabel master wilayah: `kecamatan` (31 kecamatan Kabupaten
Jember) dan `desa` (248 desa/kelurahan). Isinya: bagaimana tabelnya dibuat oleh migrasi, bagaimana
datanya dimasukkan oleh seeder, kenapa bentuknya seperti itu, dan cara memverifikasi/memperbaiki
kalau bermasalah.

Untuk pengujian endpoint API, lihat [API_TESTING_SWAGGER.md](API_TESTING_SWAGGER.md) dan
[halaman visual cara pakai Swagger](cara-pakai-swagger.html).

- Ruang lingkup: DDL `kecamatan`/`desa` + alur seeding-nya saja.
- Di luar lingkup: 20+ tabel lain di migrasi yang sama (`users`, `laporan_*`, `survei_*`, dst.),
  tabel referensi (`role`, `status_pengaduan`, `tujuan_droping_air`), dan seeder user.

---

## 1. Peta file

| Komponen | Path | Peran |
|---|---|---|
| Migrasi | [database/migrations/2026_09_22_000000_replace_legacy_schema_with_sds.php](../database/migrations/2026_09_22_000000_replace_legacy_schema_with_sds.php) | Membuat tabel `kecamatan` + `desa` (dan seluruh skema SDS lain) |
| Migrasi kode PUM | [Modules/MasterData/database/migrations/2026_09_29_000002_use_pum_code_as_wilayah_primary_key.php](../Modules/MasterData/database/migrations/2026_09_29_000002_use_pum_code_as_wilayah_primary_key.php) | Mengubah tipe PK `kecamatan`/`desa` + kolom FK-nya dari UUID ke `VARCHAR(36)` berisi kode PUM |
| Seeder kecamatan | [Modules/MasterData/database/seeders/KecamatanSeeder.php](../Modules/MasterData/database/seeders/KecamatanSeeder.php) | Menyemai 31 kecamatan dari berkas SQL |
| Seeder desa | [Modules/MasterData/database/seeders/DesaSeeder.php](../Modules/MasterData/database/seeders/DesaSeeder.php) | Menyemai 248 desa dari berkas SQL |
| Seeder perapian | [Modules/MasterData/database/seeders/MigrasiKeKodePumSeeder.php](../Modules/MasterData/database/seeders/MigrasiKeKodePumSeeder.php) | Memindahkan referensi desa dari id UUID lama ke kode PUM, lalu menghapus baris wilayah lama yang duplikat |
| Aturan kode PUM | [Modules/MasterData/app/Support/KodePum.php](../Modules/MasterData/app/Support/KodePum.php) | Pola kode PUM: `kdcpum` 8 karakter (kecamatan), `kdepum` 13 karakter (desa) |
| Orkestrator modul | [Modules/MasterData/database/seeders/MasterDataDatabaseSeeder.php](../Modules/MasterData/database/seeders/MasterDataDatabaseSeeder.php) | Memanggil KecamatanSeeder → DesaSeeder → MigrasiKeKodePumSeeder |
| Orkestrator aplikasi | [database/seeders/DatabaseSeeder.php](../database/seeders/DatabaseSeeder.php) | Titik masuk `php artisan db:seed` |
| Data kecamatan | [Modules/MasterData/database/data/kecamatan_jember.sql](../Modules/MasterData/database/data/kecamatan_jember.sql) | 2,4 MB — 52 baris, 1 pernyataan INSERT dengan 31 VALUES |
| Data desa | [Modules/MasterData/database/data/desa_jember.sql](../Modules/MasterData/database/data/desa_jember.sql) | 6,8 MB — 282 baris, 1 pernyataan INSERT dengan 248 VALUES |
| Arsip nama resmi | [Modules/MasterData/database/data/desa_jember_raw.csv](../Modules/MasterData/database/data/desa_jember_raw.csv) | 4,3 KB — daftar resmi nama kecamatan/desa (acuan ejaan) |
| Sumber mentah | [Modules/MasterData/database/seeders/sql/](../Modules/MasterData/database/seeders/sql) | Ekspor QGIS asli: `Kecamatan_Jember_SQL.sql` (2,4 MB), `Batas_Jember_SQL.sql` (1,4 MB) |
| Model | [Modules/MasterData/app/Models/Kecamatan.php](../Modules/MasterData/app/Models/Kecamatan.php), [Desa.php](../Modules/MasterData/app/Models/Desa.php) | Eloquent `SoftDeletes`, PK string non-incrementing berisi **kode PUM** |

Perintah singkat:

```bash
# sekali jalan (uji coba bersih)
php artisan migrate --seed

# hanya wilayah (tanpa menyentuh seeder lain)
php artisan db:seed --class="Modules\MasterData\Database\Seeders\MasterDataDatabaseSeeder"

# per tabel
php artisan db:seed --class="Modules\MasterData\Database\Seeders\KecamatanSeeder"
php artisan db:seed --class="Modules\MasterData\Database\Seeders\DesaSeeder"
```

---

## 2. Cara kerja migrasi

### 2.1 Bentuk berkasnya

Seluruh DDL berada di dalam satu heredoc yang dikirim mentah ke PostgreSQL:

```php
return new class extends Migration
{
    private const LEGACY_TABLES = ['surat_tugas', 'laporan', 'users', 'desa', 'kecamatan', 'role'];

    public function up(): void
    {
        DB::transaction(function (): void {
            // 1) relokasi skema lama ke schema legacy_backup
            // 2) DB::unprepared(<<<'SQL' ... SQL);   <-- semua DDL + data awal
        });
    }
};
```

Alasan memakai `DB::unprepared` + heredoc, bukan `Schema::create`: fitur yang dibutuhkan tidak bisa
dinyatakan lewat Blueprint PostgreSQL — `GEOMETRY(MultiPolygon,4326)`, index `GIST`, `CHECK
(ST_IsValid(...))`, fungsi plpgsql, dan trigger. Karena itu bentuk tabelnya persis seperti tulisan SQL
di bawah, bukan hasil terjemahan Laravel.

Catatan kecil: nama berkasnya `replace_legacy_schema_with_sds`, dan kata "legacy" di situ menunjuk
ke skema lama (migrasi `2026_09_03_*`), bukan ke tabel `kecamatan`/`desa` yang sekarang.

### 2.2 Langkah sebelum DDL: skema lama direlokasi, bukan dihapus

`up()` menerima array `LEGACY_TABLES` (termasuk `kecamatan` dan `desa`). Untuk setiap nama yang ada
di schema `public`:

```sql
CREATE SCHEMA IF NOT EXISTS legacy_backup;
ALTER TABLE public."kecamatan" SET SCHEMA legacy_backup;   -- dst.
```

Tipe enum lama (`user_status`, `laporan_status`, `surat_tugas_status`) juga dipindah dengan
`ALTER TYPE ... SET SCHEMA legacy_backup`. Di environment `testing`, `legacy_backup` di-`DROP SCHEMA
... CASCADE` lebih dulu supaya setiap kali tes skemanya bersih.

Konsekuensinya (terverifikasi lewat query): schema `legacy_backup` sekarang berisi `role`,
`surat_tugas`, `laporan`, `users`, `desa`, `kecamatan`. Jadi kalau Anda mencari tabel `kecamatan`
versi lama, tabel itu masih ada — di `legacy_backup`, bukan hilang.

### 2.3 Prasyarat database

Dua baris pertama heredoc:

```sql
CREATE EXTENSION IF NOT EXISTS pgcrypto;   -- gen_random_uuid()
CREATE EXTENSION IF NOT EXISTS postgis;    -- GEOMETRY, GIST, ST_IsValid, ST_GeomFromEWKB
```

Artinya: database **wajib PostgreSQL + PostGIS**, dan role yang dipakai harus boleh membuat
extension (biasanya `postgres`/superuser). Tanpa PostGIS, migrasi gagal di `CREATE TABLE
"kecamatan"` karena tipe `GEOMETRY` tidak dikenal. Ekstensi `pgcrypto` dibutuhkan untuk default
`gen_random_uuid()` pada kolom `id`.

### 2.4 Tabel `kecamatan`

> **Revisi 29 Sep 2026 — PK sekarang kode PUM.** Migrasi SDS membuat `"id" UUID`, lalu migrasi
> `2026_09_29_000002_use_pum_code_as_wilayah_primary_key` mengubahnya menjadi `VARCHAR(36)` yang
> berisi kode PUM kecamatan (`kdcpum`). Detailnya di bagian 2.10.

```sql
-- DDL asli migrasi SDS (tipe id masih UUID; lihat 2.10 untuk tipe akhirnya)
CREATE TABLE IF NOT EXISTS "kecamatan" (
    "id" UUID NOT NULL DEFAULT gen_random_uuid() PRIMARY KEY,
    "nama_kecamatan" VARCHAR(100) NOT NULL,
    "luas_wilayah" DECIMAL(10,2) NULL,
    "deskripsi" TEXT NULL,
    "lokasi" GEOMETRY(MultiPolygon,4326) NOT NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "kecamatan_lokasi_valid_check" CHECK (ST_IsValid("lokasi"))
);
CREATE INDEX IF NOT EXISTS "idx_kecamatan_lokasi"     ON "kecamatan" USING GIST("lokasi");
CREATE INDEX IF NOT EXISTS "idx_kecamatan_deleted_at" ON "kecamatan"("deleted_at");
```

| Kolom | Catatan |
|---|---|
| `id` | **Kode PUM kecamatan (`kdcpum`)** sejak revisi 29 Sep 2026, mis. `35.09.08` untuk Kecamatan Puger; tipenya `VARCHAR(36)`. Seeder selalu mengirim nilai eksplisit, jadi default `gen_random_uuid()::text` hanya terpakai untuk baris yang tidak punya kode PUM |
| `nama_kecamatan` | Nama tanpa awalan "Kecamatan" (contoh: `Jombang`) |
| `luas_wilayah`, `deskripsi` | Boleh NULL; **seeder tidak mengisinya** (lihat 3.8) |
| `lokasi` | MultiPolygon SRID 4326, NOT NULL, harus valid → `ST_IsValid` harus `true` |
| `deleted_at` | Soft delete → semua query aplikasi otomatis menambahkan `deleted_at IS NULL` |

**Kode wilayah sekarang menjadi PK.** Sejak revisi 29 Sep 2026, `id` berisi kode PUM dari berkas
sumber (`kdcpum`), jadi tidak perlu kolom kode tambahan. Sebelumnya kode hanya dicatat sebagai
komentar di ujung baris `kecamatan_jember.sql` (contoh `-- 35.09.01`); komentar itu sudah tidak ada
karena nilainya pindah ke PK.

`idx_kecamatan_lokasi` (GIST) yang membuat query spasial seperti `ST_Covers`/`ST_Intersects` cepat —
ini yang dipakai peta, agregasi, dan `WilayahResolver`.

### 2.5 Tabel `desa`

```sql
CREATE TABLE IF NOT EXISTS "desa" (
    "id" UUID NOT NULL DEFAULT gen_random_uuid() PRIMARY KEY,
    "id_kecamatan" UUID NOT NULL,   -- keduanya jadi VARCHAR(36) berisi kode PUM (lihat 2.10)
    "nama_desa" VARCHAR(100) NOT NULL,
    "lokasi" GEOMETRY(MultiPolygon,4326) NOT NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "desa_id_kecamatan_foreign" FOREIGN KEY("id_kecamatan") REFERENCES "kecamatan"("id") ON DELETE RESTRICT,
    CONSTRAINT "desa_lokasi_valid_check" CHECK (ST_IsValid("lokasi"))
);
CREATE INDEX IF NOT EXISTS "idx_desa_lokasi"        ON "desa" USING GIST("lokasi");
CREATE INDEX IF NOT EXISTS "idx_desa_id_kecamatan"  ON "desa"("id_kecamatan");
CREATE INDEX IF NOT EXISTS "idx_desa_deleted_at"    ON "desa"("deleted_at");
```

Poin penting:

- **Kelurahan dan desa sama-sama masuk tabel `desa`** — tidak ada tabel `kelurahan`. Dari 248 baris,
  22 kelurahan + 226 desa.
- FK ke `kecamatan` bersifat `ON DELETE RESTRICT`: kecamatan yang masih punya desa tidak bisa
  dihapus keras. Menghapus kecamatan harus lewat soft delete (atau desanya dipindah/dihapus dulu).
- `id_kecamatan` NOT NULL, jadi urutan seeding **wajib** kecamatan dulu.

### 2.6 Trigger `updated_at`

```sql
CREATE OR REPLACE FUNCTION public.set_updated_at()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS "trg_kecamatan_updated_at" ON "kecamatan";
CREATE TRIGGER "trg_kecamatan_updated_at" BEFORE UPDATE ON "kecamatan" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

DROP TRIGGER IF EXISTS "trg_desa_updated_at" ON "desa";
CREATE TRIGGER "trg_desa_updated_at" BEFORE UPDATE ON "desa" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();
```

Jadi `updated_at` diisi database, bukan aplikasi. Karena `ON CONFLICT DO UPDATE` pada seeder juga
menyentuh baris lama, menjalankan ulang seeder akan memperbarui `updated_at` (lihat 3.5).

### 2.7 Yang **tidak** dilakukan migrasi

Setelah `php artisan migrate`, tabel `kecamatan` dan `desa` **kosong (0 baris)**. Migrasi hanya
mengisi tiga tabel referensi kecil di bagian akhir heredoc — ini bukan penyemai wilayah:

```sql
INSERT INTO "role" ("id", "nama_role") VALUES ('adm','Admin'), ('wrg','Warga'), ('ptg','Petugas Lapangan'), ('sadm','Super Admin') ON CONFLICT ("id") DO NOTHING;
INSERT INTO "status_pengaduan" (...) VALUES (...) ON CONFLICT ("id") DO NOTHING;
INSERT INTO "tujuan_droping_air" (...) VALUES (...) ON CONFLICT ("id") DO NOTHING;
```

Pemisahan ini disengaja: struktur (migrasi) dan data wilayah besar (seeder) supaya migrasi tetap
ringan dan bisa dijalankan tanpa data 9 MB.

Karena DDL-nya memakai `CREATE TABLE IF NOT EXISTS` + `CREATE INDEX IF NOT EXISTS`, menjalankan
migrasi pada database yang tabelnya sudah ada tidak mengubah apa pun — sifatnya idempoten.

### 2.8 `down()`

```php
DROP TABLE IF EXISTS "log_aktivitas_admin", ..., "users", "desa", "kecamatan", ..., "role" CASCADE;
DROP FUNCTION IF EXISTS public.set_updated_at();
```

Dua hal yang perlu diketahui saat rollback:

1. `desa` didaftarkan sebelum `kecamatan` — aman dari error FK.
2. `down()` **tidak** memindahkan kembali tabel dari `legacy_backup`. Setelah rollback, skema lama
   tetap ada di `legacy_backup` (kalau sebelumnya berisi data).

### 2.9 Siapa saja yang bergantung pada dua tabel ini

| Pemakai | Jenis ketergantungan |
|---|---|
| `users.id_desa` | FK `ON DELETE SET NULL` — akun warga/petugas kehilangan wilayahnya kalau desa dihapus keras |
| `laporan_kekeringan.id_desa` | FK `ON DELETE RESTRICT` |
| `laporan_droping_air.id_desa` | FK `ON DELETE RESTRICT` |
| `laporan_geolistrik.id_desa` | FK `ON DELETE RESTRICT` |
| `desa.id_kecamatan` | FK `ON DELETE RESTRICT` |
| [app/Services/WilayahResolver.php](../app/Services/WilayahResolver.php) | Mencari `id_desa` dari koordinat: `ST_Covers` → fallback desa terdekat (`ST_DWithin`, radius default 300 m via `config/services.php` `wilayah.radius_perkiraan_meter`) |

Karena pelaporan memakai `ON DELETE RESTRICT`, praktis desa/kecamatan **tidak boleh** dihapus keras
setelah dipakai. Gunakan soft delete.

### 2.10 Migrasi kode PUM — PK jadi kode wilayah (29 Sep 2026)

`2026_09_29_000002_use_pum_code_as_wilayah_primary_key` memindahkan identitas wilayah dari UUID ke
kode PUM standar:

- `kecamatan.id` ← **kdcpum** (8 karakter, mis. `35.09.08` untuk Kecamatan Puger)
- `desa.id` ← **kdepum** (13 karakter, mis. `35.09.08.2004` untuk Desa Puger Kulon)
- `desa.id_kecamatan`, `users.id_desa`, `laporan_kekeringan.id_desa`, `laporan_droping_air.id_desa`,
  `laporan_geolistrik.id_desa` → ikut jadi `VARCHAR(36)` supaya FK tetap sejenis

Alasannya: identitas wilayah jadi kode resmi yang bisa dilacak langsung ke berkas ekspor BIG
(kolom `kdcpum`/`kdepum`), bukan UUID hash yang formulanya tidak tersimpan di repo.

Isi migrasinya, singkatnya:

1. **FK dilepas dulu** — `desa_id_kecamatan_foreign`, `users_id_desa_foreign`, dan ketiga FK
   `laporan_*.id_desa`. PostgreSQL menolak `ALTER COLUMN … TYPE` pada kolom yang sedang dipakai
   foreign key.
2. `ALTER COLUMN … TYPE VARCHAR(36) USING …::text` untuk `kecamatan.id`, `desa.id`,
   `desa.id_kecamatan`, dan semua `id_desa`. Nilai lama hanya di-cast ke text, tidak diubah.
3. `SET DEFAULT gen_random_uuid()::text` untuk `kecamatan.id` dan `desa.id` — inilah jalur
   **"kalau tidak ada PUM, generate random"**: baris tanpa kode PUM tetap dapat id.
4. FK dipasang lagi dengan aturan semula (`ON DELETE RESTRICT` untuk desa/laporan,
   `ON DELETE SET NULL` untuk `users.id_desa`).

`down()` mengembalikan tipe kolom ke `UUID`, jadi hanya jalan kalau semua nilai sudah UUID lagi.

**Baris wilayah lama tidak ikut berubah.** Database yang sudah terisi masih menyimpan UUID sebagai
teks, sehingga setelah seeder berjalan akan ada dua baris per wilayah. Perapiannya ada di
`MigrasiKeKodePumSeeder` (bagian 3.10).

---

## 3. Cara kerja seeder

### 3.1 Rantai pemanggilan

```
php artisan db:seed
└── Database\Database\Seeders\DatabaseSeeder        (tanpa argumen --class)
    ├── Modules\Auth\Database\Seeders\AuthDatabaseSeeder
    ├── Modules\MasterData\Database\Seeders\MasterDataDatabaseSeeder
    │   ├──                                    KecamatanSeeder        ← 31 kecamatan
    │   ├──                                    DesaSeeder             ← 248 desa (butuh kecamatan)
    │   └──                                    MigrasiKeKodePumSeeder ← rapikan sisa id UUID lama
    ├── Modules\Auth\Database\Seeders\SuperAdminSeeder
    └── Modules\Auth\Database\Seeders\DummyUserSeeder
```

Urutannya bukan selera: `DesaSeeder` butuh id kecamatan berisi kode PUM, dan `SuperAdminSeeder`/`DummyUserSeeder`
butuh `id_desa` (di-resolve dari tabel yang baru terisi). `DatabaseSeeder` memakai trait
`WithoutModelEvents` supaya event model Eloquent tidak menyala selama seeding.

`MasterDataDatabaseSeeder` hanya orkestrator tipis:

```php
$this->call([
    KecamatanSeeder::class,
    DesaSeeder::class,
    // Merapikan baris wilayah ber-id UUID lama pada database yang sudah pernah
    // disemai; tidak melakukan apa pun di instalasi baru.
    MigrasiKeKodePumSeeder::class,
]);
```

### 3.2 `KecamatanSeeder` langkah demi langkah

```php
public function run(): void
{
    // 1) tabel harus ada
    if (! Schema::hasTable('kecamatan')) {
        throw new RuntimeException('Tabel "kecamatan" belum ada. Jalankan "php artisan migrate" terlebih dahulu.');
    }

    // 2) berkas data harus ada
    $path = module_path('MasterData', 'database/data/kecamatan_jember.sql');
    if (! is_file($path)) {
        throw new RuntimeException("Berkas data kecamatan tidak ditemukan: {$path}");
    }

    // 3) kirim isi berkas apa adanya ke PostgreSQL
    DB::unprepared(file_get_contents($path));

    // 4) laporkan hasil + cakupan kode PUM (karena PK-nya kode PUM)
    $aktif = DB::table('kecamatan')->whereNull('deleted_at');
    $this->command?->info(sprintf(
        'Kecamatan Jember: %d baris tersedia, %d memakai kode PUM (kdcpum).',
        (clone $aktif)->count(),
        (clone $aktif)->where('id', 'like', KodePum::AWALAN_JEMBER.'%')->count()
    ));
}
```

Yang penting dari pola ini:

- **`module_path('MasterData', '…')`** (helper dari `nwidart/laravel-modules`, dipakai sejak v13) —
  path absolut ke `Modules/MasterData/...`, jadi tidak bergantung current working directory.
- **`DB::unprepared()`** dipakai karena berkasnya DDL/DML PostgreSQL mentah dengan geometri EWKB
  hex; `DB::insert()`/Eloquent tidak praktis untuk itu (dan akan kena batas ukuran parameter).
- **Gagal cepat dengan `RuntimeException`**, bukan diam-diam lanjut. Pesan errornya sengaja memuat
  perintah perbaikan.
- Hitungan yang dicetak memakai `whereNull('deleted_at')`, jadi cocok dengan jumlah baris aktif.

### 3.3 `DesaSeeder` — dua guard tambahan

```php
if (! Schema::hasTable('desa')) {
    throw new RuntimeException('Tabel "desa" belum ada. Jalankan "php artisan migrate" terlebih dahulu.');
}

if (! Schema::hasTable('kecamatan') || DB::table('kecamatan')->whereNull('deleted_at')->doesntExist()) {
    throw new RuntimeException('Tabel "kecamatan" masih kosong. Jalankan KecamatanSeeder terlebih dahulu (...)');
}

$path = module_path('MasterData', 'database/data/desa_jember.sql');
DB::unprepared(file_get_contents($path));
$this->command?->info(sprintf('Desa/kelurahan Jember: %d baris tersedia.', DB::table('desa')->whereNull('deleted_at')->count()));
```

Guard kedua mencegah dua hal: `id_kecamatan` yang menunjuk kode PUM kecamatan yang tidak ada
(pelanggaran FK), dan hasil setengah jalan kalau seseorang menjalankan `--class=DesaSeeder` pada
database yang baru di-migrate.

### 3.4 Kenapa data dimasukkan lewat berkas `.sql`, bukan `Model::create()`

| Alasan | Penjelasan |
|---|---|
| Geometri asli | Berkas memuat EWKB (hex) hasil ekspor QGIS; lewat Eloquent harus dikonversi ke WKT/GeoJSON dan hasilnya bisa berbeda (ringkas/klip) |
| Kecepatan | 248 poligon besar masuk sebagai **satu** pernyataan. Hasil ukur di mesin dev: seeder desa ≈ 0,22 s, orkestrator modul ≈ 0,44 s |
| Idempotensi | Klausa `ON CONFLICT (id) DO UPDATE` sudah ada di berkas, jadi penyemaian ulang tidak menggandakan baris — selama barisnya punya kode PUM. Baris tanpa kode PUM ber-id acak, jadi bertambah setiap kali disemai |
| Bisa ditelusuri | Berkasnya bisa di-`git diff` untuk melihat perubahan geometri |
| Tanpa event model | Tidak memicu `saving/saved`, jadi tidak ada side effect tak terduga dari model |

Berkas tidak memakai `BEGIN`/`COMMIT` karena satu pernyataan `INSERT` sudah atomik dengan
sendirinya — kalau gagal, tidak ada baris yang tertulis separuh.

### 3.5 Anatomi berkas data

Bentuk umumnya (disederhanakan — bagian hex dipotong):

```sql
-- Data master kecamatan Kabupaten Jember (31 kecamatan, kode BPS 35.09.01-35.09.31)
-- … blok komentar provenance …
-- Dipakai oleh Modules\MasterData\Database\Seeders\KecamatanSeeder.
-- Tanpa BEGIN/COMMIT: satu pernyataan INSERT sudah atomik dengan sendirinya.

INSERT INTO "kecamatan" ("id", "nama_kecamatan", "lokasi", "created_at", "updated_at")
VALUES
  ('35.09.01', 'Jombang',
      ST_Multi(ST_CollectionExtract(ST_MakeValid(ST_SetSRID(ST_GeomFromEWKB(decode('0106…00','hex')), 4326)), 3)), NOW(), NOW()),
  -- … 30 baris lain …
ON CONFLICT ("id") DO UPDATE
    SET "nama_kecamatan" = EXCLUDED."nama_kecamatan",
        "lokasi"         = EXCLUDED."lokasi",
        "updated_at"     = NOW();
```

`desa_jember.sql` berbeda sedikit: kolomnya `("id", "id_kecamatan", "nama_desa", "lokasi", …)` dan
geometrinya dilewatkan `ST_Force2D` lebih dulu, karena sumber 3D sedangkan kolomnya 2D:

```sql
ST_Multi(ST_CollectionExtract(ST_MakeValid(ST_Force2D(ST_SetSRID(ST_GeomFromEWKB(decode('0106…','hex')), 4326))), 3))
```

Urutan konversi geometri itu bukan hiasan — masing-masing menyelesaikan satu hal:

| Fungsi | Alasan ada |
|---|---|
| `decode(hex,'hex')` | Mengubah teks hex di berkas jadi `bytea` EWKB |
| `ST_GeomFromEWKB` | Membaca EWKB (biner) jadi geometry; EWKB membawa SRID dan tipe MultiPolygon asli |
| `ST_SetSRID(…, 4326)` | Menegaskan SRID 4326 kalau EWKB-nya tidak membawa SRID |
| `ST_Force2D` | **Hanya desa**: sumber ber-Z, kolom `GEOMETRY(MultiPolygon,4326)` 2D |
| `ST_MakeValid` | Memenuhi `CHECK (ST_IsValid(lokasi))` — poligon hasil ekspor masih ada yang self-intersection |
| `ST_CollectionExtract(…, 3)` | Mengambil komponen polygon saja dari hasil validasi (kalau muncul line/point) |
| `ST_Multi` | Menjamin tipenya MultiPolygon (bukan Polygon biasa), sesuai deklarasi kolom |

Kalau mengedit berkas ini: jangan hapus satu pun fungsi di atas, jangan ubah `4326`/`3`, dan
pertahankan `ON CONFLICT` yang sama (`id` untuk kecamatan; `id` + `id_kecamatan` + `nama_desa` +
`lokasi` untuk desa).

### 3.6 PK memakai kode PUM

Sejak revisi 29 Sep 2026, `id` wilayah **adalah** kode PUM dari berkas sumber ekspor BIG, bukan lagi
UUID. Nilainya sama di semua environment, tidak berubah saat seeder dijalankan ulang, sehingga
relasi antar berkas (dan data user/laporan yang sudah ada) tetap konsisten.

| Tabel | Kolom sumber | Bentuk PK | Contoh |
|---|---|---|---|
| `kecamatan` | `kdcpum` | 8 karakter | `35.09.08` (Kecamatan Puger) |
| `desa` | `kdepum` | 13 karakter | `35.09.08.2004` (Desa Puger Kulon) |

`desa.id_kecamatan` memakai 8 karakter pertama `kdepum`, jadi baris desa selalu menunjuk kecamatan
yang benar tanpa perlu tabel pemetaan tambahan. Aturan polanya ada di satu tempat:
[Modules/MasterData/app/Support/KodePum.php](../Modules/MasterData/app/Support/KodePum.php).

**Kalau tidak ada kode PUM.** Baris wilayah yang tidak punya `kdcpum`/`kdepum` tetap sah disemai
id-nya dari DEFAULT kolom (`gen_random_uuid()::text`). Konsekuensinya baris itu **tidak idempoten**:
setiap penyemaian ulang membuat baris baru, karena id acak tidak pernah bentrok dengan
`ON CONFLICT ("id")`. Karena itu 31/31 kecamatan dan 248/248 desa Jember sengaja selalu memakai kode
PUM dari berkas sumber.

Kalau `kecamatan_jember.sql` digenerate ulang, `desa_jember.sql` **wajib** ikut digenerate ulang —
248 nilai `id_kecamatan` di dalamnya mengacu ke daftar kode PUM kecamatan.

### 3.7 Kenapa nama tidak bisa dipakai sebagai kunci relasi

Dari 248 baris desa hanya ada **238 nama unik** — 10 nama muncul di lebih dari satu kecamatan
(contoh: `Sumberagung`, `Sukorejo`). Ditambah variasi ejaan antar sumber (`Balungkidul` →
`Balung Kidul`), pencocokan lewat nama rapuh. Itulah sebabnya relasi memakai kode PUM (kode wilayah
resmi), bukan pencocokan nama — contoh nyata: `Ajung` ada di Kecamatan Ajung (`35.09.17.2004`) dan di
Kecamatan Kalisat (`35.09.27.2008`). Berkas `desa_jember_raw.csv` (daftar nama resmi) hanya dipakai
sebagai acuan ejaan saat pemetaan kode.

### 3.8 Kolom yang dibiarkan kosong

Seeder hanya mengisi `id`, `nama_kecamatan`/`id_kecamatan`, `nama_desa`, `lokasi`, `created_at`,
`updated_at`. Hasilnya, di data dev sekarang: **31 baris `kecamatan` semuanya `luas_wilayah NULL`
dan `deskripsi NULL`.** Kalau fitur butuh luas wilayah atau deskripsi, itu pekerjaan terpisah (hitung
`ST_Area`, atau input manual lewat panel admin) — bukan sesuatu yang hilang karena migrasi gagal.

### 3.9 Asal data & apa yang tidak ikut di repo

| Berkas | Isi | Status |
|---|---|---|
| `kecamatan_jember.sql` | 31 kecamatan, dikutip dari ekspor QGIS `Kecamatan_Jember_SQL.sql` (kolom `nama`, `kdcpum` = kode PUM, `wadmkc`, `wadmkk`, `provinsi`) | di repo |
| `desa_jember.sql` | 248 desa/kelurahan dari kolom `kdepum` sumber `Kelurahan_Desa_Jember_Fix.sql` (292 baris dari 5 kabupaten, difilter `wadmkk = 'Jember'`; 2 baris bergeometri kosong memang di luar Jember) | di repo |
| `desa_jember_raw.csv` | Daftar nama resmi Kemendagri/BPS (253 baris, kolom `kode kecamatan, nama kecamatan, kode desa, nama desa`) — acuan ejaan | di repo |
| `seeders/sql/Kecamatan_Jember_SQL.sql`, `seeders/sql/Batas_Jember_SQL.sql` | Ekspor mentah BIG/Pusat Pemetaan Batas Wilayah | di repo |
| `Kelurahan_Desa_Jember_Fix.sql` | Sumber mentah desa | **tidak ada di repo** (hanya dirujuk di komentar) |

Sumber: geodatabase batas wilayah administrasi BIG (Pusat Pemetaan Batas Wilayah), diekspor via QGIS.

### 3.10 `MigrasiKeKodePumSeeder` — merapikan id wilayah lama

Seeder ini hanya bekerja pada database yang **sudah pernah disemai** sebelum PK wilayah memakai
kode PUM. Di instalasi baru ia tidak menemukan apa pun dan mencetak
`Kode PUM: tidak ada baris wilayah lama yang perlu dipindahkan.`

Langkahnya:

1. **Peta desa lama → desa kode PUM.** Baris desa yang id-nya bukan kode PUM (masih UUID) dicocokkan
   ke baris kode PUM dengan kunci **nama desa + nama kecamatan**, karena id lama tidak menyimpan kode
   wilayah. Pencocokan nama saja tidak cukup — 10 nama desa muncul di lebih dari satu kecamatan.
2. **Referensi dipindahkan.** `users.id_desa` dan `laporan_kekeringan`/`laporan_droping_air`/
   `laporan_geolistrik`.`id_desa` yang masih menunjuk id lama diarahkan ke id kode PUM. Diuji di
   database dev: 14 referensi berpindah, semuanya ke `35.09.20.1006` (Jemberlor, Patrang).
3. **Baris desa lama dihapus** — hanya kalau sudah tergantikan baris kode PUM dan tidak dipakai
   referensi mana pun.
4. **Baris kecamatan lama dihapus** — kecamatan adalah FK desa, jadi langkah ini dijalankan setelah
   desa lama dibersihkan. Diuji: 31 baris kecamatan lama terhapus pada eksekusi berikutnya.

Yang **tidak** disentuh: baris lama yang tidak bisa dicocokkan atau masih dipakai referensi. Jadi
seeder ini tidak pernah menghapus data yang masih terpakai.

---

## 4. Urutan menjalankan

| Skenario | Perintah |
|---|---|
| Instalasi baru | `php artisan migrate --seed` |
| Database sudah migrasi, wilayah belum ada | `php artisan db:seed --class="Modules\MasterData\Database\Seeders\MasterDataDatabaseSeeder"` |
| Hanya kecamatan | `php artisan db:seed --class="Modules\MasterData\Database\Seeders\KecamatanSeeder"` |
| Perbaiki geometri desa (berkas diubah) | `php artisan db:seed --class="Modules\MasterData\Database\Seeders\DesaSeeder"` (idempoten) |
| Database lama (id wilayah masih UUID) | `php artisan migrate` lalu `php artisan db:seed --class="Modules\MasterData\Database\Seeders\MasterDataDatabaseSeeder"` — `MigrasiKeKodePumSeeder` memindahkan referensi dan menghapus baris wilayah lama |
| Bangun ulang total (⚠ menghapus semua tabel di schema `public`) | `php artisan migrate:fresh --seed` |
| Rollback skema | `php artisan migrate:rollback --step=1` |

Urutan yang tidak boleh dibalik: **migrate → KecamatanSeeder → DesaSeeder**.

Catatan saat membaca `php artisan migrate:status`: entri `2026_09_03_000001_create_role_table`,
`…_000002_create_kecamatan_table`, `…_000003_create_desa_table`, `…_000004_create_users_table`,
`2026_09_11_000001_create_laporan_table`, dan `…_000002_create_surat_tugas_table` masih tercatat
`Ran` walaupun berkas migrasinya sudah dihapus dari folder modul. Itu riwayat batch lama — bukan
error, dan jangan dibuatkan berkasnya kembali.

Alasannya: DDL keenam berkas itu sudah pindah ke folder modul pemiliknya.
`role`, `users`, `kecamatan`, dan `desa` dibuat oleh
`database/migrations/2026_09_22_000000_replace_legacy_schema_with_sds.php`, sedangkan perubahan
PK wilayah ke kode PUM ada di
`Modules/MasterData/database/migrations/2026_09_29_000002_use_pum_code_as_wilayah_primary_key.php`.

Tabel `laporan` dan `surat_tugas` ikut dipindahkan SDS ke schema `legacy_backup` padahal modul
SuratTugas masih memakainya, jadi keduanya dibuat ulang lewat
`Modules/Laporan/database/migrations/2026_09_30_000000_recreate_laporan_table.php` dan
`Modules/SuratTugas/database/migrations/2026_09_30_000001_recreate_surat_tugas_table.php`.

Dua catatan penting soal migrasi di folder modul: hanya modul yang `enabled` di
`modules_statuses.json` yang migrasinya terdaftar (`LaravelModulesServiceProvider::registerMigrations()`
memakai `Module::allEnabled()`), dan urutan antar-folder tetap benar karena Laravel mengurutkan
migrasi berdasarkan nama berkasnya.

---

## 5. Verifikasi

Jalankan setelah seeding:

```bash
php artisan tinker --execute="
echo 'kecamatan=' . DB::table('kecamatan')->count() . ' desa=' . DB::table('desa')->count() . PHP_EOL;
echo 'kecamatan_berpum=' . DB::table('kecamatan')->where('id','like','35.09.%')->count() . PHP_EOL;
echo 'desa_berpum=' . DB::table('desa')->where('id','like','35.09.%')->count() . PHP_EOL;
echo 'desa_tanpa_kecamatan=' . DB::table('desa')->leftJoin('kecamatan','kecamatan.id','=','desa.id_kecamatan')->whereNull('kecamatan.id')->count() . PHP_EOL;
echo 'geom=' . json_encode(DB::selectOne('SELECT ST_SRID(lokasi) srid, ST_NDims(lokasi) dims, ST_IsValid(lokasi) valid FROM desa LIMIT 1')) . PHP_EOL;
"
```

`desa_tanpa_kecamatan` = desa tanpa induk (orphan): `id_kecamatan` yang tidak punya pasangan di tabel `kecamatan`. Angka selain 0 berarti ada desa menggantung dan relasinya rusak.

Hasilnya (diukur 29 Sep 2026, mesin dev Laragon):

| Pemeriksaan | Hasil |
|---|---|
| Jumlah kecamatan | 31 (0 soft-deleted) |
| Jumlah desa | 248 |
| Desa tanpa kecamatan | 0 |
| Kecamatan tanpa desa | 0 |
| Desa per kecamatan | min 5, maks 12 |
| Kolom geometry | `SRID 4326`, `NDims 2`, `ST_IsValid true` |
| Trigger | `trg_kecamatan_updated_at` dan `trg_desa_updated_at` ada |
| FK dari/ke | `desa → kecamatan`; `users`, `laporan_kekeringan`, `laporan_droping_air`, `laporan_geolistrik` → `desa` |
| Ekstensi | `postgis`, `pgcrypto` aktif |
| PK kode PUM | Setelah revisi 29 Sep 2026: 31/31 kecamatan dan 248/248 desa ber-id kode PUM; contoh `35.09.08` (Puger) dan `35.09.08.2004` (Puger Kulon) |
| Idempotensi | `KecamatanSeeder` dijalankan ulang → tetap 31 (`… 31 baris tersedia, 31 memakai kode PUM (kdcpum).`); `DesaSeeder` dijalankan ulang → tetap 248 (`… 248 baris tersedia, 248 memakai kode PUM (kdepum).`); `MigrasiKeKodePumSeeder` → `tidak ada baris wilayah lama yang perlu dipindahkan` |
| Referensi desa | 5 `users` + 7 `laporan_kekeringan` + 1 `laporan_droping_air` + 1 `laporan_geolistrik` semuanya menunjuk id kode PUM setelah perapian |
| Resolusi titik | `(-8.1686, 113.7020)` → `35.09.20.1006` Jemberlor, Patrang (metode `covers`) |
| Filter peta | `GET /api/v1/peta/poligon-desa?id_kecamatan=35.09.08` → 12 fitur (desa Puger), tanpa filter → 248 fitur |
| Durasi | `DesaSeeder` ≈ 0,22 s; `MasterDataDatabaseSeeder` ≈ 0,44 s |
| Baris berkas | `kecamatan_jember.sql`: 31 VALUES; `desa_jember.sql`: 248 VALUES |

---

## 6. Jebakan yang sering kena

1. **"Tabel 'kecamatan' belum ada"** → migrasi belum jalan. `php artisan migrate`, lalu seed ulang.
2. **"Tabel 'kecamatan' masih kosong"** → menjalankan `DesaSeeder` langsung tanpa `KecamatanSeeder`.
   Jalankan orkestrator modulnya, atau KecamatanSeeder dulu.
3. **`SQLSTATE[42704] type "geometry" does not exist`** → PostGIS belum aktif di database tujuan;
   `CREATE EXTENSION postgis` butuh role berhak (superuser).
4. **Jumlah baris < 31/248 padahal seeder "DONE"** → ada baris ber-`deleted_at` tidak NULL. Pesan
   seeder memakai `whereNull('deleted_at')`, sedangkan berkasnya **tidak** mengembalikan baris yang
   di-soft-delete (klausa `ON CONFLICT DO UPDATE` tidak menyentuh `deleted_at`). Pulihkan dengan
   `restore()`, bukan dengan seed ulang.
5. **`ST_IsValid` gagal saat mengedit berkas data** → jangan hapus `ST_MakeValid`; kalau geometri
   baru tetap tidak valid, validasi dulu dengan `SELECT ST_IsValid(ST_GeomFromText('…'))` sebelum
   dimasukkan.
6. **`geometry type (Polygon) does not match column type (MultiPolygon)`** → bungkus dengan
   `ST_Multi(...)` seperti berkas yang ada.
7. **`null value in column "id_kecamatan"`/pelanggaran FK** → kode PUM kecamatan di berkas desa
   tidak cocok dengan berkas kecamatan (biasanya karena salah satu berkas digenerate ulang).
   Periksa silang dulu, jangan tambal dengan mengubah kode di satu sisi saja.
8. **Menghapus kecamatan/desa gagal** → FK `ON DELETE RESTRICT` dari `desa` dan tabel laporan. Pakai
   soft delete.
9. **`migrate:fresh`** menjatuhkan semua tabel di schema `public` (schema `legacy_backup` tidak
   tersentuh), termasuk tabel laporan dan akun dev. Seeder wilayah tidak kehilangan data — semuanya
   ada di berkas — tapi data lain hilang. Jalankan hanya kalau memang mau bangun ulang.
10. **Koma setelah komentar `--`** → koma di ujung baris yang didahului `--` ikut terkomentari,
    sehingga `VALUES` kehilangan pemisah dan PostgreSQL melempar `syntax error near "ON"`. Tulis koma
    **sebelum** komentar, dan jangan beri koma pada baris VALUES terakhir.
11. **Wilayah tampil dobel setelah migrasi kode PUM** → baris lama ber-id UUID belum dirapikan.
    Jalankan `MasterDataDatabaseSeeder` (termasuk `MigrasiKeKodePumSeeder`), atau minta seeder itu
    langsung dengan `--class="Modules\MasterData\Database\Seeders\MigrasiKeKodePumSeeder"`.
12. **`422 The selected id desa is invalid`** → nilai `id_desa`/`id_kecamatan` yang dikirim bukan kode
    PUM yang ada di database. Contoh yang benar: `35.09.08.2004` (bukan UUID, bukan `3509082004`).
13. **`git status` bersih walau `docs/` terisi** → `/docs` ada di `.gitignore`. Dokumentasi di folder
    itu tidak ikut ter-commit.
