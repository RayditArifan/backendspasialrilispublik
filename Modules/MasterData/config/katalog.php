<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Daftar 6 Dataset Katalog Data Spasial Resmi JANGKAR (Sprint 2)
    |--------------------------------------------------------------------------
    | Sesuai dokumen Scenario BARU & Normal Flow:
    | Saat pengguna mengeklik "Detail data", sistem langsung menampilkan
    | data yang dipilih pada WebGIS (layer_key & geojson_endpoint).
    */
    'datasets' => [
        [
            'id' => 'katalog-batas-wilayah',
            'slug' => 'batas-wilayah',
            'judul' => 'Data Batas Wilayah',
            'kategori' => 'Batas Wilayah',
            'deskripsi_singkat' => 'Peta poligon batas wilayah administratif 31 Kecamatan dan 248 Desa/Kelurahan di Kabupaten Jember.',
            'tipe_geometri' => 'Polygon',
            'thumbnail_url' => '/assets/thumbnails/katalog-batas-wilayah.webp',
            'layer_key' => 'batas-wilayah',
            'geojson_endpoint' => '/api/v1/peta/poligon-desa',
        ],
        [
            'id' => 'katalog-embung',
            'slug' => 'embung',
            'judul' => 'Data Embung',
            'kategori' => 'Sumber Daya Air',
            'deskripsi_singkat' => 'Data sebaran titik penampung air permukaan (embung) beserta kapasitas volume dan kondisi fisik di Kabupaten Jember.',
            'tipe_geometri' => 'Point',
            'thumbnail_url' => '/assets/thumbnails/katalog-embung.webp',
            'layer_key' => 'embung',
            'geojson_endpoint' => '/api/v1/peta/sebaran-embung',
        ],
        [
            'id' => 'katalog-analisis-kekeringan',
            'slug' => 'analisis-kekeringan',
            'judul' => 'Data Analisis Kekeringan',
            'kategori' => 'Analisis Bencana',
            'deskripsi_singkat' => 'Data analisis rekapitulasi dan sebaran spasial wilayah terdampak kekeringan kritis di Kabupaten Jember.',
            'tipe_geometri' => 'Point',
            'thumbnail_url' => '/assets/thumbnails/katalog-analisis-kekeringan.webp',
            'layer_key' => 'analisis-kekeringan',
            'geojson_endpoint' => '/api/v1/peta/laporan-daerah',
        ],
        [
            'id' => 'katalog-sumber-air',
            'slug' => 'sumber-air',
            'judul' => 'Data Sumber Air',
            'kategori' => 'Sumber Daya Air',
            'deskripsi_singkat' => 'Sebaran titik mata air alami dan potensi akuifer air tanah di wilayah Kabupaten Jember.',
            'tipe_geometri' => 'Point',
            'thumbnail_url' => '/assets/thumbnails/katalog-sumber-air.webp',
            'layer_key' => 'sumber-air',
            'geojson_endpoint' => '/api/v1/peta/sebaran-mata-air',
        ],
        [
            'id' => 'katalog-lokasi-droping-air',
            'slug' => 'lokasi-droping-air',
            'judul' => 'Data Lokasi Droping Air',
            'kategori' => 'Kegiatan Mitigasi',
            'deskripsi_singkat' => 'Titik lokasi penyaluran dan logistik distribusi bantuan tangki air bersih darurat oleh BPBD Jember.',
            'tipe_geometri' => 'Point',
            'thumbnail_url' => '/assets/thumbnails/katalog-droping-air.webp',
            'layer_key' => 'lokasi-droping-air',
            'geojson_endpoint' => '/api/v1/peta/sebaran-droping-air',
        ],
        [
            'id' => 'katalog-survei-geolistrik',
            'slug' => 'survei-geolistrik',
            'judul' => 'Data Survei Geolistrik',
            'kategori' => 'Kegiatan Mitigasi',
            'deskripsi_singkat' => 'Lokasi dan hasil pengukuran resistivitas geolistrik tanah untuk penentuan titik potensial sumur bor air tanah dalam.',
            'tipe_geometri' => 'Point',
            'thumbnail_url' => '/assets/thumbnails/katalog-survei-geolistrik.webp',
            'layer_key' => 'survei-geolistrik',
            'geojson_endpoint' => '/api/v1/titik-mata-air',
        ],
    ],
];
