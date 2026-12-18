<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Membuat seluruh tabel transaksi operasional SDS:
     * - laporan_kekeringan (12 char)
     * - laporan_droping_air (12 char)
     * - laporan_geolistrik (12 char)
     * - survei_lapangan (12 char)
     * - survei_geolistrik (12 char)
     * - titik_mata_air (12 char)
     * - feedback_laporan (12 char)
     * - feedback_droping_air (12 char)
     * - feedback_geolistrik (12 char)
     * - log_aktivitas_admin (17 char)
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::transaction(function (): void {
            DB::unprepared(<<<'SQL'
-- 1. TABEL LAPORAN KEKERINGAN
CREATE TABLE IF NOT EXISTS "laporan_kekeringan" (
    "id" VARCHAR(12) NOT NULL PRIMARY KEY,
    "id_user" VARCHAR(13) NULL,
    "id_desa" VARCHAR(13) NOT NULL,
    "nama_pelapor" VARCHAR(100) NULL,
    "kontak_pelapor" VARCHAR(13) NULL,
    "deskripsi" TEXT NOT NULL,
    "alamat_lokasi" TEXT NOT NULL,
    "lokasi" GEOMETRY(Point,4326) NOT NULL,
    "status_berdasarkan_survei" VARCHAR(20) NULL CHECK ("status_berdasarkan_survei" IN ('valid', 'tidak_valid')),
    "foto" VARCHAR(100)[] NOT NULL CHECK (cardinality("foto") >= 1),
    "tanggal_pelaporan" DATE NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "laporan_kekeringan_id_user_foreign" FOREIGN KEY("id_user") REFERENCES "users"("id") ON DELETE SET NULL,
    CONSTRAINT "laporan_kekeringan_id_desa_foreign" FOREIGN KEY("id_desa") REFERENCES "desa"("id") ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS "idx_laporan_kekeringan_lokasi" ON "laporan_kekeringan" USING GIST("lokasi");
CREATE INDEX IF NOT EXISTS "idx_laporan_kekeringan_id_user" ON "laporan_kekeringan"("id_user");
CREATE INDEX IF NOT EXISTS "idx_laporan_kekeringan_id_desa" ON "laporan_kekeringan"("id_desa");
CREATE INDEX IF NOT EXISTS "idx_laporan_kekeringan_status_survei" ON "laporan_kekeringan"("status_berdasarkan_survei") WHERE "deleted_at" IS NULL;
CREATE INDEX IF NOT EXISTS "idx_laporan_kekeringan_created_at_active" ON "laporan_kekeringan"("created_at" DESC) WHERE "deleted_at" IS NULL;
CREATE INDEX IF NOT EXISTS "idx_laporan_kekeringan_deleted_at" ON "laporan_kekeringan"("deleted_at");

DROP TRIGGER IF EXISTS "trg_laporan_kekeringan_updated_at" ON "laporan_kekeringan";
CREATE TRIGGER "trg_laporan_kekeringan_updated_at" BEFORE UPDATE ON "laporan_kekeringan" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

-- 2. TABEL LAPORAN DROPING AIR
CREATE TABLE IF NOT EXISTS "laporan_droping_air" (
    "id" VARCHAR(12) NOT NULL PRIMARY KEY,
    "id_user" VARCHAR(13) NOT NULL,
    "id_desa" VARCHAR(13) NOT NULL,
    "id_status_pengaduan" VARCHAR(10) NOT NULL,
    "id_tujuan_droping" VARCHAR(10) NOT NULL,
    "deskripsi" TEXT NOT NULL,
    "alamat_lokasi" VARCHAR(255) NOT NULL,
    "lokasi" GEOMETRY(Point,4326) NOT NULL,
    "volume_air" DECIMAL(10,2) NOT NULL,
    "foto" VARCHAR(100)[] NOT NULL CHECK (cardinality("foto") >= 1),
    "tanggal_pelaporan" DATE NULL,
    "waktu_ubah_status" TIMESTAMPTZ NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "laporan_droping_air_id_user_foreign" FOREIGN KEY("id_user") REFERENCES "users"("id") ON DELETE RESTRICT,
    CONSTRAINT "laporan_droping_air_id_desa_foreign" FOREIGN KEY("id_desa") REFERENCES "desa"("id") ON DELETE RESTRICT,
    CONSTRAINT "laporan_droping_air_id_status_pengaduan_foreign" FOREIGN KEY("id_status_pengaduan") REFERENCES "status_pengaduan"("id") ON DELETE RESTRICT,
    CONSTRAINT "laporan_droping_air_id_tujuan_droping_foreign" FOREIGN KEY("id_tujuan_droping") REFERENCES "tujuan_droping_air"("id") ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS "idx_laporan_droping_air_lokasi" ON "laporan_droping_air" USING GIST("lokasi");
CREATE INDEX IF NOT EXISTS "idx_laporan_droping_air_id_user" ON "laporan_droping_air"("id_user");
CREATE INDEX IF NOT EXISTS "idx_laporan_droping_air_id_desa" ON "laporan_droping_air"("id_desa");
CREATE INDEX IF NOT EXISTS "idx_laporan_droping_air_id_status" ON "laporan_droping_air"("id_status_pengaduan");
CREATE INDEX IF NOT EXISTS "idx_laporan_droping_air_id_tujuan" ON "laporan_droping_air"("id_tujuan_droping");
CREATE INDEX IF NOT EXISTS "idx_laporan_droping_air_created_at_active" ON "laporan_droping_air"("created_at" DESC) WHERE "deleted_at" IS NULL;
CREATE INDEX IF NOT EXISTS "idx_laporan_droping_air_rekap" ON "laporan_droping_air"("deleted_at", "id_status_pengaduan", "id_tujuan_droping");
CREATE INDEX IF NOT EXISTS "idx_laporan_droping_air_deleted_at" ON "laporan_droping_air"("deleted_at");

DROP TRIGGER IF EXISTS "trg_laporan_droping_air_updated_at" ON "laporan_droping_air";
CREATE TRIGGER "trg_laporan_droping_air_updated_at" BEFORE UPDATE ON "laporan_droping_air" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

-- 3. TABEL LAPORAN GEOLISTRIK
CREATE TABLE IF NOT EXISTS "laporan_geolistrik" (
    "id" VARCHAR(12) NOT NULL PRIMARY KEY,
    "id_user" VARCHAR(13) NOT NULL,
    "id_desa" VARCHAR(13) NOT NULL,
    "deskripsi" TEXT NOT NULL,
    "alamat_lokasi" VARCHAR(255) NOT NULL,
    "lokasi" GEOMETRY(Point,4326) NOT NULL,
    "foto" VARCHAR(100)[] NOT NULL CHECK (cardinality("foto") >= 1),
    "tanggal_pelaporan" DATE NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "laporan_geolistrik_id_user_foreign" FOREIGN KEY("id_user") REFERENCES "users"("id") ON DELETE RESTRICT,
    CONSTRAINT "laporan_geolistrik_id_desa_foreign" FOREIGN KEY("id_desa") REFERENCES "desa"("id") ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS "idx_laporan_geolistrik_lokasi" ON "laporan_geolistrik" USING GIST("lokasi");
CREATE INDEX IF NOT EXISTS "idx_laporan_geolistrik_id_user" ON "laporan_geolistrik"("id_user");
CREATE INDEX IF NOT EXISTS "idx_laporan_geolistrik_id_desa" ON "laporan_geolistrik"("id_desa");
CREATE INDEX IF NOT EXISTS "idx_laporan_geolistrik_created_at_active" ON "laporan_geolistrik"("created_at" DESC) WHERE "deleted_at" IS NULL;
CREATE INDEX IF NOT EXISTS "idx_laporan_geolistrik_deleted_at" ON "laporan_geolistrik"("deleted_at");

DROP TRIGGER IF EXISTS "trg_laporan_geolistrik_updated_at" ON "laporan_geolistrik";
CREATE TRIGGER "trg_laporan_geolistrik_updated_at" BEFORE UPDATE ON "laporan_geolistrik" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

-- 4. TABEL SURVEI LAPANGAN (KEKERINGAN)
CREATE TABLE IF NOT EXISTS "survei_lapangan" (
    "id" VARCHAR(12) NOT NULL PRIMARY KEY,
    "id_laporan" VARCHAR(12) NOT NULL,
    "id_petugas" VARCHAR(13) NOT NULL,
    "tanggal_survei" DATE NOT NULL,
    "kondisi_kekeringan" VARCHAR(100) NOT NULL,
    "hasil_survei" TEXT NOT NULL,
    "rekomendasi" TEXT NULL,
    "dokumentasi" VARCHAR(150) NOT NULL,
    "lokasi" GEOMETRY(Point,4326) NOT NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "survei_lapangan_id_laporan_foreign" FOREIGN KEY("id_laporan") REFERENCES "laporan_kekeringan"("id") ON DELETE CASCADE,
    CONSTRAINT "survei_lapangan_id_petugas_foreign" FOREIGN KEY("id_petugas") REFERENCES "users"("id") ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS "idx_survei_lapangan_lokasi" ON "survei_lapangan" USING GIST("lokasi");
CREATE INDEX IF NOT EXISTS "idx_survei_lapangan_id_laporan" ON "survei_lapangan"("id_laporan");
CREATE INDEX IF NOT EXISTS "idx_survei_lapangan_id_petugas" ON "survei_lapangan"("id_petugas");
CREATE INDEX IF NOT EXISTS "idx_survei_lapangan_created_at_active" ON "survei_lapangan"("created_at" DESC) WHERE "deleted_at" IS NULL;
CREATE INDEX IF NOT EXISTS "idx_survei_lapangan_deleted_at" ON "survei_lapangan"("deleted_at");

DROP TRIGGER IF EXISTS "trg_survei_lapangan_updated_at" ON "survei_lapangan";
CREATE TRIGGER "trg_survei_lapangan_updated_at" BEFORE UPDATE ON "survei_lapangan" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

-- 5. TABEL SURVEI GEOLISTRIK
CREATE TABLE IF NOT EXISTS "survei_geolistrik" (
    "id" VARCHAR(12) NOT NULL PRIMARY KEY,
    "id_laporan_geolistrik" VARCHAR(12) NOT NULL,
    "id_petugas" VARCHAR(13) NOT NULL,
    "tanggal_survei" DATE NOT NULL,
    "catatan_hasil" TEXT NULL,
    "dokumentasi" VARCHAR(150) NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "survei_geolistrik_id_laporan_geolistrik_foreign" FOREIGN KEY("id_laporan_geolistrik") REFERENCES "laporan_geolistrik"("id") ON DELETE CASCADE,
    CONSTRAINT "survei_geolistrik_id_petugas_foreign" FOREIGN KEY("id_petugas") REFERENCES "users"("id") ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS "idx_survei_geolistrik_id_laporan" ON "survei_geolistrik"("id_laporan_geolistrik");
CREATE INDEX IF NOT EXISTS "idx_survei_geolistrik_id_petugas" ON "survei_geolistrik"("id_petugas");
CREATE INDEX IF NOT EXISTS "idx_survei_geolistrik_created_at_active" ON "survei_geolistrik"("created_at" DESC) WHERE "deleted_at" IS NULL;
CREATE INDEX IF NOT EXISTS "idx_survei_geolistrik_deleted_at" ON "survei_geolistrik"("deleted_at");

DROP TRIGGER IF EXISTS "trg_survei_geolistrik_updated_at" ON "survei_geolistrik";
CREATE TRIGGER "trg_survei_geolistrik_updated_at" BEFORE UPDATE ON "survei_geolistrik" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

-- 6. TABEL TITIK MATA AIR
CREATE TABLE IF NOT EXISTS "titik_mata_air" (
    "id" VARCHAR(12) NOT NULL PRIMARY KEY,
    "id_survei_geolistrik" VARCHAR(12) NOT NULL,
    "lokasi" GEOMETRY(Point,4326) NOT NULL,
    "foto_scan" VARCHAR(150) NOT NULL,
    "keterangan" TEXT NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "titik_mata_air_id_survei_geolistrik_foreign" FOREIGN KEY("id_survei_geolistrik") REFERENCES "survei_geolistrik"("id") ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS "idx_titik_mata_air_lokasi" ON "titik_mata_air" USING GIST("lokasi");
CREATE INDEX IF NOT EXISTS "idx_titik_mata_air_id_survei" ON "titik_mata_air"("id_survei_geolistrik");
CREATE INDEX IF NOT EXISTS "idx_titik_mata_air_created_at_active" ON "titik_mata_air"("created_at" DESC) WHERE "deleted_at" IS NULL;
CREATE INDEX IF NOT EXISTS "idx_titik_mata_air_deleted_at" ON "titik_mata_air"("deleted_at");

DROP TRIGGER IF EXISTS "trg_titik_mata_air_updated_at" ON "titik_mata_air";
CREATE TRIGGER "trg_titik_mata_air_updated_at" BEFORE UPDATE ON "titik_mata_air" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

-- 7. TABEL FEEDBACK LAPORAN KEKERINGAN
CREATE TABLE IF NOT EXISTS "feedback_laporan" (
    "id" VARCHAR(12) NOT NULL PRIMARY KEY,
    "id_laporan" VARCHAR(12) NOT NULL,
    "id_validator" VARCHAR(13) NOT NULL,
    "tahap_feedback" VARCHAR(20) NOT NULL DEFAULT 'screening_awal' CHECK ("tahap_feedback" IN ('screening_awal', 'keputusan_akhir')),
    "jenis_feedback" VARCHAR(10) NOT NULL,
    "pesan_feedback" TEXT NOT NULL,
    "lampiran" JSONB NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "feedback_laporan_id_laporan_foreign" FOREIGN KEY("id_laporan") REFERENCES "laporan_kekeringan"("id") ON DELETE CASCADE,
    CONSTRAINT "feedback_laporan_id_validator_foreign" FOREIGN KEY("id_validator") REFERENCES "users"("id") ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS "idx_feedback_laporan_id_laporan" ON "feedback_laporan"("id_laporan");
CREATE INDEX IF NOT EXISTS "idx_feedback_laporan_id_validator" ON "feedback_laporan"("id_validator");
CREATE INDEX IF NOT EXISTS "idx_feedback_laporan_deleted_at" ON "feedback_laporan"("deleted_at");

DROP TRIGGER IF EXISTS "trg_feedback_laporan_updated_at" ON "feedback_laporan";
CREATE TRIGGER "trg_feedback_laporan_updated_at" BEFORE UPDATE ON "feedback_laporan" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

-- 8. TABEL FEEDBACK DROPING AIR
CREATE TABLE IF NOT EXISTS "feedback_droping_air" (
    "id" VARCHAR(12) NOT NULL PRIMARY KEY,
    "id_laporan_droping" VARCHAR(12) NOT NULL,
    "id_validator" VARCHAR(13) NOT NULL,
    "jenis_feedback" VARCHAR(10) NOT NULL,
    "pesan_feedback" TEXT NOT NULL,
    "volume_air" DECIMAL(10,2) NULL,
    "lampiran" JSONB NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "feedback_droping_air_id_laporan_droping_foreign" FOREIGN KEY("id_laporan_droping") REFERENCES "laporan_droping_air"("id") ON DELETE CASCADE,
    CONSTRAINT "feedback_droping_air_id_validator_foreign" FOREIGN KEY("id_validator") REFERENCES "users"("id") ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS "idx_feedback_droping_air_id_laporan" ON "feedback_droping_air"("id_laporan_droping");
CREATE INDEX IF NOT EXISTS "idx_feedback_droping_air_id_validator" ON "feedback_droping_air"("id_validator");
CREATE INDEX IF NOT EXISTS "idx_feedback_droping_air_latest_acc" ON "feedback_droping_air"("id_laporan_droping", "deleted_at", "jenis_feedback", "created_at" DESC);
CREATE INDEX IF NOT EXISTS "idx_feedback_droping_air_deleted_at" ON "feedback_droping_air"("deleted_at");

DROP TRIGGER IF EXISTS "trg_feedback_droping_air_updated_at" ON "feedback_droping_air";
CREATE TRIGGER "trg_feedback_droping_air_updated_at" BEFORE UPDATE ON "feedback_droping_air" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

-- 9. TABEL FEEDBACK GEOLISTRIK
CREATE TABLE IF NOT EXISTS "feedback_geolistrik" (
    "id" VARCHAR(12) NOT NULL PRIMARY KEY,
    "id_laporan_geolistrik" VARCHAR(12) NOT NULL,
    "id_validator" VARCHAR(13) NOT NULL,
    "jenis_feedback" VARCHAR(10) NOT NULL,
    "pesan_feedback" TEXT NOT NULL,
    "lampiran" JSONB NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "feedback_geolistrik_id_laporan_geolistrik_foreign" FOREIGN KEY("id_laporan_geolistrik") REFERENCES "laporan_geolistrik"("id") ON DELETE CASCADE,
    CONSTRAINT "feedback_geolistrik_id_validator_foreign" FOREIGN KEY("id_validator") REFERENCES "users"("id") ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS "idx_feedback_geolistrik_id_laporan" ON "feedback_geolistrik"("id_laporan_geolistrik");
CREATE INDEX IF NOT EXISTS "idx_feedback_geolistrik_id_validator" ON "feedback_geolistrik"("id_validator");
CREATE INDEX IF NOT EXISTS "idx_feedback_geolistrik_deleted_at" ON "feedback_geolistrik"("deleted_at");

DROP TRIGGER IF EXISTS "trg_feedback_geolistrik_updated_at" ON "feedback_geolistrik";
CREATE TRIGGER "trg_feedback_geolistrik_updated_at" BEFORE UPDATE ON "feedback_geolistrik" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

-- 10. TABEL LOG AKTIVITAS ADMIN
CREATE TABLE IF NOT EXISTS "log_aktivitas_admin" (
    "id" VARCHAR(17) NOT NULL PRIMARY KEY,
    "id_admin" VARCHAR(13) NOT NULL,
    "target_id_user" VARCHAR(13) NULL,
    "aksi" VARCHAR(50) NOT NULL,
    "detail" TEXT NULL,
    "ip_address" VARCHAR(45) NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "log_aktivitas_admin_id_admin_foreign" FOREIGN KEY("id_admin") REFERENCES "users"("id") ON DELETE RESTRICT,
    CONSTRAINT "log_aktivitas_admin_target_id_user_foreign" FOREIGN KEY("target_id_user") REFERENCES "users"("id") ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS "idx_log_aktivitas_admin_id_admin" ON "log_aktivitas_admin"("id_admin");
CREATE INDEX IF NOT EXISTS "idx_log_aktivitas_admin_target_user" ON "log_aktivitas_admin"("target_id_user");
CREATE INDEX IF NOT EXISTS "idx_log_aktivitas_admin_created_at" ON "log_aktivitas_admin"("created_at");
CREATE INDEX IF NOT EXISTS "idx_log_aktivitas_admin_deleted_at" ON "log_aktivitas_admin"("deleted_at");

DROP TRIGGER IF EXISTS "trg_log_aktivitas_admin_updated_at" ON "log_aktivitas_admin";
CREATE TRIGGER "trg_log_aktivitas_admin_updated_at" BEFORE UPDATE ON "log_aktivitas_admin" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

-- 11. TABEL PIVOT TIM PETUGAS LAPORAN (Kekeringan, Droping Air, Geolistrik)
CREATE TABLE IF NOT EXISTS "laporan_kekeringan_petugas" (
    "id_laporan" VARCHAR(12) NOT NULL,
    "id_petugas" VARCHAR(13) NOT NULL,
    "ditugaskan_oleh" VARCHAR(13) NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY ("id_laporan", "id_petugas"),
    CONSTRAINT "fk_lkp_laporan" FOREIGN KEY ("id_laporan") REFERENCES "laporan_kekeringan"("id") ON DELETE CASCADE,
    CONSTRAINT "fk_lkp_petugas" FOREIGN KEY ("id_petugas") REFERENCES "users"("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_lkp_penugas" FOREIGN KEY ("ditugaskan_oleh") REFERENCES "users"("id") ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS "idx_lkp_id_petugas_id_laporan" ON "laporan_kekeringan_petugas"("id_petugas", "id_laporan");
DROP TRIGGER IF EXISTS "trg_laporan_kekeringan_petugas_updated_at" ON "laporan_kekeringan_petugas";
CREATE TRIGGER "trg_laporan_kekeringan_petugas_updated_at" BEFORE UPDATE ON "laporan_kekeringan_petugas" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

CREATE TABLE IF NOT EXISTS "laporan_droping_air_petugas" (
    "id_laporan" VARCHAR(12) NOT NULL,
    "id_petugas" VARCHAR(13) NOT NULL,
    "ditugaskan_oleh" VARCHAR(13) NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY ("id_laporan", "id_petugas"),
    CONSTRAINT "fk_ldap_laporan" FOREIGN KEY ("id_laporan") REFERENCES "laporan_droping_air"("id") ON DELETE CASCADE,
    CONSTRAINT "fk_ldap_petugas" FOREIGN KEY ("id_petugas") REFERENCES "users"("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_ldap_penugas" FOREIGN KEY ("ditugaskan_oleh") REFERENCES "users"("id") ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS "idx_ldap_id_petugas_id_laporan" ON "laporan_droping_air_petugas"("id_petugas", "id_laporan");
DROP TRIGGER IF EXISTS "trg_laporan_droping_air_petugas_updated_at" ON "laporan_droping_air_petugas";
CREATE TRIGGER "trg_laporan_droping_air_petugas_updated_at" BEFORE UPDATE ON "laporan_droping_air_petugas" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

CREATE TABLE IF NOT EXISTS "laporan_geolistrik_petugas" (
    "id_laporan" VARCHAR(12) NOT NULL,
    "id_petugas" VARCHAR(13) NOT NULL,
    "ditugaskan_oleh" VARCHAR(13) NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY ("id_laporan", "id_petugas"),
    CONSTRAINT "fk_lgp_laporan" FOREIGN KEY ("id_laporan") REFERENCES "laporan_geolistrik"("id") ON DELETE CASCADE,
    CONSTRAINT "fk_lgp_petugas" FOREIGN KEY ("id_petugas") REFERENCES "users"("id") ON DELETE RESTRICT,
    CONSTRAINT "fk_lgp_penugas" FOREIGN KEY ("ditugaskan_oleh") REFERENCES "users"("id") ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS "idx_lgp_id_petugas_id_laporan" ON "laporan_geolistrik_petugas"("id_petugas", "id_laporan");
DROP TRIGGER IF EXISTS "trg_laporan_geolistrik_petugas_updated_at" ON "laporan_geolistrik_petugas";
CREATE TRIGGER "trg_laporan_geolistrik_petugas_updated_at" BEFORE UPDATE ON "laporan_geolistrik_petugas" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();
SQL);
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

        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS "laporan_geolistrik_petugas" CASCADE;
DROP TABLE IF EXISTS "laporan_droping_air_petugas" CASCADE;
DROP TABLE IF EXISTS "laporan_kekeringan_petugas" CASCADE;
DROP TABLE IF EXISTS "log_aktivitas_admin" CASCADE;
DROP TABLE IF EXISTS "feedback_geolistrik" CASCADE;
DROP TABLE IF EXISTS "feedback_droping_air" CASCADE;
DROP TABLE IF EXISTS "feedback_laporan" CASCADE;
DROP TABLE IF EXISTS "titik_mata_air" CASCADE;
DROP TABLE IF EXISTS "survei_geolistrik" CASCADE;
DROP TABLE IF EXISTS "survei_lapangan" CASCADE;
DROP TABLE IF EXISTS "laporan_geolistrik" CASCADE;
DROP TABLE IF EXISTS "laporan_droping_air" CASCADE;
DROP TABLE IF EXISTS "laporan_kekeringan" CASCADE;
SQL);
    }
};
