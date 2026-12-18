<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survei_droping_air', function (Blueprint $table): void {
            $table->string('id', 12)->primary();
            $table->string('id_laporan_droping', 12);
            $table->string('id_petugas', 13);
            $table->date('tanggal_survei');
            $table->string('kondisi_lapangan', 100);
            $table->text('hasil_survei');
            $table->decimal('rekomendasi_volume_air', 10, 2)->nullable();
            $table->text('rekomendasi')->nullable();
            $table->string('dokumentasi', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('id_laporan_droping', 'fk_survei_droping_air_laporan')
                ->references('id')
                ->on('laporan_droping_air')
                ->onDelete('cascade');

            $table->foreign('id_petugas', 'fk_survei_droping_air_petugas')
                ->references('id')
                ->on('users')
                ->onDelete('restrict');

            $table->index('id_laporan_droping', 'idx_survei_droping_air_laporan');
            $table->index('id_petugas', 'idx_survei_droping_air_petugas');
            $table->index('deleted_at', 'idx_survei_droping_air_deleted_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE "survei_droping_air"
                    ADD COLUMN IF NOT EXISTS "lokasi" GEOMETRY(Point, 4326) NULL;
                CREATE INDEX IF NOT EXISTS "idx_survei_droping_air_lokasi"
                    ON "survei_droping_air" USING GIST("lokasi");
                DROP TRIGGER IF EXISTS "trg_survei_droping_air_updated_at" ON "survei_droping_air";
                CREATE TRIGGER "trg_survei_droping_air_updated_at"
                    BEFORE UPDATE ON "survei_droping_air"
                    FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS "trg_survei_droping_air_updated_at" ON "survei_droping_air";');
        }

        Schema::dropIfExists('survei_droping_air');
    }
};
