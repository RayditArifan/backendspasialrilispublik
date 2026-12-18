<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('riwayat_penugasan_petugas', function (Blueprint $table): void {
            $table->string('id', 17)->primary();
            $table->string('jenis_laporan', 30);
            $table->string('id_laporan', 12);
            $table->string('ditugaskan_oleh', 13)->nullable();
            $table->string('sumber', 20)->default('tugaskan');
            $table->jsonb('petugas_ids');
            $table->jsonb('petugas_snapshot');
            $table->text('catatan')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('ditugaskan_oleh', 'fk_rwp_penugas')
                ->references('id')
                ->on('users')
                ->onDelete('set null');

            $table->index(['jenis_laporan', 'id_laporan', 'created_at'], 'idx_rwp_jenis_laporan_created');
            $table->index('ditugaskan_oleh', 'idx_rwp_ditugaskan_oleh');
            $table->index('created_at', 'idx_rwp_created_at');
            $table->index('deleted_at', 'idx_rwp_deleted_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE INDEX IF NOT EXISTS "idx_rwp_petugas_ids_gin"
                    ON "riwayat_penugasan_petugas" USING GIN ("petugas_ids");
                DROP TRIGGER IF EXISTS "trg_riwayat_penugasan_petugas_updated_at" ON "riwayat_penugasan_petugas";
                CREATE TRIGGER "trg_riwayat_penugasan_petugas_updated_at"
                    BEFORE UPDATE ON "riwayat_penugasan_petugas"
                    FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();
            SQL);

            $this->backfillFromActivePivots();
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS "trg_riwayat_penugasan_petugas_updated_at" ON "riwayat_penugasan_petugas";');
        }

        Schema::dropIfExists('riwayat_penugasan_petugas');
    }

    /**
     * Backfill idempoten dari penugasan aktif pada ketiga tabel pivot agar data lama memiliki riwayat awal.
     */
    private function backfillFromActivePivots(): void
    {
        $pivotSelects = [];
        $mappings = [
            'kekeringan' => 'laporan_kekeringan_petugas',
            'droping_air' => 'laporan_droping_air_petugas',
            'geolistrik' => 'laporan_geolistrik_petugas',
        ];

        foreach ($mappings as $jenis => $pivotTable) {
            if (! Schema::hasTable($pivotTable)) {
                continue;
            }

            $pivotSelects[] = <<<SQL
                SELECT
                    '{$jenis}'::varchar(30) AS jenis_laporan,
                    p."id_laporan",
                    MAX(p."ditugaskan_oleh") AS ditugaskan_oleh,
                    MIN(COALESCE(p."created_at", CURRENT_TIMESTAMP)) AS assigned_at,
                    jsonb_agg(p."id_petugas" ORDER BY p."created_at" ASC, p."id_petugas" ASC) AS petugas_ids,
                    jsonb_agg(
                        jsonb_build_object('id', u."id", 'nama_panjang', u."nama_panjang")
                        ORDER BY p."created_at" ASC, p."id_petugas" ASC
                    ) AS petugas_snapshot
                FROM "{$pivotTable}" p
                INNER JOIN "users" u ON u."id" = p."id_petugas"
                GROUP BY p."id_laporan"
            SQL;
        }

        if ($pivotSelects === []) {
            return;
        }

        $unionSql = implode("\nUNION ALL\n", $pivotSelects);

        DB::unprepared(<<<SQL
            WITH combined_pivots AS (
                {$unionSql}
            ),
            missing_history AS (
                SELECT cp.*
                FROM combined_pivots cp
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM "riwayat_penugasan_petugas" r
                    WHERE r."jenis_laporan" = cp."jenis_laporan"
                      AND r."id_laporan" = cp."id_laporan"
                      AND r."deleted_at" IS NULL
                )
            ),
            seq_base AS (
                SELECT COALESCE(
                    MAX(NULLIF(regexp_replace(SUBSTRING("id" FROM 8), '[^0-9]', '', 'g'), '')::int),
                    0
                ) AS last_seq
                FROM "riwayat_penugasan_petugas"
                WHERE "id" LIKE ('RWP' || to_char(CURRENT_TIMESTAMP, 'YYMM') || '%')
                  AND LENGTH("id") = 12
            )
            INSERT INTO "riwayat_penugasan_petugas" (
                "id",
                "jenis_laporan",
                "id_laporan",
                "ditugaskan_oleh",
                "sumber",
                "petugas_ids",
                "petugas_snapshot",
                "catatan",
                "created_at",
                "updated_at"
            )
            SELECT
                'RWP' || to_char(CURRENT_TIMESTAMP, 'YYMM') || LPAD((sb.last_seq + ROW_NUMBER() OVER (ORDER BY mh.assigned_at ASC, mh.jenis_laporan ASC, mh.id_laporan ASC))::text, 5, '0'),
                mh.jenis_laporan,
                mh.id_laporan,
                CASE WHEN adm."id" IS NOT NULL THEN mh.ditugaskan_oleh ELSE NULL END,
                'backfill',
                mh.petugas_ids,
                mh.petugas_snapshot,
                'Sinkronisasi awal dari penugasan aktif',
                mh.assigned_at,
                CURRENT_TIMESTAMP
            FROM missing_history mh
            CROSS JOIN seq_base sb
            LEFT JOIN "users" adm ON adm."id" = mh.ditugaskan_oleh;
        SQL);
    }
};
