-- DDL: Membuat tabel inventarisasi embung Kabupaten Jember
CREATE TABLE embung_jember (
    id_embung INT AUTO_INCREMENT PRIMARY KEY,
    nama_embung VARCHAR(100) NOT NULL,
    desa_kelurahan VARCHAR(30) NOT NULL,
    kecamatan VARCHAR(30) NOT NULL,
    latitude DECIMAL(10, 7) NOT NULL,
    longitude DECIMAL(10, 7) NOT NULL,
    luas_m2 DECIMAL(10, 2) DEFAULT NULL,
    fungsi_utama VARCHAR(255) DEFAULT NULL,
    kondisi_infrastruktur VARCHAR(50) DEFAULT 'Baik',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- DML: Memasukkan data koordinat dan atribut inventarisasi embung
INSERT INTO embung_jember (nama_embung, desa_kelurahan, kecamatan, latitude, longitude, luas_m2, fungsi_utama, kondisi_infrastruktur) 
VALUES 
('Embung Sumber Biyu', 'Tisnogambar', 'Bangsalsari', -8.1652000, 113.5421000, 15000.00, 'Suplesi Daerah Irigasi Kromo dan Pengendalian Sedimen', 'Perlu Normalisasi'),
('Embung Limbungsari', 'Ajung', 'Ajung', -8.2385000, 113.6631000, 12500.00, 'Suplesi Irigasi Pertanian Lahan Basah & Konservasi Air Tanah', 'Baik'),
('Embung Desa Bintoro', 'Bintoro', 'Patrang', -8.1284000, 113.7198000, 3500.00, 'Ketahanan Air Baku Domestik & Irigasi Tanaman Pangan', 'Baik'),
('Embung Desa Pace', 'Pace', 'Silo', -8.2251000, 113.8845000, 4200.00, 'Konservasi Resapan Lereng Gunung Raung & Perkebunan', 'Baik'),
('Embung Sumber Jambe', 'Sumberjambe', 'Sumberjambe', -8.0639440, 113.9000560, 200.00, 'Penampung Aliran Permukaan & Suplesi Irigasi Pandean', 'Baik'),
('Embung Kemuning Lor', 'Kemuninglor', 'Arjasa', -8.1012000, 113.7123000, 5000.00, 'Konservasi Kawasan Wisata Rembangan & Pertanian Hortikultura', 'Baik'),
('Embung Suco', 'Suco', 'Mumbulsari', -8.2715000, 113.7312000, 6000.00, 'Retensi Limpasan Banjir & Budidaya Perikanan Air Tawar', 'Baik'),
('Embung Sumberpakem', 'Sumberpakem', 'Sumberjambe', -8.0412000, 113.9184000, 8000.00, 'Irigasi Pertanian Aliran Pakem & Cadangan Air Baku', 'Baik');