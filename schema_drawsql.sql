-- ============================================================
-- DDL Schema Export untuk DrawSQL / dbdiagram.io
-- (Semua kolom Primary Key otomatis ditempatkan di baris pertama)
-- Generated at: 2026-11-05 05:27:11
-- Total Tables: 22
-- ============================================================

CREATE TABLE "cache" (
    "key" VARCHAR(255) NOT NULL,
    "value" TEXT NOT NULL,
    "expiration" INTEGER NOT NULL,
    PRIMARY KEY ("key")
);

CREATE TABLE "cache_locks" (
    "key" VARCHAR(255) NOT NULL,
    "owner" VARCHAR(255) NOT NULL,
    "expiration" INTEGER NOT NULL,
    PRIMARY KEY ("key")
);

CREATE TABLE "desa" (
    "id" VARCHAR(13) NOT NULL,
    "id_kecamatan" VARCHAR(8) NOT NULL,
    "nama_desa" VARCHAR(30) NOT NULL,
    "lokasi" GEOMETRY NOT NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    "deleted_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "embung_jember" (
    "id_embung" SERIAL NOT NULL,
    "nama_embung" VARCHAR(100) NOT NULL,
    "desa_kelurahan" VARCHAR(30) NOT NULL,
    "kecamatan" VARCHAR(30) NOT NULL,
    "latitude" DECIMAL(10,7) NOT NULL,
    "longitude" DECIMAL(10,7) NOT NULL,
    "luas_m2" DECIMAL(10,2) NULL,
    "fungsi_utama" VARCHAR(255) NULL,
    "kondisi_infrastruktur" VARCHAR(50) NULL,
    "lokasi" GEOMETRY NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    "deleted_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id_embung")
);

