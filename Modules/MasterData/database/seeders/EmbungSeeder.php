<?php

namespace Modules\MasterData\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EmbungSeeder extends Seeder
{
    /**
     * Data embung dari berkas MasterData: Data_Embung_Jember.sql
     */
    protected array $dataEmbung = [
        [
            'nama_embung' => 'Embung Sumber Biyu',
            'desa_kelurahan' => 'Tisnogambar',
            'kecamatan' => 'Bangsalsari',
            'latitude' => -8.1652000,
            'longitude' => 113.5421000,
            'luas_m2' => 15000.00,
            'fungsi_utama' => 'Suplesi Daerah Irigasi Kromo dan Pengendalian Sedimen',
            'kondisi_infrastruktur' => 'Perlu Normalisasi',
        ],
        [
            'nama_embung' => 'Embung Limbungsari',
            'desa_kelurahan' => 'Ajung',
            'kecamatan' => 'Ajung',
            'latitude' => -8.2385000,
            'longitude' => 113.6631000,
            'luas_m2' => 12500.00,
            'fungsi_utama' => 'Suplesi Irigasi Pertanian Lahan Basah & Konservasi Air Tanah',
            'kondisi_infrastruktur' => 'Baik',
        ],
        [
            'nama_embung' => 'Embung Desa Bintoro',
            'desa_kelurahan' => 'Bintoro',
            'kecamatan' => 'Patrang',
            'latitude' => -8.1284000,
            'longitude' => 113.7198000,
            'luas_m2' => 3500.00,
            'fungsi_utama' => 'Ketahanan Air Baku Domestik & Irigasi Tanaman Pangan',
            'kondisi_infrastruktur' => 'Baik',
        ],
        [
            'nama_embung' => 'Embung Desa Pace',
            'desa_kelurahan' => 'Pace',
            'kecamatan' => 'Silo',
            'latitude' => -8.2251000,
            'longitude' => 113.8845000,
            'luas_m2' => 4200.00,
            'fungsi_utama' => 'Konservasi Resapan Lereng Gunung Raung & Perkebunan',
            'kondisi_infrastruktur' => 'Baik',
        ],
        [
            'nama_embung' => 'Embung Sumber Jambe',
            'desa_kelurahan' => 'Sumberjambe',
            'kecamatan' => 'Sumberjambe',
            'latitude' => -8.0639440,
            'longitude' => 113.9000560,
            'luas_m2' => 200.00,
            'fungsi_utama' => 'Penampung Aliran Permukaan & Suplesi Irigasi Pandean',
            'kondisi_infrastruktur' => 'Baik',
        ],
        [
            'nama_embung' => 'Embung Kemuning Lor',
            'desa_kelurahan' => 'Kemuninglor',
            'kecamatan' => 'Arjasa',
            'latitude' => -8.1012000,
            'longitude' => 113.7123000,
            'luas_m2' => 5000.00,
            'fungsi_utama' => 'Konservasi Kawasan Wisata Rembangan & Pertanian Hortikultura',
            'kondisi_infrastruktur' => 'Baik',
        ],
        [
            'nama_embung' => 'Embung Suco',
            'desa_kelurahan' => 'Suco',
            'kecamatan' => 'Mumbulsari',
            'latitude' => -8.2715000,
            'longitude' => 113.7312000,
            'luas_m2' => 6000.00,
            'fungsi_utama' => 'Retensi Limpasan Banjir & Budidaya Perikanan Air Tawar',
            'kondisi_infrastruktur' => 'Baik',
        ],
        [
            'nama_embung' => 'Embung Sumberpakem',
            'desa_kelurahan' => 'Sumberpakem',
            'kecamatan' => 'Sumberjambe',
            'latitude' => -8.0412000,
            'longitude' => 113.9184000,
            'luas_m2' => 8000.00,
            'fungsi_utama' => 'Irigasi Pertanian Aliran Pakem & Cadangan Air Baku',
            'kondisi_infrastruktur' => 'Baik',
        ],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $this->seedEmbungJember();
    }

    /**
     * Menyemai tabel embung_jember (katalog Master Data)
     */
    private function seedEmbungJember(): void
    {
        if (! Schema::hasTable('embung_jember')) {
            return;
        }

        $inserted = 0;
        foreach ($this->dataEmbung as $item) {
            $exists = DB::table('embung_jember')
                ->where('nama_embung', $item['nama_embung'])
                ->whereNull('deleted_at')
                ->exists();

            if (! $exists) {
                DB::table('embung_jember')->insert([
                    'nama_embung' => $item['nama_embung'],
                    'desa_kelurahan' => $item['desa_kelurahan'],
                    'kecamatan' => $item['kecamatan'],
                    'latitude' => $item['latitude'],
                    'longitude' => $item['longitude'],
                    'luas_m2' => $item['luas_m2'],
                    'fungsi_utama' => $item['fungsi_utama'],
                    'kondisi_infrastruktur' => $item['kondisi_infrastruktur'],
                    'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint({$item['longitude']}, {$item['latitude']}), 4326)"),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $inserted++;
            }
        }

        $total = DB::table('embung_jember')->whereNull('deleted_at')->count();
        $this->command?->info("Tabel embung_jember: {$inserted} baru disemai, total {$total} data tersedia.");
    }
}
