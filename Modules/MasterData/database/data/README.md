# Data wilayah Kabupaten Jember

Berkas di folder ini adalah bahan mentah untuk `KecamatanSeeder` dan `DesaSeeder`
(lihat `Modules/MasterData/database/seeders/`). Semuanya **hasil generate** —
jangan diedit manual.

| Berkas | Isi |
|---|---|
| `Batas Kecamatan Jember.geojson` | 31 batas wilayah kecamatan Kabupaten Jember (MultiPolygon EPSG:4326), disemai ke tabel `batas_kecamatan` |
| `kecamatan_jember.sql` | 31 kecamatan + poligon batasnya, satu pernyataan `INSERT ... ON CONFLICT ("id") DO UPDATE` |
| `desa_jember.sql` | 248 desa/kelurahan (22 kelurahan + 226 desa) + poligon batasnya, satu pernyataan `INSERT` |
| `desa_jember_raw.csv` | Daftar nama resmi Kemendagri/BPS, dipakai sebagai acuan ejaan saat pemetaan kode |

## Primary key = kode PUM

`id` kecamatan/desa bukan UUID, melainkan **kode PUM** dari berkas sumber ekspor BIG
(Pusat Pemetaan Batas Wilayah):

| Tabel | Kolom sumber | Bentuk `id` | Contoh |
|---|---|---|---|
| `kecamatan` | `kdcpum` | 8 karakter | `35.09.08` (Kecamatan Puger) |
| `desa` | `kdepum` | 13 karakter | `35.09.08.2004` (Desa Puger Kulon) |

`desa.id_kecamatan` memakai 8 karakter pertama `kdepum`, jadi relasinya selalu
mengikuti kode wilayah resmi dan tidak bergantung pada kecocokan nama.

Baris yang **tidak** punya kode PUM tetap bisa disemai: nilai `id` dan `id_kecamatan`
memakai `DEFAULT` kolom untuk `desa.id`, dan kode PUM kecamatan bila diketahui.

## Sumber asli

- `Batas Kecamatan Jember.geojson` ← Ekspor poligon batas kecamatan Kabupaten Jember (31 kecamatan),
  memuat properti `Kecamatan`, `Kabupaten`, `Provinsi` dan geometri `MultiPolygon` SRID 4326.
  Data disemai melalui `BatasKecamatanSeeder` dan migrasi `2026_11_04_000003_create_batas_kecamatan_table`
  ke tabel `batas_kecamatan`.
- `kecamatan_jember.sql` ← `Modules/MasterData/database/seeders/sql/Kecamatan_Jember_SQL.sql`
  (ekspor QGIS; kolom `nama`, `kdcpum`, `wadmkc`, `wadmkk`, `provinsi`).
- `desa_jember.sql` ← `Kelurahan_Desa_Jember_Fix.sql` (ekspor QGIS yang sama; kolom
  `nama`, `kdepum`, `kdcpum`, `wadmkc`, `wadmkk`). **Berkas ini tidak ada di repo**,
  jadi regenerasi penuh butuh berkas sumber dari pengelola data. Sebelum dipetakan,
  baris difilter `wadmkk = 'Jember'` dan diringkas ke 2D (`ST_Force2D`) karena kolom
  `desa.lokasi` hanya menerima `GEOMETRY(MultiPolygon,4326)`.

## Kalau berkas ini harus diubah

1. Pastikan kode PUM ada di berkas sumber. Kalau tidak, `id` akan jadi UUID acak dan
   penyemaian ulang menggandakan baris.
2. Kalau `kecamatan_jember.sql` berubah, `desa_jember.sql` **wajib** ikut berubah —
   248 nilai `id_kecamatan` di dalamnya mengacu ke daftar kode PUM kecamatan.
3. Koma penulis `VALUES` harus **sebelum** komentar `--` dan tidak boleh ada pada baris
   terakhir; koma setelah `--` ikut terkomentari dan PostgreSQL melempar
   `syntax error near "ON"`.



Harapannya: `kecamatan=31`, `desa=248`, `desa_tanpa_kecamatan=0`.
Angka terakhir itu baris tanpa induk (orphan): desa yang `id_kecamatan`-nya tidak punya
pasangan di tabel `kecamatan`. Seeder mencetak cakupan kode
PUM-nya sendiri, mis. `Kecamatan Jember: 31 baris tersedia, 31 memakai kode PUM (kdcpum).`

Aturan pola kode PUM ada di `Modules/MasterData/app/Support/KodePum.php`