CREATE TABLE "feedback_droping_air" (
    "id" VARCHAR(12) NOT NULL,
    "id_laporan_droping" VARCHAR(12) NOT NULL,
    "id_validator" VARCHAR(13) NOT NULL,
    "jenis_feedback" VARCHAR(10) NOT NULL,
    "pesan_feedback" TEXT NOT NULL,
    "volume_air" DECIMAL(10,2) NULL,
    "lampiran" JSONB NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    "deleted_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "feedback_geolistrik" (
    "id" VARCHAR(12) NOT NULL,
    "id_laporan_geolistrik" VARCHAR(12) NOT NULL,
    "id_validator" VARCHAR(13) NOT NULL,
    "jenis_feedback" VARCHAR(10) NOT NULL,
    "pesan_feedback" TEXT NOT NULL,
    "lampiran" JSONB NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    "deleted_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "feedback_laporan" (
    "id" VARCHAR(12) NOT NULL,
    "id_laporan" VARCHAR(12) NOT NULL,
    "id_validator" VARCHAR(13) NOT NULL,
    "tahap_feedback" VARCHAR(20) NOT NULL DEFAULT 'screening_awal',
    "jenis_feedback" VARCHAR(10) NOT NULL,
    "pesan_feedback" TEXT NOT NULL,
    "lampiran" JSONB NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    "deleted_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "kecamatan" (
    "id" VARCHAR(8) NOT NULL,
    "nama_kecamatan" VARCHAR(30) NOT NULL,
    "luas_wilayah_km2" DECIMAL(10,2) NULL,
    "lokasi" GEOMETRY NOT NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    "deleted_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "laporan_droping_air" (
    "id" VARCHAR(12) NOT NULL,
    "id_user" VARCHAR(13) NOT NULL,
    "id_desa" VARCHAR(13) NOT NULL,
    "id_status_pengaduan" VARCHAR(10) NOT NULL,
    "id_tujuan_droping" VARCHAR(10) NOT NULL,
    "deskripsi" TEXT NOT NULL,
    "alamat_lokasi" VARCHAR(255) NOT NULL,
    "lokasi" GEOMETRY NOT NULL,
    "volume_air" DECIMAL(10,2) NOT NULL,
    "foto" VARCHAR(100)[] NULL,
    "tanggal_pelaporan" DATE NULL,
    "waktu_ubah_status" TIMESTAMP WITH TIME ZONE NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    "deleted_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "laporan_geolistrik" (
    "id" VARCHAR(12) NOT NULL,
    "id_user" VARCHAR(13) NOT NULL,
    "id_desa" VARCHAR(13) NOT NULL,
    "deskripsi" TEXT NOT NULL,
    "alamat_lokasi" VARCHAR(255) NOT NULL,
    "lokasi" GEOMETRY NOT NULL,
    "foto" VARCHAR(100)[] NULL,
    "tanggal_pelaporan" DATE NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    "deleted_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "laporan_kekeringan" (
    "id" VARCHAR(12) NOT NULL,
    "id_user" VARCHAR(13) NULL,
    "id_desa" VARCHAR(13) NOT NULL,
    "nama_pelapor" VARCHAR(100) NULL,
    "kontak_pelapor" VARCHAR(13) NULL,
    "deskripsi" TEXT NOT NULL,
    "alamat_lokasi" TEXT NOT NULL,
    "lokasi" GEOMETRY NOT NULL,
    "status_berdasarkan_survei" VARCHAR(20) NULL,
    "foto" VARCHAR(100)[] NULL,
    "tanggal_pelaporan" DATE NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    "deleted_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "log_aktivitas_admin" (
    "id" VARCHAR(17) NOT NULL,
    "id_admin" VARCHAR(13) NOT NULL,
    "target_id_user" VARCHAR(13) NULL,
    "aksi" VARCHAR(50) NOT NULL,
    "detail" TEXT NULL,
    "ip_address" VARCHAR(45) NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    "deleted_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "migrations" (
    "id" SERIAL NOT NULL,
    "migration" VARCHAR(255) NOT NULL,
    "batch" INTEGER NOT NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "password_reset_tokens" (
    "email" VARCHAR(64) NOT NULL,
    "token" VARCHAR(255) NOT NULL,
    "created_at" TIMESTAMP WITHOUT TIME ZONE NULL,
    PRIMARY KEY ("email")
);

CREATE TABLE "role" (
    "id" VARCHAR(10) NOT NULL,
    "nama_role" VARCHAR(16) NOT NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "status_pengaduan" (
    "id" VARCHAR(10) NOT NULL,
    "status_pengaduan" VARCHAR(50) NOT NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "survei_geolistrik" (
    "id" VARCHAR(12) NOT NULL,
    "id_laporan_geolistrik" VARCHAR(12) NOT NULL,
    "id_petugas" VARCHAR(13) NOT NULL,
    "tanggal_survei" DATE NOT NULL,
    "catatan_hasil" TEXT NULL,
    "dokumentasi" VARCHAR(150) NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    "deleted_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "survei_lapangan" (
    "id" VARCHAR(12) NOT NULL,
    "id_laporan" VARCHAR(12) NOT NULL,
    "id_petugas" VARCHAR(13) NOT NULL,
    "tanggal_survei" DATE NOT NULL,
    "kondisi_kekeringan" VARCHAR(100) NOT NULL,
    "hasil_survei" TEXT NOT NULL,
    "rekomendasi" TEXT NULL,
    "dokumentasi" VARCHAR(150) NOT NULL,
    "lokasi" GEOMETRY NOT NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    "deleted_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "titik_mata_air" (
    "id" VARCHAR(12) NOT NULL,
    "id_survei_geolistrik" VARCHAR(12) NOT NULL,
    "lokasi" GEOMETRY NOT NULL,
    "foto_scan" VARCHAR(150) NOT NULL,
    "keterangan" TEXT NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    "deleted_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "tujuan_droping_air" (
    "id" VARCHAR(10) NOT NULL,
    "nama_tujuan" VARCHAR(50) NOT NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE "users" (
    "id" VARCHAR(13) NOT NULL,
    "id_role" VARCHAR(10) NOT NULL,
    "id_desa" VARCHAR(13) NULL,
    "nik" VARCHAR(16) NOT NULL,
    "email" VARCHAR(64) NOT NULL,
    "nama_panjang" VARCHAR(100) NOT NULL,
    "password" VARCHAR(100) NOT NULL,
    "alamat" TEXT NOT NULL,
    "no_hp" VARCHAR(13) NOT NULL,
    "is_active" BOOLEAN NOT NULL,
    "lokasi" GEOMETRY NULL,
    "remember_token" VARCHAR(100) NULL,
    "email_verified_at" TIMESTAMP WITH TIME ZONE NULL,
    "created_at" TIMESTAMP WITH TIME ZONE NULL,
    "updated_at" TIMESTAMP WITH TIME ZONE NULL,
    "deleted_at" TIMESTAMP WITH TIME ZONE NULL,
    PRIMARY KEY ("id")
);

-- ============================================================
-- FOREIGN KEY CONSTRAINTS (RELASI ANTAR TABEL)
-- ============================================================

ALTER TABLE "desa" ADD CONSTRAINT "desa_id_kecamatan_foreign" FOREIGN KEY ("id_kecamatan") REFERENCES "kecamatan" ("id");
ALTER TABLE "feedback_droping_air" ADD CONSTRAINT "feedback_droping_air_id_laporan_droping_foreign" FOREIGN KEY ("id_laporan_droping") REFERENCES "laporan_droping_air" ("id");
ALTER TABLE "feedback_droping_air" ADD CONSTRAINT "feedback_droping_air_id_validator_foreign" FOREIGN KEY ("id_validator") REFERENCES "users" ("id");
ALTER TABLE "feedback_geolistrik" ADD CONSTRAINT "feedback_geolistrik_id_laporan_geolistrik_foreign" FOREIGN KEY ("id_laporan_geolistrik") REFERENCES "laporan_geolistrik" ("id");
ALTER TABLE "feedback_geolistrik" ADD CONSTRAINT "feedback_geolistrik_id_validator_foreign" FOREIGN KEY ("id_validator") REFERENCES "users" ("id");
ALTER TABLE "feedback_laporan" ADD CONSTRAINT "feedback_laporan_id_laporan_foreign" FOREIGN KEY ("id_laporan") REFERENCES "laporan_kekeringan" ("id");
ALTER TABLE "feedback_laporan" ADD CONSTRAINT "feedback_laporan_id_validator_foreign" FOREIGN KEY ("id_validator") REFERENCES "users" ("id");
ALTER TABLE "laporan_droping_air" ADD CONSTRAINT "laporan_droping_air_id_desa_foreign" FOREIGN KEY ("id_desa") REFERENCES "desa" ("id");
ALTER TABLE "laporan_droping_air" ADD CONSTRAINT "laporan_droping_air_id_status_pengaduan_foreign" FOREIGN KEY ("id_status_pengaduan") REFERENCES "status_pengaduan" ("id");
ALTER TABLE "laporan_droping_air" ADD CONSTRAINT "laporan_droping_air_id_tujuan_droping_foreign" FOREIGN KEY ("id_tujuan_droping") REFERENCES "tujuan_droping_air" ("id");
ALTER TABLE "laporan_droping_air" ADD CONSTRAINT "laporan_droping_air_id_user_foreign" FOREIGN KEY ("id_user") REFERENCES "users" ("id");
ALTER TABLE "laporan_geolistrik" ADD CONSTRAINT "laporan_geolistrik_id_desa_foreign" FOREIGN KEY ("id_desa") REFERENCES "desa" ("id");
ALTER TABLE "laporan_geolistrik" ADD CONSTRAINT "laporan_geolistrik_id_user_foreign" FOREIGN KEY ("id_user") REFERENCES "users" ("id");
ALTER TABLE "laporan_kekeringan" ADD CONSTRAINT "laporan_kekeringan_id_desa_foreign" FOREIGN KEY ("id_desa") REFERENCES "desa" ("id");
ALTER TABLE "laporan_kekeringan" ADD CONSTRAINT "laporan_kekeringan_id_user_foreign" FOREIGN KEY ("id_user") REFERENCES "users" ("id");
ALTER TABLE "log_aktivitas_admin" ADD CONSTRAINT "log_aktivitas_admin_id_admin_foreign" FOREIGN KEY ("id_admin") REFERENCES "users" ("id");
ALTER TABLE "log_aktivitas_admin" ADD CONSTRAINT "log_aktivitas_admin_target_id_user_foreign" FOREIGN KEY ("target_id_user") REFERENCES "users" ("id");
ALTER TABLE "survei_geolistrik" ADD CONSTRAINT "survei_geolistrik_id_laporan_geolistrik_foreign" FOREIGN KEY ("id_laporan_geolistrik") REFERENCES "laporan_geolistrik" ("id");
ALTER TABLE "survei_geolistrik" ADD CONSTRAINT "survei_geolistrik_id_petugas_foreign" FOREIGN KEY ("id_petugas") REFERENCES "users" ("id");
ALTER TABLE "survei_lapangan" ADD CONSTRAINT "survei_lapangan_id_laporan_foreign" FOREIGN KEY ("id_laporan") REFERENCES "laporan_kekeringan" ("id");
ALTER TABLE "survei_lapangan" ADD CONSTRAINT "survei_lapangan_id_petugas_foreign" FOREIGN KEY ("id_petugas") REFERENCES "users" ("id");
ALTER TABLE "titik_mata_air" ADD CONSTRAINT "titik_mata_air_id_survei_geolistrik_foreign" FOREIGN KEY ("id_survei_geolistrik") REFERENCES "survei_geolistrik" ("id");
ALTER TABLE "users" ADD CONSTRAINT "users_id_desa_foreign" FOREIGN KEY ("id_desa") REFERENCES "desa" ("id");
ALTER TABLE "users" ADD CONSTRAINT "users_id_role_foreign" FOREIGN KEY ("id_role") REFERENCES "role" ("id");
