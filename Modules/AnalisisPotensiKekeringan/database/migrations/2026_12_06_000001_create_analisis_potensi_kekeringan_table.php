<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('analisis_potensi_kekeringan', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 100)->unique();
            $table->string('nama_layer', 200);
            $table->integer('tahun')->nullable()->index();
            $table->string('metode_klasifikasi', 100)->default('Natural Breaks (Jenks)');
            $table->json('bounds');
            $table->string('image_path', 255);
            $table->json('legenda_kelas');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analisis_potensi_kekeringan');
    }
};
