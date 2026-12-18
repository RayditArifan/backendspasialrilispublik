<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Membuat tabel users SDS dengan format Primary Key VARCHAR(13) terpadu.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::transaction(function (): void {
            DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS "users" (
    "id" VARCHAR(13) NOT NULL PRIMARY KEY,
    "id_role" VARCHAR(10) NOT NULL,
    "id_desa" VARCHAR(13) NULL,
    "nik" VARCHAR(16) NOT NULL,
    "email" VARCHAR(64) NOT NULL,
    "nama_panjang" VARCHAR(100) NOT NULL,
    "password" VARCHAR(100) NOT NULL,
    "alamat" TEXT NOT NULL,
    "no_hp" VARCHAR(13) NOT NULL,
    "is_active" BOOLEAN NOT NULL DEFAULT TRUE,
    "lokasi" GEOMETRY(Point,4326) NULL,
    "remember_token" VARCHAR(100) NULL,
    "email_verified_at" TIMESTAMPTZ NULL,
    "created_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "updated_at" TIMESTAMPTZ NULL DEFAULT CURRENT_TIMESTAMP,
    "deleted_at" TIMESTAMPTZ NULL,
    CONSTRAINT "users_id_role_foreign" FOREIGN KEY("id_role") REFERENCES "role"("id") ON DELETE RESTRICT,
    CONSTRAINT "users_id_desa_foreign" FOREIGN KEY("id_desa") REFERENCES "desa"("id") ON DELETE SET NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS "idx_users_email_active" ON "users"(LOWER("email")) WHERE "deleted_at" IS NULL;
CREATE UNIQUE INDEX IF NOT EXISTS "idx_users_nik_active" ON "users"("nik") WHERE "deleted_at" IS NULL;
CREATE INDEX IF NOT EXISTS "idx_users_id_role" ON "users"("id_role");
CREATE INDEX IF NOT EXISTS "idx_users_id_desa" ON "users"("id_desa");
CREATE INDEX IF NOT EXISTS "idx_users_lokasi" ON "users" USING GIST("lokasi");
CREATE INDEX IF NOT EXISTS "idx_users_deleted_at" ON "users"("deleted_at");

DROP TRIGGER IF EXISTS "trg_users_updated_at" ON "users";
CREATE TRIGGER "trg_users_updated_at" BEFORE UPDATE ON "users" FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();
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

        DB::unprepared('DROP TABLE IF EXISTS "users" CASCADE;');
    }
};
