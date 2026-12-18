<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Membuat tabel-tabel master data SDS:
     * - role
     * - status_pengaduan (dengan kode alfanumerik final SP01 - SP04)
     * - tujuan_droping_air (dengan kode alfanumerik final TDA01 - TDA04)
     * - kecamatan (kode PUM VARCHAR(8))
     * - desa (kode PUM VARCHAR(13))
     * - embung_jember (SERIAL)
     * Serta fungsi trigger umum set_updated_at().
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Pastikan ekstensi PostGIS tersedia sebelum melanjutkan
        $postgisAvailable = DB::selectOne(
            "SELECT COUNT(*) as count FROM pg_available_extensions WHERE name = 'postgis'"
        );
        if (!$postgisAvailable || $postgisAvailable->count == 0) {
            throw new \RuntimeException(
                'PostGIS extension is not available on this PostgreSQL installation. ' .
                'Please install PostGIS before running this migration. ' .
                'See: https://postgis.net/windows_downloads/'
            );
        }

        DB::transaction(function (): void {
            // Ekstensi
            DB::statement('CREATE EXTENSION IF NOT EXISTS pgcrypto');
            DB::statement('CREATE EXTENSION IF NOT EXISTS postgis');

            // Fungsi trigger otomatis updated_at
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION public.set_updated_at()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql
SQL);

            // 1. Tabel Role
            DB::statement(<<<'SQL'
CREATE TABLE IF NOT EXISTS "role" (
    "id" VARCHAR(10) NOT NULL PRIMARY KEY,
    "nama_role" VARCHAR(16) NOT NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP
)
SQL);
            DB::unprepared('DROP TRIGGER IF EXISTS "trg_role_updated_at" ON "role"');
            DB::unprepared('CREATE TRIGGER "trg_role_updated_at" BEFORE UPDATE ON "role" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at()');
            DB::unprepared(<<<'SQL'
INSERT INTO "role" ("id", "nama_role") VALUES
    ('adm', 'Admin'),
    ('wrg', 'Warga'),
    ('ptg', 'Petugas Lapangan'),
    ('sadm', 'Super Admin')
ON CONFLICT ("id") DO NOTHING
SQL);

            // 2. Tabel Status Pengaduan (alfanumerik SP01 - SP04)
            DB::statement(<<<'SQL'
CREATE TABLE IF NOT EXISTS "status_pengaduan" (
    "id" VARCHAR(10) NOT NULL PRIMARY KEY,
    "status_pengaduan" VARCHAR(50) NOT NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP
)
SQL);
            DB::unprepared('DROP TRIGGER IF EXISTS "trg_status_pengaduan_updated_at" ON "status_pengaduan"');
            DB::unprepared('CREATE TRIGGER "trg_status_pengaduan_updated_at" BEFORE UPDATE ON "status_pengaduan" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at()');
            DB::unprepared(<<<'SQL'
INSERT INTO "status_pengaduan" ("id", "status_pengaduan") VALUES
    ('SP01', 'Menunggu'),
    ('SP02', 'Sedang Diproses'),
    ('SP03', 'Selesai'),
    ('SP04', 'Ditolak')
ON CONFLICT ("id") DO NOTHING
SQL);

            // 3. Tabel Tujuan Droping Air (alfanumerik TDA01 - TDA04)
            DB::statement(<<<'SQL'
CREATE TABLE IF NOT EXISTS "tujuan_droping_air" (
    "id" VARCHAR(10) NOT NULL PRIMARY KEY,
    "nama_tujuan" VARCHAR(50) NOT NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP
)
SQL);
            DB::unprepared('DROP TRIGGER IF EXISTS "trg_tujuan_droping_air_updated_at" ON "tujuan_droping_air"');
            DB::unprepared('CREATE TRIGGER "trg_tujuan_droping_air_updated_at" BEFORE UPDATE ON "tujuan_droping_air" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at()');
            DB::unprepared(<<<'SQL'
INSERT INTO "tujuan_droping_air" ("id", "nama_tujuan") VALUES
    ('TDA01', 'Kebutuhan Rumah Tangga'),
    ('TDA02', 'Kebun / Pertanian'),
    ('TDA03', 'Lainnya'),
    ('TDA04', 'Peternakan')
ON CONFLICT ("id") DO NOTHING
SQL);

            // 4. Tabel Kecamatan (kode PUM 8 karakter)
            DB::statement('DROP TABLE IF EXISTS "kecamatan" CASCADE');
            DB::statement(<<<'SQL'
CREATE TABLE "kecamatan" (
    "id" VARCHAR(8) NOT NULL PRIMARY KEY,
    "nama_kecamatan" VARCHAR(30) NOT NULL,
    "luas_wilayah_km2" DECIMAL(10,2) NULL,
    "lokasi" GEOMETRY(MultiPolygon,4326) NOT NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "kecamatan_lokasi_valid_check" CHECK (ST_IsValid("lokasi"))
)
SQL);
            DB::statement('CREATE INDEX IF NOT EXISTS "idx_kecamatan_lokasi" ON "kecamatan" USING GIST("lokasi")');
            DB::statement('CREATE INDEX IF NOT EXISTS "idx_kecamatan_deleted_at" ON "kecamatan"("deleted_at")');
            DB::unprepared('DROP TRIGGER IF EXISTS "trg_kecamatan_updated_at" ON "kecamatan"');
            DB::unprepared('CREATE TRIGGER "trg_kecamatan_updated_at" BEFORE UPDATE ON "kecamatan" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at()');

            // 5. Tabel Desa (kode PUM 13 karakter)
            DB::statement('DROP TABLE IF EXISTS "desa" CASCADE');
            DB::statement(<<<'SQL'
CREATE TABLE "desa" (
    "id" VARCHAR(13) NOT NULL PRIMARY KEY,
    "id_kecamatan" VARCHAR(8) NOT NULL,
    "nama_desa" VARCHAR(30) NOT NULL,
    "lokasi" GEOMETRY(MultiPolygon,4326) NOT NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "desa_id_kecamatan_foreign" FOREIGN KEY("id_kecamatan") REFERENCES "kecamatan"("id") ON DELETE RESTRICT,
    CONSTRAINT "desa_lokasi_valid_check" CHECK (ST_IsValid("lokasi"))
)
SQL);
            DB::statement('CREATE INDEX IF NOT EXISTS "idx_desa_lokasi" ON "desa" USING GIST("lokasi")');
            DB::statement('CREATE INDEX IF NOT EXISTS "idx_desa_id_kecamatan" ON "desa"("id_kecamatan")');
            DB::statement('CREATE INDEX IF NOT EXISTS "idx_desa_deleted_at" ON "desa"("deleted_at")');
            DB::unprepared('DROP TRIGGER IF EXISTS "trg_desa_updated_at" ON "desa"');
            DB::unprepared('CREATE TRIGGER "trg_desa_updated_at" BEFORE UPDATE ON "desa" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at()');

            // 6. Tabel Embung Jember
            DB::statement('DROP TABLE IF EXISTS "embung_jember" CASCADE');
            DB::statement(<<<'SQL'
CREATE TABLE "embung_jember" (
    "id_embung" SERIAL PRIMARY KEY,
    "nama_embung" VARCHAR(100) NOT NULL,
    "desa_kelurahan" VARCHAR(30) NOT NULL,
    "kecamatan" VARCHAR(30) NOT NULL,
    "latitude" DECIMAL(10,7) NOT NULL,
    "longitude" DECIMAL(10,7) NOT NULL,
    "luas_m2" DECIMAL(10,2) NULL,
    "fungsi_utama" VARCHAR(255) NULL,
    "kondisi_infrastruktur" VARCHAR(50) NULL,
    "lokasi" GEOMETRY(Point,4326) NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL
)
SQL);
            DB::statement('CREATE INDEX IF NOT EXISTS "idx_embung_jember_lokasi" ON "embung_jember" USING GIST("lokasi")');
            DB::statement('CREATE INDEX IF NOT EXISTS "idx_embung_jember_deleted_at" ON "embung_jember"("deleted_at")');
            DB::unprepared('DROP TRIGGER IF EXISTS "trg_embung_jember_updated_at" ON "embung_jember"');
            DB::unprepared('CREATE TRIGGER "trg_embung_jember_updated_at" BEFORE UPDATE ON "embung_jember" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at()');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP TABLE IF EXISTS "embung_jember" CASCADE');
        DB::statement('DROP TABLE IF EXISTS "desa" CASCADE');
        DB::statement('DROP TABLE IF EXISTS "kecamatan" CASCADE');
        DB::statement('DROP TABLE IF EXISTS "tujuan_droping_air" CASCADE');
        DB::statement('DROP TABLE IF EXISTS "status_pengaduan" CASCADE');
        DB::statement('DROP TABLE IF EXISTS "role" CASCADE');
        DB::unprepared('DROP FUNCTION IF EXISTS public.set_updated_at() CASCADE');
    }
};
