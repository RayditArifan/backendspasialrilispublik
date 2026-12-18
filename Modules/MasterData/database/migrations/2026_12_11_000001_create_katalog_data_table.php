<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('katalog_data', function (Blueprint $table): void {
            $table->string('id', 64)->primary();
            $table->string('slug', 120)->unique();
            $table->string('judul', 150);
            $table->string('kategori', 80)->default('Umum');
            $table->text('deskripsi');
            $table->string('tipe_geometri', 40)->nullable();
            $table->string('gambar', 255)->nullable();
            $table->string('layer_key', 100)->nullable();
            $table->string('geojson_endpoint', 200)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('kategori', 'idx_katalog_data_kategori');
            $table->index('deleted_at', 'idx_katalog_data_deleted_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER IF EXISTS "trg_katalog_data_updated_at" ON "katalog_data";
                CREATE TRIGGER "trg_katalog_data_updated_at"
                    BEFORE UPDATE ON "katalog_data"
                    FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS "trg_katalog_data_updated_at" ON "katalog_data";');
        }

        Schema::dropIfExists('katalog_data');
    }
};
