<?php

namespace Modules\Laporan\Database\Seeders;

use App\Services\FileStorageService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Auth\Models\User;
use Modules\Auth\Services\KeygenService;
use Modules\Laporan\Models\RiwayatPenugasan;
use Modules\MasterData\Database\Seeders\EmbungSeeder;
use Modules\MasterData\Http\Controllers\WebGIS\PetaSpasialController;
use RuntimeException;

/**
 * Seeder data dummy terpadu (2025 arsip + 2026 aktif) modul Laporan & WebGIS JANGKAR.
 *
 * Fitur konsistensi geografis & kronologis:
 *  - Seluruh titik koordinat ditempatkan pada zona permukiman/lahan pertanian daratan
 *    di dalam poligon desa resmi PostGIS (tidak ada titik di laut/pulau kosong/puncak gunung
 *    maupun titik bertumpuk persis pada koordinat identik).
 *  - Seluruh laporan kekeringan arsip 2025 (KKR25...) bersifat anonim/publik (id_user = null)
 *    dengan identitas warga setempat; droping & geolistrik 2025 memakai akun WRG2510000001.
 *  - Sepenuhnya idempoten & melakukan rekonsiliasi aman atas ID dummy terkelola.
 */
class LaporanDummyDataSeeder extends Seeder
{
    // Kode PUM desa resmi Kabupaten Jember (MasterDataDatabaseSeeder)
    private const DESA_KALIWATES   = '35.09.19.1004';
    private const DESA_SUMBERSARI  = '35.09.21.1002';
    private const DESA_PUGER       = '35.09.08.2004';
    private const DESA_SEMBORO     = '35.09.07.2004';
    private const DESA_KENCONG     = '35.09.02.2004';
    private const DESA_KARANGREJO  = '35.09.04.2008';
    private const DESA_BALUNG_LOR  = '35.09.10.2005';
    private const DESA_TUGUSARI    = '35.09.09.2004';
    private const DESA_PATRANG     = '35.09.20.1007';
    private const DESA_ARJASA      = '35.09.22.2003';
    private const DESA_PANDUMAN    = '35.09.25.2002';
    private const DESA_JENGGAWAH   = '35.09.16.2003';
    private const DESA_KALISAT     = '35.09.27.2007';
    private const DESA_SUMBERSALAK = '35.09.28.2008';
    private const DESA_MAYANG      = '35.09.26.2002';
    private const DESA_SUCO        = '35.09.23.2005';
    private const DESA_KERTOSARI   = '35.09.24.2005';
    private const DESA_RAMBIGUNDAM = '35.09.13.2008';
    private const DESA_SIDOMULYO   = '35.09.30.2009';
    private const DESA_SUMBERWARU  = '35.09.29.2003';

    /**
     * Titik jangkar permukiman/lahan daratan terverifikasi OSM + PostGIS untuk tiap desa.
     * Menghindari anomali centroid pada pulau tak berpenghuni (mis. Nusa Barung di Puger Kulon)
     * maupun hutan pegunungan (Argopuro/Raung di Tugusari, Sumbersalak, Sidomulyo).
     * Format: [longitude, latitude, spreadScaleDegrees]
     */
    private const DESA_SETTLEMENT_ANCHORS = [
        self::DESA_KALIWATES   => [113.6765, -8.1812, 0.0012],
        self::DESA_SUMBERSARI  => [113.7225, -8.1753, 0.0014],
        self::DESA_PUGER       => [113.4730, -8.3642, 0.0011], // Daratan Puger Kulon (Part 11), BUKAN Nusa Barung
        self::DESA_SEMBORO     => [113.4435, -8.2050, 0.0018],
        self::DESA_KENCONG     => [113.3725, -8.2735, 0.0020],
        self::DESA_KARANGREJO  => [113.4350, -8.3240, 0.0018],
        self::DESA_BALUNG_LOR  => [113.5390, -8.2705, 0.0018],
        self::DESA_TUGUSARI    => [113.5380, -8.1810, 0.0018],
        self::DESA_PATRANG     => [113.7130, -8.1440, 0.0014],
        self::DESA_ARJASA      => [113.7440, -8.1160, 0.0018],
        self::DESA_PANDUMAN    => [113.7430, -8.0830, 0.0018],
        self::DESA_JENGGAWAH   => [113.6650, -8.2610, 0.0018],
        self::DESA_KALISAT     => [113.8110, -8.1240, 0.0016],
        self::DESA_SUMBERSALAK => [113.8810, -8.1560, 0.0018], // Permukiman barat, BUKAN hutan Raung
        self::DESA_MAYANG      => [113.7852, -8.1893, 0.0016],
        self::DESA_SUCO        => [113.7440, -8.2580, 0.0018], // Permukiman utara Suco
        self::DESA_KERTOSARI   => [113.7650, -8.1720, 0.0015],
        self::DESA_RAMBIGUNDAM => [113.6150, -8.1980, 0.0015],
        self::DESA_SIDOMULYO   => [113.9050, -8.2430, 0.0018], // Koridor permukiman barat, BUKAN hutan timur
        self::DESA_SUMBERWARU  => [113.8170, -8.0865, 0.0013],
    ];

    // Master aset dummy di Modules/Laporan/database/data/ & target path storage public
    private const ASSET_KEKERINGAN_SAWAH = 'dummy-kekeringan-sawah.webp';
    private const ASSET_KEKERINGAN_SUMUR = 'dummy-kekeringan-sumur.webp';
    private const ASSET_KEKERINGAN_TANAH = 'dummy-kekeringan-tanah.webp';
    private const ASSET_DROPING_TANDON   = 'dummy-droping-tandon.webp';
    private const ASSET_GEOLISTRIK_LAHAN = 'dummy-geolistrik-lahan.webp';
    private const ASSET_MATA_AIR_SCAN    = 'dummy-mata-air-resistivitas.webp';
    private const ASSET_GEO_SCAN_2       = 'dummy-geolistrik-scan-2.webp';
    private const ASSET_GEO_SCAN_3       = 'dummy-geolistrik-scan-3.webp';
    private const ASSET_GEO_TIDAK_LAYAK  = 'dummy-geolistrik-tidak-layak.webp';
    private const ASSET_SURVEI_LAPANGAN         = 'dummy-survei-lapangan.webp';
    private const ASSET_SURAT_TUGAS_KEKERINGAN  = 'dummy-surat-tugas-kekeringan.pdf';
    private const ASSET_SURAT_TUGAS_DROPING_AIR = 'dummy-surat-tugas-droping-air.pdf';
    private const ASSET_SURAT_TUGAS_GEOLISTRIK  = 'dummy-surat-tugas-geolistrik.pdf';

    private const STORAGE_KEKERINGAN_SAWAH = FileStorageService::DIR_LAPORAN_KEKERINGAN . '/Kekeringan-2026-10-dummy00001.webp';
    private const STORAGE_KEKERINGAN_SUMUR = FileStorageService::DIR_LAPORAN_KEKERINGAN . '/Kekeringan-2026-10-dummy00002.webp';
    private const STORAGE_KEKERINGAN_TANAH = FileStorageService::DIR_LAPORAN_KEKERINGAN . '/Kekeringan-2026-10-dummy00003.webp';
    private const STORAGE_DROPING_TANDON   = FileStorageService::DIR_LAPORAN_DROPING_AIR . '/Dropingair-2026-10-dummy00001.webp';
    private const STORAGE_GEOLISTRIK_LAHAN = FileStorageService::DIR_LAPORAN_GEOLISTRIK . '/Geolistrik-2026-10-dummy00001.webp';
    private const STORAGE_MATA_AIR_1       = FileStorageService::DIR_TITIK_MATA_AIR . '/MataAir-2026-10-dummy00001.webp';
    private const STORAGE_MATA_AIR_2       = FileStorageService::DIR_TITIK_MATA_AIR . '/MataAir-2026-10-dummy00002.webp';
    private const STORAGE_MATA_AIR_3       = FileStorageService::DIR_TITIK_MATA_AIR . '/MataAir-2026-10-dummy00003.webp';
    private const STORAGE_MATA_AIR_4       = FileStorageService::DIR_TITIK_MATA_AIR . '/MataAir-2026-10-dummy00004.webp';
    private const STORAGE_SURVEI_GEO_1     = FileStorageService::DIR_SURVEI_GEOLISTRIK . '/SurveiGeolistrik-2026-10-dummy00001.webp';
    private const STORAGE_SURVEI_GEO_2     = FileStorageService::DIR_SURVEI_GEOLISTRIK . '/SurveiGeolistrik-2026-10-dummy00002.webp';
    private const STORAGE_SURVEI_GEO_3     = FileStorageService::DIR_SURVEI_GEOLISTRIK . '/SurveiGeolistrik-2026-10-dummy00003.webp';
    private const STORAGE_SURVEI_GEO_4     = FileStorageService::DIR_SURVEI_GEOLISTRIK . '/SurveiGeolistrik-2026-10-dummy00004.webp';
    private const STORAGE_SURVEI_DROPING_1         = FileStorageService::DIR_SURVEI_DROPING_AIR . '/SurveiDropingAir-2026-10-dummy00001.webp';
    private const STORAGE_SURVEI_LAPANGAN_2026    = FileStorageService::DIR_SURVEI_LAPANGAN . '/SurveiLapangan-2026-10-dummy00001.webp';
    private const STORAGE_SURVEI_LAPANGAN_2025    = FileStorageService::DIR_SURVEI_LAPANGAN . '/SurveiLapangan-2025-10-dummy00001.webp';
    private const STORAGE_SURAT_TUGAS_KEKERINGAN  = FileStorageService::DIR_FEEDBACK_LAPORAN . '/FeedbackLaporan-2026-10-dummy00001.pdf';
    private const STORAGE_SURAT_TUGAS_DROPING_AIR = FileStorageService::DIR_FEEDBACK_DROPING_AIR . '/FeedbackDropingair-2026-10-dummy00001.pdf';
    private const STORAGE_SURAT_TUGAS_GEOLISTRIK  = FileStorageService::DIR_FEEDBACK_GEOLISTRIK . '/FeedbackGeolistrik-2026-10-dummy00001.pdf';

    // Uraian hasil survei geolistrik resmi SA (berdasarkan masing-masing gambar scan resistivitas)
    private const GEO_URAIAN_SCAN_1 = 'Berdasarkan hasil scan survei geolistrik, teridentifikasi dua zona utama dengan nilai pengukuran rendah sekitar 0,4–0,7 yang berpotensi mengandung air tanah, yaitu pada lapisan dangkal sekitar kedalaman 23–35 meter dan lapisan dalam sekitar 65–82 meter. Zona dangkal terlihat membentang di sekitar titik pengukuran 1–4 dengan inti berwarna biru tua hingga ungu bernilai 0,4–0,5 pada kedalaman 25–32 meter, lalu dipisahkan oleh lapisan transisi berwarna hijau bernilai 0,9–1,1 di kedalaman 35–65 meter. Di bawah lapisan pemisah tersebut, kembali muncul zona biru tua hingga ungu yang cukup luas di sekitar titik pengukuran 2–4 dengan inti nilai rendah sekitar 0,4–0,5 pada kedalaman 68–80 meter. Sementara itu, titik pengukuran 5 didominasi warna merah–oranye bernilai tinggi sekitar 1,4–1,6 yang memanjang hampir dari permukaan hingga kedalaman 70 meter serta muncul kembali pada 85–100 meter, dan pola nilai tinggi serupa juga terlihat di tepi titik 1 pada kedalaman di bawah 70 meter. Berdasarkan pola tersebut, jalur titik pengukuran 2 hingga 4 (khususnya di sekitar titik 2 dan 4) direkomendasikan sebagai lokasi pengeboran paling potensial karena memotong dua zona kandidat sumber air sekaligus. Kedalaman 25–35 meter dapat dipertimbangkan untuk kebutuhan air dangkal seperti pengairan kebun atau pertanian, sedangkan kedalaman 68–82 meter direkomendasikan sebagai prioritas utama apabila dibutuhkan sumber air tanah dalam yang lebih stabil. Sebaliknya, titik pengukuran 5 tidak direkomendasikan untuk dibor karena didominasi lapisan kering atau keras bernilai tinggi, dan titik tepi (titik 1 dan 6) sebaiknya dihindari karena sebaran anomalinya terbatas. Penentuan kedalaman akhir tetap perlu disesuaikan dengan verifikasi material lapisan tanah saat pengeboran guna memastikan daya simpan serta alir airnya, dan wajib melalui uji kualitas air di laboratorium sebelum digunakan untuk kebutuhan air minum.';

    private const GEO_URAIAN_SCAN_2 = "Berdasarkan hasil scan survei geolistrik, teridentifikasi tiga zona dengan nilai resistivitas relatif rendah yang berpotensi mengandung air tanah. Zona pertama berada pada kedalaman dangkal sekitar 10–25 meter di sisi kanan penampang (sekitar titik pengukuran 10–11) yang ditandai warna biru tua hingga ungu. Zona kedua terlihat pada kedalaman menengah sekitar 60–70 meter di bagian tengah dengan warna biru muda hingga hijau. Sementara itu, zona ketiga berada pada kedalaman sekitar 85–100 meter di bagian bawah dengan warna biru tua hingga ungu yang sebarannya cukup luas, sehingga menjadi indikasi paling menarik sebagai kandidat sumber air tanah dalam.\nBerdasarkan temuan tersebut, rekomendasi kedalaman pengeboran perlu disesuaikan dengan peruntukan airnya. Kedalaman 10–25 meter dapat dipertimbangkan untuk kebutuhan air dangkal seperti pengairan kebun atau pertanian, sedangkan kedalaman 60–70 meter dapat dijadikan alternatif untuk kebutuhan air menengah. Apabila dibutuhkan sumber air tanah dalam, kedalaman 85–100 meter direkomendasikan sebagai prioritas utama untuk diteliti dan dibor lebih lanjut. Meski demikian, seluruh pilihan kedalaman tersebut tetap memerlukan verifikasi material lapisan tanah saat pengeboran guna memastikan kemampuannya menyimpan dan mengalirkan air secara memadai, serta wajib melalui uji kualitas air di laboratorium sebelum dinyatakan layak untuk kebutuhan air minum.";

    private const GEO_URAIAN_SCAN_3 = "Berdasarkan hasil scan survei geolistrik, teridentifikasi indikasi lapisan bawah tanah yang berpotensi mengandung air pada kedalaman sekitar 25–60 meter di sisi kanan penampang, tepatnya di sekitar titik pengukuran 11–15. Pada kedalaman 25–45 meter, zona ini ditandai warna biru tua hingga ungu dengan nilai pengukuran relatif rendah sekitar 25–43, lalu anomali rendah tersebut berlanjut cukup luas hingga kedalaman 45–60 meter dengan warna biru hingga biru muda bernilai 34–52. Di bawahnya, mulai terjadi perubahan karakter lapisan yang terlihat dari peralihan warna menuju hijau pada kedalaman 60–65 meter, serta munculnya lapisan hijau pada kedalaman 80–90 meter dengan nilai lebih tinggi sekitar 70–79.\nBerdasarkan pola tersebut, kedalaman 25–60 meter di bagian kanan lintasan direkomendasikan sebagai zona prioritas utama dalam pemeriksaan potensi sumber air tanah, mencakup lapisan inti pada 25–45 meter maupun lanjutannya pada 45–60 meter. Sementara itu, lapisan di kedalaman 80–90 meter tidak menjadi prioritas utama karena nilainya tidak serendah zona di atasnya. Meski demikian, penentuan kedalaman pengeboran akhir tetap harus disesuaikan dengan jenis material penyusun lapisan, kemampuan lapisan mengalirkan air, serta hasil pemeriksaan langsung di lapangan.";

    private const GEO_URAIAN_TIDAK_LAYAK = 'Berdasarkan gambar hasil survei geolistrik pada lintasan Titik 1 hingga Titik 12, penampang bawah permukaan dari kedalaman 5 meter hingga 100 meter didominasi sepenuhnya oleh warna merah pekat hingga oranye dengan nilai pembacaan tinggi di kisaran 1,2 sampai 1,8. Pola warna tersebut menunjukkan bahwa struktur lapisan tanah dan batuan di lokasi ini cenderung kering, keras, atau berupa batuan masif yang tidak memiliki porositas penyimpan air, serta tidak ditemukan adanya jalur suplai mata air maupun kantong akuifer (zona warna biru atau ungu) di seluruh titik pengukuran. Dengan kondisi tersebut, lokasi ini tidak dapat memenuhi baik kebutuhan pengairan ringan seperti kebun pada lapisan dangkal maupun kebutuhan air bersih skala besar seperti hotel, kampus, dan fasilitas umum pada lapisan dalam, karena pengeboran berisiko tinggi menghasilkan sumur kering (dry hole). Oleh karena itu, titik lintasan ini dinyatakan tidak layak untuk dibor dan direkomendasikan untuk mencari titik lokasi survei alternatif di area lain.';

    /**
     * Melacak titik koordinat yang sudah dipakai selama run() agar tidak ada 2 marker menumpuk identik.
     *
     * @var array<string, true>
     */
    private array $usedCoordinates = [];

    /** @var array<string, array{nama_desa: string, nama_kecamatan: string}> */
    private array $desaNamesCache = [];

    /** @var array<int, string> */
    private array $petugasIdsPool = [];

    public function run(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->command?->warn('LaporanDummyDataSeeder: hanya berjalan di PostgreSQL, dilewati.');
            return;
        }

        foreach ([
            'users', 'desa',
            'laporan_kekeringan', 'laporan_kekeringan_petugas', 'feedback_laporan', 'survei_lapangan',
            'laporan_droping_air', 'laporan_droping_air_petugas', 'feedback_droping_air', 'survei_droping_air',
            'laporan_geolistrik', 'laporan_geolistrik_petugas', 'feedback_geolistrik', 'survei_geolistrik', 'titik_mata_air',
            'riwayat_penugasan_petugas',
        ] as $tabel) {
            if (! Schema::hasTable($tabel)) {
                throw new RuntimeException("Tabel \"{$tabel}\" belum ada. Jalankan migrasi terlebih dahulu.");
            }
        }

        if (DB::table('desa')->whereNull('deleted_at')->doesntExist()) {
            throw new RuntimeException('Tabel "desa" masih kosong. Jalankan MasterDataDatabaseSeeder terlebih dahulu.');
        }

        $this->usedCoordinates = [];
        $this->seedDummyAssets();

        DB::transaction(function () {
            $admin       = $this->seedAdminJangkar();
            $petugasList = $this->resolvePetugasList();
            $this->petugasIdsPool = array_values(array_unique(array_map(
                static fn (User $u): string => $u->id,
                $petugasList
            )));
            $wargaMap    = $this->resolveWargaMap();
            $arsipWarga  = $this->resolveArsip2025Warga();

            $this->seedLaporanKekeringan($admin, $petugasList, $wargaMap);
            $this->seedDropingAir($admin, $wargaMap, $arsipWarga, $petugasList);
            $this->seedGeolistrikDanMataAir($admin, $wargaMap, $arsipWarga, $petugasList);
            $this->seedEmbung();

            // Perbaiki bila masih ada titik legacy/manual di luar poligon desa atau nyasar ke Nusa Barung
            $this->fixMismatchedLegacyCoordinates();
        });

        PetaSpasialController::invalidateCache();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PENGGUNA
    // ─────────────────────────────────────────────────────────────────────────

    private function seedAdminJangkar(): User
    {
        $email = 'admin@sinergispasial.id';
        $existing = User::whereRaw('LOWER(email) = ?', [strtolower($email)])->first();
        if ($existing) {
            if ($existing->nama_panjang !== 'Admin JANGKAR') {
                $existing->update(['nama_panjang' => 'Admin JANGKAR']);
            }
            $this->command?->info("Akun admin sudah ada ({$email}), dilewati.");
            return $existing;
        }

        $user = KeygenService::createUser([
            'id_role'      => User::ROLE_ADMIN,
            'id_desa'      => null,
            'nik'          => '3509101200000010',
            'email'        => $email,
            'nama_panjang' => 'Admin JANGKAR',
            'password'     => Hash::make('password'),
            'alamat'       => 'Jl. Sudarman No. 1, Jember',
            'no_hp'        => '082333444555',
            'is_active'    => true,
        ], null);

        $this->command?->info("Akun admin dibuat: {$user->id} ({$email}).");
        return $user;
    }

    /**
     * @return array<int, User> [0 => Budi Santoso, 1 => Agus Pratama, 2 => Hendra Wijaya]
     */
    private function resolvePetugasList(): array
    {
        $p1 = User::whereRaw("LOWER(email) = 'budi.santoso@gmail.com'")->first()
            ?? User::whereRaw("LOWER(email) = 'petugas@sinergispasial.id'")->first()
            ?? $this->createFallbackPetugas();

        $p2 = User::whereRaw("LOWER(email) = 'agus.pratama@gmail.com'")->first() ?? $p1;
        $p3 = User::whereRaw("LOWER(email) = 'hendra.wijaya@gmail.com'")->first() ?? $p1;

        return [$p1, $p2, $p3];
    }

    private function createFallbackPetugas(): User
    {
        return KeygenService::createUser([
            'id_role'      => User::ROLE_PETUGAS,
            'id_desa'      => null,
            'nik'          => '3509101200000002',
            'email'        => 'budi.santoso@gmail.com',
            'nama_panjang' => 'Budi Santoso',
            'password'     => Hash::make('password'),
            'alamat'       => 'Jl. Kalimantan No. 1, Jember',
            'no_hp'        => '081234567891',
            'is_active'    => true,
        ], null);
    }

    /**
     * Memetakan kode PUM desa ke akun warga dummy yang memang berdomisili di desa tersebut.
     * Hanya mengambil akun dummy resmi (tidak pernah menarik akun uji coba acak di DB).
     *
     * @return array<string, User>
     */
    private function resolveWargaMap(): array
    {
        $emailByDesa = [
            self::DESA_SUMBERSARI  => 'siti.aminah@gmail.com',
            self::DESA_ARJASA      => 'ahmad.dahlan@gmail.com',
            self::DESA_BALUNG_LOR  => 'dewi.lestari@gmail.com',
            self::DESA_TUGUSARI    => 'eko.prasetyo@gmail.com',
            self::DESA_KARANGREJO  => 'fajar.hidayat@gmail.com',
            self::DESA_PANDUMAN    => 'gita.gutawa@gmail.com',
            self::DESA_JENGGAWAH   => 'hadi.wijaya@gmail.com',
            self::DESA_KALISAT     => 'indah.permata@gmail.com',
            self::DESA_KENCONG     => 'joko.susilo@gmail.com',
            self::DESA_SUMBERSALAK => 'kurniawan.dwi@gmail.com',
            self::DESA_MAYANG      => 'lukman.hakim@gmail.com',
            self::DESA_SUCO        => 'megawati.putri@gmail.com',
            self::DESA_KERTOSARI   => 'nurul.hidayati@gmail.com',
            self::DESA_PUGER       => 'putra.perdana@gmail.com',
            self::DESA_RAMBIGUNDAM => 'rini.astuti@gmail.com',
            self::DESA_SEMBORO     => 'samsul.arifin@gmail.com',
            self::DESA_SIDOMULYO   => 'tri.wahyudi@gmail.com',
        ];

        $emails = array_values($emailByDesa);
        $users = User::whereIn(DB::raw('LOWER(email)'), $emails)->get()->keyBy(fn ($u) => strtolower($u->email));

        $fallbackWarga = $users->get('siti.aminah@gmail.com')
            ?? User::whereRaw("LOWER(email) = 'warga@sinergispasial.id'")->first()
            ?? $this->createFallbackWarga();

        $map = [];
        foreach ($emailByDesa as $desa => $email) {
            $map[$desa] = $users->get($email) ?? $fallbackWarga;
        }
        $map['_default'] = $fallbackWarga;

        return $map;
    }

    private function createFallbackWarga(): User
    {
        return KeygenService::createUser([
            'id_role'      => User::ROLE_WARGA,
            'id_desa'      => self::ensureDesaPumExists(self::DESA_SUMBERSARI),
            'nik'          => '3509101200000003',
            'email'        => 'siti.aminah@gmail.com',
            'nama_panjang' => 'Siti Aminah',
            'password'     => Hash::make('password'),
            'alamat'       => 'Jl. Sumbersari No. 2, Jember',
            'no_hp'        => '081234567892',
            'is_active'    => true,
        ], null);
    }

    /**
     * Resolve akun warga arsip 2025 (WRG2510000001) agar kronologi tabel NOT NULL (Droping/Geolistrik 2025) konsisten.
     */
    private function resolveArsip2025Warga(): User
    {
        $existing = User::find('WRG2510000001')
            ?? User::whereRaw("LOWER(email) = 'warga.arsip2025@gmail.com'")->first();

        if ($existing) {
            return $existing;
        }

        $user = KeygenService::createUser([
            'id'           => 'WRG2510000001',
            'id_role'      => User::ROLE_WARGA,
            'id_desa'      => self::ensureDesaPumExists(self::DESA_KALIWATES),
            'nik'          => '3509101200000218',
            'email'        => 'warga.arsip2025@gmail.com',
            'nama_panjang' => 'Slamet Riyadi',
            'password'     => Hash::make('password'),
            'alamat'       => 'Jl. Gajah Mada No. 18, Kaliwates, Jember',
            'no_hp'        => '081234567838',
            'is_active'    => true,
        ], [
            'type'        => 'Point',
            'coordinates' => [113.6752, -8.1825],
        ]);

        DB::table('users')->where('id', $user->id)->update([
            'created_at' => '2025-10-01 01:00:00',
            'updated_at' => '2025-10-01 01:00:00',
        ]);

        return $user->fresh();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // LAPORAN KEKERINGAN (22 data 2026 + 7 data arsip 2025 = 29 data terkelola)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * @param array<int, User>     $petugasList
     * @param array<string, User>  $wargaMap
     */
    private function seedLaporanKekeringan(User $admin, array $petugasList, array $wargaMap): void
    {
        [$p1, $p2, $p3] = $petugasList;
        $wDefault = $wargaMap['_default'];
        $schedule = $this->kekeringanDummySchedule();

        $spec2026 = [
            // ── 5 Data Sampel Utama 2026 ────────────────────────────────────
            [
                'id'         => 'KKR261000001',
                'user'       => $wDefault,
                'desa'       => self::DESA_KALIWATES,
                'coord'      => [113.6758, -8.1815],
                'alamat'     => 'Jl. Hayam Wuruk Gg. III RT 02/RW 01, Kel. Kaliwates, Kec. Kaliwates',
                'deskripsi'  => 'Sumur warga mengering sejak dua minggu lalu. Sekitar 45 KK terdampak di RT 01–04. Air hanya tersedia pukul 05.00–07.00 WIB dengan debit sangat kecil.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                'id_petugas' => $p1->id,
                'status_srv' => 'valid',
                't_laporan'  => $schedule['KKR261000001']['laporan'],
                'fb_awal'    => ['id' => 'FBK261000001', 'jenis' => 'diterima', 'pesan' => 'Laporan telah diverifikasi. Tim lapangan segera ditugaskan untuk survei kondisi sumur warga.', 'time' => $schedule['KKR261000001']['feedback']],
                'survei'     => [
                    'id'      => 'SLK261000001',
                    'petugas' => $p1->id,
                    'kondisi' => 'Kritis',
                    'hasil'   => 'Debit sumur terukur 0,08 liter/detik. 3 dari 5 sumur pantauan sudah kering total. Warga mengandalkan air tangki keliling.',
                    'rekom'   => 'Droping air segera 5.000 liter per dua hari dan kajian sumur bor komunal.',
                    'time'    => $schedule['KKR261000001']['survei'],
                ],
                'fb_akhir'   => ['id' => 'FBK261000002', 'jenis' => 'diterima', 'pesan' => 'Hasil survei lapangan terverifikasi valid. Penyaluran bantuan air bersih disetujui.', 'lampiran' => self::STORAGE_SURAT_TUGAS_KEKERINGAN, 'time' => $schedule['KKR261000001']['survei']->copy()->addHours(2)],
            ],
            [
                'id'         => 'KKR261000002',
                'user'       => $wargaMap[self::DESA_SUMBERSARI],
                'desa'       => self::DESA_SUMBERSARI,
                'coord'      => [113.7248, -8.1748],
                'alamat'     => 'Jl. Mastrip Blok C RT 03/RW 05, Kel. Sumbersari, Kec. Sumbersari',
                'deskripsi'  => 'Sumur warga dan rumah kos di koridor timur Sumbersari mengalami penyusutan muka air drastis sejak akhir September. Sekitar 35 rumah kesulitan air bersih.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                't_laporan'  => $schedule['KKR261000002']['laporan'],
                'fb_awal'    => ['id' => 'FBK261000003', 'jenis' => 'diterima', 'pesan' => 'Laporan diterima. Surat tugas petugas lapangan sedang dipersiapkan.', 'time' => $schedule['KKR261000002']['feedback']],
            ],
            [
                'id'         => 'KKR261000003',
                'user'       => null, // Tamu publik Puger
                'nama'       => 'Hasan Basri',
                'hp'         => '085299001122',
                'desa'       => self::DESA_PUGER,
                'coord'      => [113.4755, -8.3620], // Daratan Puger Kulon Part 11
                'alamat'     => 'Dusun Krajan RT 05/RW 03, Desa Puger Kulon, Kec. Puger',
                'deskripsi'  => 'Air PDAM mati selama 3 hari berturut-turut di permukiman dekat muara.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                't_laporan'  => $schedule['KKR261000003']['laporan'],
                'fb_awal'    => ['id' => 'FBK261000004', 'jenis' => 'ditolak', 'pesan' => 'Laporan tidak dapat diproses karena gangguan distribusi PDAM merupakan kewenangan Perumdam Tirta Pandalungan, bukan bencana kekeringan BPBD.', 'time' => $schedule['KKR261000003']['feedback']],
            ],
            [
                'id'         => 'KKR261000004',
                'user'       => $wargaMap[self::DESA_SEMBORO],
                'desa'       => self::DESA_SEMBORO,
                'coord'      => [113.4430, -8.2065],
                'alamat'     => 'Dusun Semboro Kidul RT 02/RW 04, Desa Semboro, Kec. Semboro',
                'deskripsi'  => 'Lahan persawahan tadah hujan dan sumur warga di Semboro Kidul kekeringan sejak awal Oktober. Saluran irigasi tersier sudah kering sehingga petani kesulitan menyiram tanaman.',
                'foto'       => [self::STORAGE_KEKERINGAN_SAWAH],
                't_laporan'  => $schedule['KKR261000004']['laporan'],
            ],
            [
                'id'         => 'KKR261000005',
                'user'       => null, // Tamu publik Kencong
                'nama'       => 'Dewi Purwaningsih',
                'hp'         => '082199887766',
                'desa'       => self::DESA_KENCONG,
                'coord'      => [113.3742, -8.2768],
                'alamat'     => 'Dusun Krajan RT 02/RW 04, Desa Kencong, Kec. Kencong',
                'deskripsi'  => 'Permohonan droping air untuk 30 KK di Dusun Krajan. Tidak ada sumber air bersih dalam radius 2 km karena sumur gali sudah mengering.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                't_laporan'  => $schedule['KKR261000005']['laporan'],
            ],

            // ── 17 Data Tambahan 2026 (KKR261000006 s.d. KKR261000022) ────────
            [
                'id'         => 'KKR261000006',
                'user'       => null, // Tanpa akun (Hotspot Kencong #2)
                'nama'       => 'Supriyadi',
                'hp'         => '081399881122',
                'desa'       => self::DESA_KENCONG,
                'coord'      => [113.3712, -8.2738],
                'alamat'     => 'Dusun Pondok Waluh RT 04/RW 02, Desa Kencong, Kec. Kencong',
                'deskripsi'  => 'Debit air sumur gali turun drastis semenjak kemarau, pompa air warga sering menyedot pasir/lumpur. Sekitar 25 KK kekurangan air bersih.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                't_laporan'  => $this->dummyTimestamp(28, 10, 15, 10),
            ],
            [
                'id'         => 'KKR261000007',
                'user'       => $wargaMap[self::DESA_KENCONG],
                'desa'       => self::DESA_KENCONG,
                'coord'      => [113.3755, -8.2720],
                'alamat'     => 'Dusun Krajan Timur, Desa Kencong, Kec. Kencong',
                'deskripsi'  => 'Air susah tolong dibantu secepatnya ya min', // Deskripsi tidak jelas
                'foto'       => [self::STORAGE_KEKERINGAN_TANAH],
                't_laporan'  => $this->dummyTimestamp(27, 14, 20, 5),
                'fb_awal'    => ['id' => 'FBK261000005', 'jenis' => 'ditolak', 'pesan' => 'Laporan ditolak: deskripsi terlalu singkat dan tidak jelas (tidak memuat lokasi RT/RW spesifik, penyebab gangguan air, maupun perkiraan jumlah KK terdampak).', 'time' => $this->dummyTimestamp(27, 17, 10, 0)],
            ],
            [
                'id'         => 'KKR261000008',
                'user'       => $wargaMap[self::DESA_KARANGREJO], // Karangrejo Gumukmas (sawah kering selatan)
                'desa'       => self::DESA_KARANGREJO,
                'coord'      => [113.4352, -8.3238],
                'alamat'     => 'Dusun Kebonan RT 03/RW 02, Desa Karangrejo, Kec. Gumukmas',
                'deskripsi'  => 'Kekeringan melanda lahan pertanian seluas 18 hektar di Karangrejo Gumukmas. Saluran sekunder kering kerontang sejak 3 minggu.',
                'foto'       => [self::STORAGE_KEKERINGAN_SAWAH],
                't_laporan'  => $this->dummyTimestamp(26, 9, 30, 0),
                'fb_awal'    => ['id' => 'FBK261000006', 'jenis' => 'diterima', 'pesan' => 'Lolos verifikasi screening awal. Menunggu antrean penugasan petugas lapangan.', 'time' => $this->dummyTimestamp(26, 13, 0, 0)],
            ],
            [
                'id'         => 'KKR261000009',
                'user'       => $wargaMap[self::DESA_PUGER],
                'desa'       => self::DESA_PUGER,
                'coord'      => [113.4712, -8.3652], // Daratan Puger Kulon Part 11
                'alamat'     => 'Dusun Mandaran RT 03/RW 06, Desa Puger Kulon, Kec. Puger',
                'deskripsi'  => 'Sumur bor warga mengeluarkan air berbau payau dan asin akibat intrusi air laut saat puncak kemarau. Sekitar 60 KK kesulitan air minum.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                'id_petugas' => $p2->id,
                't_laporan'  => $this->dummyTimestamp(25, 11, 0, 0),
                'fb_awal'    => ['id' => 'FBK261000007', 'jenis' => 'diterima', 'pesan' => 'Laporan diverifikasi. Surat penugasan diterbitkan untuk Petugas Agus Pratama.', 'time' => $this->dummyTimestamp(25, 14, 30, 0)],
            ],
            [
                'id'         => 'KKR261000010',
                'user'       => $wargaMap[self::DESA_TUGUSARI],
                'desa'       => self::DESA_TUGUSARI,
                'coord'      => [113.5415, -8.1685], // ~370m selatan Embung Sumber Biyu (-8.1652, 113.5421)
                'alamat'     => 'Dusun Krajan Timur RT 01/RW 02 (Dekat Embung), Desa Tugusari, Kec. Bangsalsari',
                'deskripsi'  => 'Air di dusun kami berkurang, warga meminta bantuan kirim tangki air setiap hari.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                'id_petugas' => $p1->id,
                'status_srv' => 'tidak_valid', // DITOLAK PASCA SURVEI: DEKAT EMBUNG SUMBER BIYU & TIDAK TERJADI KEKERINGAN
                't_laporan'  => $this->dummyTimestamp(24, 8, 45, 0),
                'fb_awal'    => ['id' => 'FBK261000008', 'jenis' => 'diterima', 'pesan' => 'Laporan diterima untuk verifikasi lapangan oleh Petugas Budi Santoso.', 'time' => $this->dummyTimestamp(24, 11, 20, 0)],
                'survei'     => [
                    'id'      => 'SLK261000002',
                    'petugas' => $p1->id,
                    'kondisi' => 'Ringan',
                    'hasil'   => 'Pengecekan langsung di 8 sumur warga bersama kepala dusun menunjukkan muka air tanah masih 4–6 meter dengan debit normal (0,55 liter/detik). Embung Sumber Biyu tepat di sebelah utara lokasi masih terisi penuh air baku.',
                    'rekom'   => 'Tidak direkomendasikan bantuan droping air darurat karena sumber air warga & embung sekitar masih mencukupi.',
                    'time'    => $this->dummyTimestamp(22, 10, 15, 0),
                ],
                'fb_akhir'   => ['id' => 'FBK261000009', 'jenis' => 'ditolak', 'pesan' => 'Berdasarkan hasil survei lapangan resmi, wilayah tersebut TIDAK TERJADI KEKERINGAN karena Embung Sumber Biyu dan sumur warga masih mencukupi. Permohonan ditolak.', 'time' => $this->dummyTimestamp(22, 15, 0, 0)],
            ],
            [
                'id'         => 'KKR261000011',
                'user'       => null, // Tamu publik Semboro (ACC Valid)
                'nama'       => 'Bambang Sugeng',
                'hp'         => '085311223344',
                'desa'       => self::DESA_SEMBORO,
                'coord'      => [113.4418, -8.2135],
                'alamat'     => 'Dusun Babatan RT 04/RW 01, Desa Semboro, Kec. Semboro',
                'deskripsi'  => 'Lahan jagung seluas 15 hektar di Dusun Babatan Semboro mengalami kekeringan ekstrem, tanah retak-retak hingga 10 cm. Petani membutuhkan pompa irigasi darurat.',
                'foto'       => [self::STORAGE_KEKERINGAN_TANAH],
                'id_petugas' => $p3->id,
                'status_srv' => 'valid',
                't_laporan'  => $this->dummyTimestamp(23, 13, 10, 0),
                'fb_awal'    => ['id' => 'FBK261000010', 'jenis' => 'diterima', 'pesan' => 'Laporan disetujui untuk asesmen darurat pertanian.', 'time' => $this->dummyTimestamp(23, 16, 0, 0)],
                'survei'     => [
                    'id'      => 'SLK261000003',
                    'petugas' => $p3->id,
                    'kondisi' => 'Berat',
                    'hasil'   => 'Tanah persawahan mengalami retak parah hingga kedalaman 10 cm. Saluran tersier kering total, 15 ha tanaman jagung terancam gagal panen.',
                    'rekom'   => 'Penyaluran pompa air mobile dan koordinasi jadwal suplesi dari DAM sekunder.',
                    'time'    => $this->dummyTimestamp(21, 9, 40, 0),
                ],
                'fb_akhir'   => ['id' => 'FBK261000011', 'jenis' => 'diterima', 'pesan' => 'Hasil survei lapangan terverifikasi valid. Penyaluran pompa darurat disetujui.', 'lampiran' => self::STORAGE_SURAT_TUGAS_KEKERINGAN, 'time' => $this->dummyTimestamp(21, 14, 15, 0)],
            ],
            [
                'id'         => 'KKR261000012',
                'user'       => $wargaMap[self::DESA_BALUNG_LOR],
                'desa'       => self::DESA_BALUNG_LOR,
                'coord'      => [113.5355, -8.2712],
                'alamat'     => 'Jl. Puger Gg. II RT 02/RW 03, Desa Balung Lor, Kec. Balung',
                'deskripsi'  => 'Kekeringan parah di lingkungan barat Balung Lor. Sumur gali sedalam 12 meter kering total sejak awal bulan, 38 KK terpaksa membeli air galon untuk masak.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                'id_petugas' => $p2->id,
                'status_srv' => 'valid',
                't_laporan'  => $this->dummyTimestamp(22, 10, 0, 0),
                'fb_awal'    => ['id' => 'FBK261000012', 'jenis' => 'diterima', 'pesan' => 'Laporan diverifikasi untuk asesmen petugas Agus Pratama.', 'time' => $this->dummyTimestamp(22, 13, 30, 0)],
                'survei'     => [
                    'id'      => 'SLK261000004',
                    'petugas' => $p2->id,
                    'kondisi' => 'Kritis',
                    'hasil'   => 'Muka air tanah turun di bawah dasar sumur gali. Cadangan air domestik warga habis.',
                    'rekom'   => 'Droping air bersih rutin 5.000 liter per 3 hari.',
                    'time'    => $this->dummyTimestamp(20, 11, 20, 0),
                ],
                'fb_akhir'   => ['id' => 'FBK261000013', 'jenis' => 'diterima', 'pesan' => 'Disetujui untuk penjadwalan armada tangki air BPBD.', 'lampiran' => self::STORAGE_SURAT_TUGAS_KEKERINGAN, 'time' => $this->dummyTimestamp(20, 15, 45, 0)],
            ],
            [
                'id'         => 'KKR261000013',
                'user'       => null, // Tamu dengan deskripsi tidak jelas (untuk ditolak admin)
                'nama'       => 'Slamet Hariyanto',
                'hp'         => '081355667788',
                'desa'       => self::DESA_BALUNG_LOR,
                'coord'      => [113.5415, -8.2688],
                'alamat'     => 'Desa Balung Lor, Kec. Balung',
                'deskripsi'  => 'kering air mati pokoknya butuh bantuan sekarang', // Kalimat tidak jelas
                'foto'       => [self::STORAGE_KEKERINGAN_TANAH],
                't_laporan'  => $this->dummyTimestamp(20, 15, 30, 0),
                'fb_awal'    => ['id' => 'FBK261000014', 'jenis' => 'ditolak', 'pesan' => 'Laporan ditolak. Keterangan laporan tidak jelas serta belum menyertakan rincian RT/RW, kondisi sumber air, dan jumlah warga terdampak.', 'time' => $this->dummyTimestamp(20, 18, 0, 0)],
            ],
            [
                'id'         => 'KKR261000014',
                'user'       => $wargaMap[self::DESA_TUGUSARI],
                'desa'       => self::DESA_TUGUSARI,
                'coord'      => [113.5325, -8.1858], // Permukiman Tugusari Kulon (jauh dari embung)
                'alamat'     => 'Dusun Tugusari Kulon RT 04/RW 05, Desa Tugusari, Kec. Bangsalsari',
                'deskripsi'  => 'Sumber mata air lereng permukiman Tugusari Kulon mengalami penurunan debit hingga 80%. Warga antre air dari pagi hingga malam.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                'id_petugas' => $p1->id,
                't_laporan'  => $this->dummyTimestamp(18, 9, 15, 0),
                'fb_awal'    => ['id' => 'FBK261000015', 'jenis' => 'diterima', 'pesan' => 'Laporan diverifikasi. Ditugaskan ke Petugas Budi Santoso untuk pemeriksaan lapangan.', 'time' => $this->dummyTimestamp(18, 12, 45, 0)],
            ],
            [
                'id'         => 'KKR261000015',
                'user'       => null,
                'nama'       => 'Ahmad Fauzi',
                'hp'         => '081233998877',
                'desa'       => self::DESA_PATRANG,
                'coord'      => [113.7125, -8.1435],
                'alamat'     => 'Jl. Tegal Batu RT 03/RW 04, Kel. Patrang, Kec. Patrang',
                'deskripsi'  => 'Kekeringan sumur resapan warga di kawasan perbukitan Patrang, 50 KK terdampak kekurangan air bersih.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                'id_petugas' => $p3->id,
                // STATUS = 'dalam_survei' (Sudah ada survei_lapangan, BELUM ada keputusan_akhir -> siap uji /feedback tahap keputusan_akhir!)
                't_laporan'  => $this->dummyTimestamp(17, 14, 0, 0),
                'fb_awal'    => ['id' => 'FBK261000016', 'jenis' => 'diterima', 'pesan' => 'Lolos verifikasi screening awal. Petugas Hendra Wijaya ditugaskan ke lokasi.', 'time' => $this->dummyTimestamp(17, 16, 30, 0)],
                'survei'     => [
                    'id'      => 'SLK261000005',
                    'petugas' => $p3->id,
                    'kondisi' => 'Sedang',
                    'hasil'   => 'Debit sumur turun menjadi 0,15 liter/detik dan air agak keruh. Membutuhkan tandon umum sementara.',
                    'rekom'   => 'Pemasangan 2 unit tandon air kapasitas 2.000 liter dan pengisian berkala.',
                    'time'    => $this->dummyTimestamp(15, 10, 20, 0),
                ],
            ],
            [
                'id'         => 'KKR261000016',
                'user'       => $wargaMap[self::DESA_ARJASA],
                'desa'       => self::DESA_ARJASA,
                'coord'      => [113.7458, -8.1178],
                'alamat'     => 'Dusun Krajan RT 02/RW 01, Desa Arjasa, Kec. Arjasa',
                'deskripsi'  => 'Saluran irigasi tersier Desa Arjasa menyusut drastis, debit air tinggal 5 liter/detik untuk melayani 30 hektar sawah padi.',
                'foto'       => [self::STORAGE_KEKERINGAN_SAWAH],
                't_laporan'  => $this->dummyTimestamp(15, 8, 30, 0),
            ],
            [
                'id'         => 'KKR261000017',
                'user'       => $wargaMap[self::DESA_JENGGAWAH],
                'desa'       => self::DESA_JENGGAWAH,
                'coord'      => [113.6625, -8.2608],
                'alamat'     => 'Jl. Raya Jenggawah No. 8 RT 01/RW 02, Desa Jenggawah, Kec. Jenggawah',
                'deskripsi'  => 'Lahan sawah kekurangan air, kami minta kirim tangki air segera.',
                'foto'       => [self::STORAGE_KEKERINGAN_SAWAH],
                'id_petugas' => $p1->id,
                'status_srv' => 'tidak_valid', // DITOLAK PASCA SURVEI: DAM JENGGAWAH MASIH LANCAR
                't_laporan'  => $this->dummyTimestamp(13, 11, 20, 0),
                'fb_awal'    => ['id' => 'FBK261000017', 'jenis' => 'diterima', 'pesan' => 'Pemeriksaan lokasi oleh Petugas Budi Santoso dijadwalkan.', 'time' => $this->dummyTimestamp(13, 14, 0, 0)],
                'survei'     => [
                    'id'      => 'SLK261000006',
                    'petugas' => $p1->id,
                    'kondisi' => 'Ringan',
                    'hasil'   => 'Pengecekan lapangan membuktikan pintu air DAM Jenggawah masih mengalirkan giliran air normal setiap 3 hari dan Embung Limbungsari di utara masih aktif.',
                    'rekom'   => 'Tidak diperlukan intervensi droping air darurat. Cukup koordinasi jadwal gilir HIPPA.',
                    'time'    => $this->dummyTimestamp(11, 13, 45, 0),
                ],
                'fb_akhir'   => ['id' => 'FBK261000018', 'jenis' => 'ditolak', 'pesan' => 'Survei lapangan membuktikan pasokan irigasi teknis DAM Jenggawah masih berfungsi normal dan TIDAK TERJADI KEKERINGAN kritis.', 'time' => $this->dummyTimestamp(11, 16, 15, 0)],
            ],
            [
                'id'         => 'KKR261000018',
                'user'       => $wargaMap[self::DESA_KALISAT],
                'desa'       => self::DESA_KALISAT,
                'coord'      => [113.8108, -8.1252],
                'alamat'     => 'Jl. Stasiun Kalisat No. 20 RT 02/RW 04, Desa Kalisat, Kec. Kalisat',
                'deskripsi'  => 'Sumur bor umum di lingkungan Pasar Kalisat mati total sejak 10 hari lalu, warga kesulitan memenuhi kebutuhan MCK harian.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                't_laporan'  => $this->dummyTimestamp(12, 16, 45, 0),
                'fb_awal'    => ['id' => 'FBK261000019', 'jenis' => 'diterima', 'pesan' => 'Screening awal diterima, menunggu penunjukan petugas lapangan.', 'time' => $this->dummyTimestamp(12, 19, 0, 0)],
            ],
            [
                'id'         => 'KKR261000019',
                'user'       => $wargaMap[self::DESA_MAYANG],
                'desa'       => self::DESA_MAYANG,
                'coord'      => [113.7845, -8.1915],
                'alamat'     => 'Jl. Raung No. 5, Desa Mayang, Kec. Mayang',
                'deskripsi'  => 'tolong kering butuh air cepat di sini gak ada air sama sekali', // MENUNGGU — Kalimat tidak jelas (siap diuji admin tolak!)
                'foto'       => [self::STORAGE_KEKERINGAN_TANAH],
                't_laporan'  => $this->dummyTimestamp(10, 10, 10, 0),
            ],
            [
                'id'         => 'KKR261000020',
                'user'       => $wargaMap[self::DESA_SIDOMULYO],
                'desa'       => self::DESA_SIDOMULYO,
                'coord'      => [113.9045, -8.2432], // Koridor permukiman barat Sidomulyo Silo (BUKAN hutan Raung)
                'alamat'     => 'Dusun Garahan Kidul RT 03/RW 02, Desa Sidomulyo, Kec. Silo',
                'deskripsi'  => 'Mata air pegunungan warga Sidomulyo mengalami kekeringan ekstrem, 85 KK di dusun terpencil harus mengambil air sejauh 2,5 km.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                'id_petugas' => $p2->id,
                'status_srv' => 'valid',
                't_laporan'  => $this->dummyTimestamp(8, 13, 40, 0),
                'fb_awal'    => ['id' => 'FBK261000020', 'jenis' => 'diterima', 'pesan' => 'Laporan diverifikasi untuk penanganan tanggap darurat.', 'time' => $this->dummyTimestamp(8, 16, 10, 0)],
                'survei'     => [
                    'id'      => 'SLK261000007',
                    'petugas' => $p2->id,
                    'kondisi' => 'Kritis',
                    'hasil'   => 'Mata air primer kering total; sumber air sekunder berada 2,5 km di lembah berbatu.',
                    'rekom'   => 'Pengadaan pipa darurat HDPE 2 inci sepanjang 1,5 km serta bantuan tangki air mingguan.',
                    'time'    => $this->dummyTimestamp(6, 11, 0, 0),
                ],
                'fb_akhir'   => ['id' => 'FBK261000021', 'jenis' => 'diterima', 'pesan' => 'Disetujui bantuan pipanisasi darurat dan droping air bersih.', 'lampiran' => self::STORAGE_SURAT_TUGAS_KEKERINGAN, 'time' => $this->dummyTimestamp(6, 15, 20, 0)],
            ],
            [
                'id'         => 'KKR261000021',
                'user'       => $wargaMap[self::DESA_PANDUMAN], // Panduman Jelbuk (hotspot kekeringan Jember utara!)
                'desa'       => self::DESA_PANDUMAN,
                'coord'      => [113.7432, -8.0832], // Doplang Lor, Panduman
                'alamat'     => 'Dusun Doplang Lor RT 02/RW 03, Desa Panduman, Kec. Jelbuk',
                'deskripsi'  => 'Sumur warga di perbukitan Doplang Lor kering total selama musim kemarau. Sekitar 70 KK kesulitan air untuk masak dan ternak.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                'id_petugas' => $p2->id,
                // STATUS = 'dalam_survei' (Survei masuk, menunggu ACC final admin)
                't_laporan'  => $this->dummyTimestamp(5, 9, 0, 0),
                'fb_awal'    => ['id' => 'FBK261000022', 'jenis' => 'diterima', 'pesan' => 'Screening awal lolos. Petugas Agus Pratama meninjau lokasi hotspot Panduman.', 'time' => $this->dummyTimestamp(5, 11, 30, 0)],
                'survei'     => [
                    'id'      => 'SLK261000008',
                    'petugas' => $p2->id,
                    'kondisi' => 'Kritis',
                    'hasil'   => 'Topografi perbukitan batu kapur/padas menyebabkan sumur gali sedalam 15m mengering total pada puncak kemarau.',
                    'rekom'   => 'Prioritas droping air 5.000 liter per 2 hari untuk 70 KK Dusun Doplang Lor.',
                    'time'    => $this->dummyTimestamp(3, 14, 15, 0),
                ],
            ],
            [
                'id'         => 'KKR261000022',
                'user'       => null, // Tanpa akun (Sumberwaru Sukowono - karena ratna.nonaktif diblokir)
                'nama'       => 'Nur Sholeh',
                'hp'         => '081288990011',
                'desa'       => self::DESA_SUMBERWARU,
                'coord'      => [113.8165, -8.0862],
                'alamat'     => 'Dusun Krajan Tengah RT 01/RW 02, Desa Sumberwaru, Kec. Sukowono',
                'deskripsi'  => 'Saluran irigasi tersier Desa Sumberwaru mengering, lahan tanaman tembakau seluas 10 hektar mulai layu akibat kemarau.',
                'foto'       => [self::STORAGE_KEKERINGAN_SAWAH],
                'id_petugas' => $p3->id,
                't_laporan'  => $this->dummyTimestamp(3, 14, 15, 0),
                'fb_awal'    => ['id' => 'FBK261000023', 'jenis' => 'diterima', 'pesan' => 'Laporan diterima. Surat tugas diterbitkan untuk Petugas Hendra Wijaya.', 'time' => $this->dummyTimestamp(3, 17, 0, 0)],
            ],
        ];

        foreach ($spec2026 as $row) {
            $this->persistKekeringanEntry($row, $admin);
        }

        $this->seedSampelKekeringan2025($admin, $petugasList);
        $this->command?->info('Laporan kekeringan: seluruh 29 data (2026 & 2025) terverifikasi & sinkron secara logis.');
    }

    /**
     * 7 Data Arsip Tahun 2025 (KKR251000001 s.d. KKR251000007).
     * Seluruh pelapor dibuat anonim/publik (id_user = null) dengan nama & kontak warga setempat
     * agar tidak terjadi kontradiksi kronologis dengan akun yang baru dibuat tahun 2026.
     *
     * @param array<int, User> $petugasList
     */
    private function seedSampelKekeringan2025(User $admin, array $petugasList): void
    {
        [$p1, $p2, $p3] = $petugasList;

        $spec2025 = [
            [
                'id'         => 'KKR251000001',
                'user'       => null,
                'nama'       => 'Suharto',
                'hp'         => '081234561001',
                'desa'       => self::DESA_KALIWATES,
                'coord'      => [113.6790, -8.1828],
                'alamat'     => 'Jl. Sultan Agung Gg. II RT 04/RW 02, Kel. Kaliwates, Kec. Kaliwates (Arsip 2025)',
                'deskripsi'  => '[Arsip 2025] Kekeringan musiman di kawasan Kaliwates menyebabkan debit sumur warga menurun drastis.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                'id_petugas' => $p1->id,
                'status_srv' => 'valid',
                't_laporan'  => $this->dummyTimestampDate(2025, 10, 14, 9, 20, 15),
                'fb_awal'    => ['id' => 'FBK251000001', 'jenis' => 'diterima', 'pesan' => '[Arsip 2025] Laporan diterima dan tim lapangan ditugaskan melakukan asesmen.', 'time' => $this->dummyTimestampDate(2025, 10, 14, 14, 10, 0)],
                'survei'     => [
                    'id'      => 'SLK251000001',
                    'petugas' => $p1->id,
                    'kondisi' => 'Berat',
                    'hasil'   => '[Arsip 2025] Sumur warga mengalami penurunan muka air hingga 14 meter.',
                    'rekom'   => 'Penyaluran air bersih darurat 4.000 liter.',
                    'time'    => $this->dummyTimestampDate(2025, 10, 16, 10, 45, 30),
                ],
                'fb_akhir'   => ['id' => 'FBK251000002', 'jenis' => 'diterima', 'pesan' => '[Arsip 2025] Hasil survei valid dan distribusi tangki air selesai disalurkan.', 'lampiran' => self::STORAGE_SURAT_TUGAS_KEKERINGAN, 'time' => $this->dummyTimestampDate(2025, 10, 16, 15, 0, 0)],
            ],
            [
                'id'         => 'KKR251000002',
                'user'       => null,
                'nama'       => 'Tukiman',
                'hp'         => '081234561002',
                'desa'       => self::DESA_SEMBORO,
                'coord'      => [113.4465, -8.2015],
                'alamat'     => 'Dusun Semboro Pasar RT 01/RW 03, Desa Semboro, Kec. Semboro (Arsip 2025)',
                'deskripsi'  => '[Arsip 2025] Lahan persawahan padi di Semboro mengalami kekeringan pada masa tanam kedua.',
                'foto'       => [self::STORAGE_KEKERINGAN_SAWAH],
                'id_petugas' => $p1->id,
                'status_srv' => 'valid',
                't_laporan'  => $this->dummyTimestampDate(2025, 10, 16, 8, 30, 0),
                'fb_awal'    => ['id' => 'FBK251000003', 'jenis' => 'diterima', 'pesan' => '[Arsip 2025] Laporan diverifikasi untuk survei lapangan.', 'time' => $this->dummyTimestampDate(2025, 10, 16, 11, 0, 0)],
                'survei'     => [
                    'id'      => 'SLK251000002',
                    'petugas' => $p1->id,
                    'kondisi' => 'Berat',
                    'hasil'   => '[Arsip 2025] Irigasi tersier mengering, retakan tanah terlihat luas.',
                    'rekom'   => 'Pompanisasi darurat dari saluran induk.',
                    'time'    => $this->dummyTimestampDate(2025, 10, 18, 10, 30, 0),
                ],
                'fb_akhir'   => ['id' => 'FBK251000004', 'jenis' => 'diterima', 'pesan' => '[Arsip 2025] Laporan diterima dan bantuan pompa pertanian disalurkan.', 'lampiran' => self::STORAGE_SURAT_TUGAS_KEKERINGAN, 'time' => $this->dummyTimestampDate(2025, 10, 18, 14, 0, 0)],
            ],
            [
                'id'         => 'KKR251000003',
                'user'       => null,
                'nama'       => 'Mulyono',
                'hp'         => '081234561003',
                'desa'       => self::DESA_PUGER,
                'coord'      => [113.4738, -8.3672], // Daratan Puger Kulon Part 11
                'alamat'     => 'Dusun Mandaran Selatan RT 02/RW 05, Desa Puger Kulon, Kec. Puger (Arsip 2025)',
                'deskripsi'  => '[Arsip 2025] Krisis air bersih di pesisir Puger Kulon, sumur payau akibat intrusi air laut saat kemarau.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                'id_petugas' => $p2->id,
                'status_srv' => 'valid',
                't_laporan'  => $this->dummyTimestampDate(2025, 10, 19, 10, 15, 0),
                'fb_awal'    => ['id' => 'FBK251000005', 'jenis' => 'diterima', 'pesan' => '[Arsip 2025] Laporan diteruskan untuk pemeriksaan lapangan pesisir.', 'time' => $this->dummyTimestampDate(2025, 10, 19, 13, 0, 0)],
                'survei'     => [
                    'id'      => 'SLK251000003',
                    'petugas' => $p2->id,
                    'kondisi' => 'Kritis',
                    'hasil'   => '[Arsip 2025] Salinitas air sumur mencapai 4 ppt, tidak layak konsumsi.',
                    'rekom'   => 'Droping air bersih tangki 8.000 liter per minggu.',
                    'time'    => $this->dummyTimestampDate(2025, 10, 21, 9, 45, 0),
                ],
                'fb_akhir'   => ['id' => 'FBK251000006', 'jenis' => 'diterima', 'pesan' => '[Arsip 2025] Terverifikasi valid dan masuk jadwal droping rutin 2025.', 'lampiran' => self::STORAGE_SURAT_TUGAS_KEKERINGAN, 'time' => $this->dummyTimestampDate(2025, 10, 21, 14, 30, 0)],
            ],
            [
                'id'         => 'KKR251000004',
                'user'       => null,
                'nama'       => 'Karsono',
                'hp'         => '081234561004',
                'desa'       => self::DESA_KENCONG,
                'coord'      => [113.3688, -8.2795], // Kencong dekat saluran Kali Tanggul / Bondoyudo
                'alamat'     => 'Dusun Krajan Barat RT 01/RW 06, Desa Kencong, Kec. Kencong (Arsip 2025)',
                'deskripsi'  => '[Arsip 2025] Permohonan air bersih diajukan warga sekitar bantaran saluran induk Kencong.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                'id_petugas' => $p3->id,
                'status_srv' => 'tidak_valid',
                't_laporan'  => $this->dummyTimestampDate(2025, 10, 22, 11, 45, 0),
                'fb_awal'    => ['id' => 'FBK251000007', 'jenis' => 'diterima', 'pesan' => '[Arsip 2025] Laporan diverifikasi untuk pengecekan lapangan.', 'time' => $this->dummyTimestampDate(2025, 10, 22, 15, 0, 0)],
                'survei'     => [
                    'id'      => 'SLK251000004',
                    'petugas' => $p3->id,
                    'kondisi' => 'Ringan',
                    'hasil'   => '[Arsip 2025] Debit sumur warga dekat bantaran saluran masih normal 0,6 l/s. Tidak terjadi kekeringan signifikan.',
                    'rekom'   => 'Tidak memerlukan droping air darurat.',
                    'time'    => $this->dummyTimestampDate(2025, 10, 24, 10, 15, 0),
                ],
                'fb_akhir'   => ['id' => 'FBK251000008', 'jenis' => 'ditolak', 'pesan' => '[Arsip 2025] Berdasarkan survei lapangan, wilayah TIDAK TERJADI KEKERINGAN karena sumber air masih mencukupi. Laporan ditolak.', 'time' => $this->dummyTimestampDate(2025, 10, 24, 14, 0, 0)],
            ],
            [
                'id'         => 'KKR251000005',
                'user'       => null,
                'nama'       => 'Kasmin',
                'hp'         => '081234561005',
                'desa'       => self::DESA_SUCO,
                'coord'      => [113.7445, -8.2575], // Pliangan, Suco Mumbulsari
                'alamat'     => 'Dusun Pliangan RT 03/RW 02, Desa Suco, Kec. Mumbulsari (Arsip 2025)',
                'deskripsi'  => '[Arsip 2025] Permohonan bantuan air bersih untuk permukiman perbukitan Dusun Pliangan.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                't_laporan'  => $this->dummyTimestampDate(2025, 10, 25, 14, 0, 0),
                'fb_awal'    => ['id' => 'FBK251000009', 'jenis' => 'diterima', 'pesan' => '[Arsip 2025] Lolos verifikasi administrasi awal.', 'time' => $this->dummyTimestampDate(2025, 10, 25, 16, 30, 0)],
            ],
            [
                'id'         => 'KKR251000006',
                'user'       => null,
                'nama'       => 'Supardi',
                'hp'         => '081234561006',
                'desa'       => self::DESA_BALUNG_LOR,
                'coord'      => [113.5432, -8.2715],
                'alamat'     => 'Desa Balung Lor, Kec. Balung (Arsip 2025)',
                'deskripsi'  => '[Arsip 2025] butuh air tolong kirim', // Kalimat tidak jelas
                'foto'       => [self::STORAGE_KEKERINGAN_TANAH],
                't_laporan'  => $this->dummyTimestampDate(2025, 10, 27, 9, 10, 0),
                'fb_awal'    => ['id' => 'FBK251000010', 'jenis' => 'ditolak', 'pesan' => '[Arsip 2025] Laporan ditolak karena deskripsi keluhan tidak jelas dan informasi lokasi RT/RW tidak lengkap.', 'time' => $this->dummyTimestampDate(2025, 10, 27, 13, 0, 0)],
            ],
            [
                'id'         => 'KKR251000007',
                'user'       => null,
                'nama'       => 'Hadi Suwito',
                'hp'         => '081233449988',
                'desa'       => self::DESA_KALISAT,
                'coord'      => [113.8092, -8.1225],
                'alamat'     => 'Lingkungan Pasar RT 04/RW 01, Desa Kalisat, Kec. Kalisat (Arsip 2025)',
                'deskripsi'  => '[Arsip 2025] Penurunan muka air sumur gali di kawasan Pasar Kalisat saat puncak kemarau.',
                'foto'       => [self::STORAGE_KEKERINGAN_SUMUR],
                't_laporan'  => $this->dummyTimestampDate(2025, 10, 29, 13, 20, 0),
            ],
        ];

        foreach ($spec2025 as $row) {
            $this->persistKekeringanEntry($row, $admin, isArchive2025: true);
        }
    }

    private function persistKekeringanEntry(array $row, User $admin, bool $isArchive2025 = false): void
    {
        $id = $row['id'];
        $idDesa = self::ensureDesaPumExists($row['desa']);
        $coord = $this->ensureUniqueValidCoordinate($idDesa, $row['coord'][0], $row['coord'][1]);

        /** @var User|null $user */
        $user = $row['user'] ?? null;
        $namaPelapor = $row['nama'] ?? ($user?->nama_panjang);
        $kontakPelapor = $row['hp'] ?? ($user?->no_hp);
        $waktuLaporan = $row['t_laporan'];

        $payload = [
            'id_user'                   => $user?->id,
            'id_desa'                   => $idDesa,
            'nama_pelapor'              => $namaPelapor,
            'kontak_pelapor'            => $kontakPelapor,
            'deskripsi'                 => $row['deskripsi'],
            'alamat_lokasi'             => $row['alamat'],
            'foto'                      => $this->toPgArrayLiteral(! empty($row['foto']) ? (array) $row['foto'] : [self::STORAGE_KEKERINGAN_SUMUR]),
            'status_berdasarkan_survei' => $row['status_srv'] ?? null,
            'lokasi'                    => DB::raw("ST_SetSRID(ST_MakePoint({$coord[0]}, {$coord[1]}), 4326)"),
            'tanggal_pelaporan'         => $waktuLaporan->toDateString(),
            'created_at'                => $waktuLaporan,
            'updated_at'                => $waktuLaporan,
        ];

        if (DB::table('laporan_kekeringan')->where('id', $id)->exists()) {
            DB::table('laporan_kekeringan')->where('id', $id)->update($payload);
        } else {
            DB::table('laporan_kekeringan')->insert(array_merge(['id' => $id], $payload));
        }

        $this->syncSeededPivotPetugas(
            'laporan_kekeringan_petugas',
            $id,
            $row['id_petugas'] ?? null,
            $admin->id,
            $waktuLaporan
        );

        // Rekonsiliasi anak record (feedback & survei) hanya untuk ID dummy terkelola ini
        // agar tidak duplikat antara run lama (random ID) dan run baru (deterministic ID).
        $expectedFbkIds = [];
        foreach (['fb_awal', 'fb_akhir'] as $k) {
            if (! empty($row[$k]['id'])) {
                $expectedFbkIds[] = $row[$k]['id'];
            }
        }
        DB::table('feedback_laporan')
            ->where('id_laporan', $id)
            ->when(! empty($expectedFbkIds), fn ($q) => $q->whereNotIn('id', $expectedFbkIds))
            ->delete();

        foreach (['fb_awal' => 'screening_awal', 'fb_akhir' => 'keputusan_akhir'] as $key => $tahap) {
            if (empty($row[$key])) {
                continue;
            }
            $fb = $row[$key];
            $lampiranPath = $fb['jenis'] === 'ditolak'
                ? null
                : ($fb['lampiran'] ?? (
                    $key === 'fb_awal' && $fb['jenis'] === 'diterima' && ! empty($row['id_petugas'])
                        ? self::STORAGE_SURAT_TUGAS_KEKERINGAN
                        : null
                ));
            $lampiran = $lampiranPath ? json_encode([$lampiranPath]) : null;
            $fbPayload = [
                'id_laporan'     => $id,
                'id_validator'   => $admin->id,
                'tahap_feedback' => $tahap,
                'jenis_feedback' => $fb['jenis'],
                'pesan_feedback' => $fb['pesan'],
                'lampiran'       => $lampiran,
                'created_at'     => $fb['time'],
                'updated_at'     => $fb['time'],
            ];
            if (DB::table('feedback_laporan')->where('id', $fb['id'])->exists()) {
                DB::table('feedback_laporan')->where('id', $fb['id'])->update($fbPayload);
            } else {
                DB::table('feedback_laporan')->insert(array_merge(['id' => $fb['id']], $fbPayload));
            }
        }

        $expectedSlkId = $row['survei']['id'] ?? null;
        DB::table('survei_lapangan')
            ->where('id_laporan', $id)
            ->when($expectedSlkId !== null, fn ($q) => $q->where('id', '!=', $expectedSlkId))
            ->delete();

        if (! empty($row['survei'])) {
            $sv = $row['survei'];
            $svPayload = [
                'id_laporan'         => $id,
                'id_petugas'         => $sv['petugas'],
                'tanggal_survei'     => $sv['time']->toDateString(),
                'kondisi_kekeringan' => $sv['kondisi'],
                'hasil_survei'       => $sv['hasil'],
                'rekomendasi'        => $sv['rekom'],
                'dokumentasi'        => $isArchive2025 ? self::STORAGE_SURVEI_LAPANGAN_2025 : self::STORAGE_SURVEI_LAPANGAN_2026,
                'lokasi'             => DB::raw("ST_SetSRID(ST_MakePoint({$coord[0]}, {$coord[1]}), 4326)"),
                'created_at'         => $sv['time'],
                'updated_at'         => $sv['time'],
            ];
            if (DB::table('survei_lapangan')->where('id', $sv['id'])->exists()) {
                DB::table('survei_lapangan')->where('id', $sv['id'])->update($svPayload);
            } else {
                DB::table('survei_lapangan')->insert(array_merge(['id' => $sv['id']], $svPayload));
            }
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // DROPING AIR (15 data 2026 + 5 data arsip 2025 = 20 data)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * @param array<string, User> $wargaMap
     * @param array<int, User>    $petugasList
     */
    private function seedDropingAir(User $admin, array $wargaMap, User $arsipWarga, array $petugasList): void
    {
        [$p1, $p2, $p3] = $petugasList;
        $wDefault = $wargaMap['_default'];
        $schedule = $this->dropingAirDummySchedule();

        $spec2026 = [
            [
                'id'     => 'DRP261000001',
                'user'   => $wDefault,
                'desa'   => self::DESA_KALIWATES,
                'coord'  => [113.6738, -8.1802],
                'status' => 'SP03',
                'tujuan' => 'TDA01',
                'vol'    => 5000.00,
                'petugas'=> $p1->id,
                'alamat' => 'Lapangan Jl. Gajah Mada RT 02/RW 01, Kel. Kaliwates, Kec. Kaliwates',
                'desc'   => 'Droping air bersih untuk 50 KK wilayah Kaliwates yang terdampak kekeringan sumur.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $schedule['DRP261000001']['laporan'],
                't_stat' => $schedule['DRP261000001']['waktu_ubah_status'],
                'fb'     => ['id' => 'FDA261000001', 'jenis' => 'selesai', 'pesan' => 'Distribusi air bersih 5.000 liter ke tandon Lapangan Kaliwates selesai disalurkan.'],
                'survei' => [
                    'id'        => 'SDA261000001',
                    'petugas'   => $p1->id,
                    'kondisi'   => 'Akses jalan aspal lebar, tandon komunal kapasitas 5.000 liter siap diisi',
                    'hasil'     => 'Sumur warga 50 KK mengering dengan kedalaman muka air di bawah 12 meter. Lokasi tandon umum Lapangan Kaliwates dapat dijangkau truk tangki 5.000 liter tanpa hambatan.',
                    'rekom_vol' => 5000.00,
                    'rekom'     => 'Layak disalurkan 1 unit tangki 5.000 liter langsung ke tandon komunal RT 02/RW 01.',
                ],
            ],
            [
                'id'     => 'DRP261000002',
                'user'   => $wargaMap[self::DESA_SEMBORO],
                'desa'   => self::DESA_SEMBORO,
                'coord'  => [113.4455, -8.2025],
                'status' => 'SP02',
                'tujuan' => 'TDA02',
                'vol'    => 8000.00,
                'petugas'=> $p2->id,
                'alamat' => 'Balai Desa Semboro, Kec. Semboro',
                'desc'   => 'Pengiriman air untuk kebutuhan pertanian darurat di Semboro. Lahan padi dan jagung terancam puso.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $schedule['DRP261000002']['laporan'],
                't_stat' => $schedule['DRP261000002']['waktu_ubah_status'],
                'fb'     => ['id' => 'FDA261000002', 'jenis' => 'diterima', 'pesan' => 'Permohonan disetujui. Armada tangki dalam perjalanan bersama Petugas Agus Pratama.'],
                'survei' => [
                    'id'        => 'SDA261000002',
                    'petugas'   => $p2->id,
                    'kondisi'   => 'Saluran irigasi tersier kering, bak penampung kelompok tani tersedia di dekat balai desa',
                    'hasil'     => 'Hasil pengecekan lapangan menunjukkan 12 hektar lahan padi dan jagung mengalami retak tanah akibat pasokan irigasi terputus. Tersedia 2 bak penampung darurat total 8.000 liter.',
                    'rekom_vol' => 8000.00,
                    'rekom'     => 'Direkomendasikan pengiriman 1 unit tangki kapasitas 8.000 liter untuk pengisian bak penampung tani.',
                ],
            ],
            [
                'id'     => 'DRP261000003',
                'user'   => $wargaMap[self::DESA_PUGER],
                'desa'   => self::DESA_PUGER,
                'coord'  => [113.4732, -8.3605], // Daratan Puger Kulon Part 11
                'status' => 'SP01',
                'tujuan' => 'TDA01',
                'vol'    => 3000.00,
                'alamat' => 'Jl. Raya Puger No. 22 (Depan Musholla), Desa Puger Kulon, Kec. Puger',
                'desc'   => 'Permintaan air bersih untuk Musholla dan 20 KK sekitar Puger Kulon.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $schedule['DRP261000003']['laporan'],
                't_stat' => null,
            ],
            [
                'id'     => 'DRP261000004',
                'user'   => $wargaMap[self::DESA_KENCONG],
                'desa'   => self::DESA_KENCONG,
                'coord'  => [113.3698, -8.2755],
                'status' => 'SP03',
                'tujuan' => 'TDA01',
                'vol'    => 6000.00,
                'petugas'=> $p1->id,
                'alamat' => 'Masjid Baiturrahman Dusun Krajan, Desa Kencong, Kec. Kencong',
                'desc'   => 'Penyaluran droping air bersih 6.000 liter untuk 45 KK Dusun Krajan Kencong.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestamp(25, 9, 15, 0),
                'fb'     => ['id' => 'FDA261000003', 'jenis' => 'selesai', 'pesan' => 'Air bersih 6.000 liter telah diterima pengurus RT dan warga Kencong.'],
                'survei' => [
                    'id'        => 'SDA261000003',
                    'petugas'   => $p1->id,
                    'kondisi'   => 'Halaman masjid luas, tandon penampung komunal berkapasitas 6.000 liter dalam kondisi baik',
                    'hasil'     => '45 KK di Dusun Krajan mengalami penurunan debit sumur gali hingga keruh. Halaman Masjid Baiturrahman aman untuk manuver truk tangki 6.000 liter.',
                    'rekom_vol' => 6000.00,
                    'rekom'     => 'Layak disuplai 6.000 liter ke tandon Masjid Baiturrahman untuk distribusi bergilir warga.',
                ],
            ],
            [
                'id'     => 'DRP261000005',
                'user'   => $wargaMap[self::DESA_KENCONG],
                'desa'   => self::DESA_KENCONG,
                'coord'  => [113.3765, -8.2775],
                'status' => 'SP01',
                'tujuan' => 'TDA01',
                'vol'    => 4000.00,
                'alamat' => 'Posko Warga RT 03/RW 05, Desa Kencong, Kec. Kencong',
                'desc'   => 'Permintaan pasokan air bersih cadangan untuk warga RT 03 Kencong.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestamp(24, 10, 20, 0),
            ],
            [
                'id'     => 'DRP261000006',
                'user'   => $wargaMap[self::DESA_KARANGREJO],
                'desa'   => self::DESA_KARANGREJO,
                'coord'  => [113.4372, -8.3225],
                'status' => 'SP02',
                'tujuan' => 'TDA02',
                'vol'    => 8000.00,
                'petugas'=> $p2->id,
                'alamat' => 'Poktan Tani Makmur, Desa Karangrejo, Kec. Gumukmas',
                'desc'   => 'Bantuan pengiriman tangki air irigasi darurat pembibitan padi Desa Karangrejo.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestamp(23, 11, 25, 0),
                'fb'     => ['id' => 'FDA261000004', 'jenis' => 'diterima', 'pesan' => 'Disetujui pengiriman 1 tangki 8.000 liter oleh Petugas Agus Pratama.'],
                'survei' => [
                    'id'        => 'SDA261000004',
                    'petugas'   => $p2->id,
                    'kondisi'   => 'Jalan usaha tani cukup padat, embung kecil poktan berkapasitas 8.000 liter kosong',
                    'hasil'     => 'Verifikasi lapangan membenarkan area pembibitan padi membutuhkan pasokan air segera agar bibit usia 14 hari tidak mati. Titik bongkar berada di tepi jalan desa.',
                    'rekom_vol' => 8000.00,
                    'rekom'     => 'Disetujui pengisian 8.000 liter menggunakan 1 tangki ke bak penampungan Poktan Tani Makmur.',
                ],
            ],
            [
                'id'     => 'DRP261000007',
                'user'   => $wargaMap[self::DESA_BALUNG_LOR],
                'desa'   => self::DESA_BALUNG_LOR,
                'coord'  => [113.5398, -8.2702],
                'status' => 'SP04',
                'tujuan' => 'TDA01',
                'vol'    => 25000.00, // Volume tidak wajar untuk uji penolakan
                'alamat' => 'Jl. Ambulu Gg. V, Desa Balung Lor, Kec. Balung',
                'desc'   => 'Minta dikirim 25.000 liter air secepatnya untuk isi penampungan pribadi.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestamp(22, 12, 30, 0),
                'fb'     => ['id' => 'FDA261000005', 'jenis' => 'ditolak', 'pesan' => 'Permohonan ditolak: kapasitas melebihi batas distribusi komunal tanpa tandon bersama dan wilayah masih terlayani jaringan PAMSIMAS aktif.'],
            ],
            [
                'id'     => 'DRP261000008',
                'user'   => $wargaMap[self::DESA_PANDUMAN],
                'desa'   => self::DESA_PANDUMAN,
                'coord'  => [113.7412, -8.0848],
                'status' => 'SP03',
                'tujuan' => 'TDA01',
                'vol'    => 5000.00,
                'petugas'=> $p1->id,
                'alamat' => 'Tandon Umum Dusun Doplang Lor, Desa Panduman, Kec. Jelbuk',
                'desc'   => 'Droping air tangki BPBD untuk 70 KK warga lereng perbukitan Panduman Jelbuk.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestamp(21, 13, 35, 0),
                'fb'     => ['id' => 'FDA261000006', 'jenis' => 'selesai', 'pesan' => 'Pengisian tandon komunal Dusun Doplang Lor selesai dilaksanakan.'],
                'survei' => [
                    'id'        => 'SDA261000005',
                    'petugas'   => $p1->id,
                    'kondisi'   => 'Kontur jalan menanjak sedang, tandon komunal 5.000 liter berada di sisi jalan utama dusun',
                    'hasil'     => 'Sumber mata air warga di lereng Doplang Lor menyusut drastis sehingga 70 KK mengandalkan pasokan tangki. Truk tangki engkel 5.000 liter masih aman menanjak ke lokasi.',
                    'rekom_vol' => 5000.00,
                    'rekom'     => 'Gunakan armada tangki engkel kapasitas 5.000 liter pada pagi/siang hari saat jalan kering.',
                ],
            ],
            [
                'id'     => 'DRP261000009',
                'user'   => $wDefault,
                'desa'   => self::DESA_PATRANG,
                'coord'  => [113.7148, -8.1455],
                'status' => 'SP02',
                'tujuan' => 'TDA03',
                'vol'    => 10000.00,
                'petugas'=> $p3->id,
                'alamat' => 'Pondok Pesantren Darul Ulum Jl. Dr. Soebandi, Kel. Patrang, Kec. Patrang',
                'desc'   => 'Pengiriman air bersih fasilitas sosial pondok pesantren dan musholla Patrang.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestamp(20, 14, 40, 0),
                'fb'     => ['id' => 'FDA261000007', 'jenis' => 'diterima', 'pesan' => 'Jadwal pengiriman 2 unit tangki telah diteruskan ke Petugas Hendra Wijaya.'],
            ],
            [
                'id'     => 'DRP261000010',
                'user'   => $wargaMap[self::DESA_ARJASA],
                'desa'   => self::DESA_ARJASA,
                'coord'  => [113.7425, -8.1145],
                'status' => 'SP01',
                'tujuan' => 'TDA01',
                'vol'    => 4000.00,
                'alamat' => 'Balai RT 02/RW 01 Dusun Krajan, Desa Arjasa, Kec. Arjasa',
                'desc'   => 'Permohonan droping air RT 02 Arjasa akibat sumur warga mengering.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestamp(19, 15, 45, 0),
            ],
            [
                'id'     => 'DRP261000011',
                'user'   => $wargaMap[self::DESA_JENGGAWAH],
                'desa'   => self::DESA_JENGGAWAH,
                'coord'  => [113.6668, -8.2625],
                'status' => 'SP04',
                'tujuan' => 'TDA02',
                'vol'    => 5000.00,
                'alamat' => 'Area Sawah Blok Timur, Desa Jenggawah, Kec. Jenggawah',
                'desc'   => 'Permohonan droping irigasi sawah Desa Jenggawah.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestamp(18, 16, 15, 0),
                'fb'     => ['id' => 'FDA261000008', 'jenis' => 'ditolak', 'pesan' => 'Ditolak: pintu DAM teknis Jenggawah masih mengalirkan air irigasi sesuai jadwal gilir.'],
            ],
            [
                'id'     => 'DRP261000012',
                'user'   => $wargaMap[self::DESA_KALISAT],
                'desa'   => self::DESA_KALISAT,
                'coord'  => [113.8125, -8.1232],
                'status' => 'SP03',
                'tujuan' => 'TDA01',
                'vol'    => 6000.00,
                'petugas'=> $p2->id,
                'alamat' => 'Jl. Bromo No. 12, Desa Kalisat, Kec. Kalisat',
                'desc'   => 'Droping air bersih untuk 60 KK terdampak kemarau panjang di Kalisat.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestamp(17, 10, 20, 0),
                'fb'     => ['id' => 'FDA261000009', 'jenis' => 'selesai', 'pesan' => 'Distribusi 6.000 liter air bersih selesai dilaksanakan oleh Agus Pratama.'],
                'survei' => [
                    'id'        => 'SDA261000006',
                    'petugas'   => $p2->id,
                    'kondisi'   => 'Akses jalan permukiman padat, tersedia 3 tandon portabel masing-masing 2.000 liter',
                    'hasil'     => 'Sekitar 60 KK mengalami kekeringan sumur sejak 3 minggu terakhir. Pengurus RW sudah menyiapkan 3 titik tandon portabel di sepanjang Jl. Bromo.',
                    'rekom_vol' => 6000.00,
                    'rekom'     => 'Salurkan total 6.000 liter dibagi merata ke 3 titik tandon portabel warga.',
                ],
            ],
            [
                'id'     => 'DRP261000013',
                'user'   => $wargaMap[self::DESA_MAYANG],
                'desa'   => self::DESA_MAYANG,
                'coord'  => [113.7868, -8.1880],
                'status' => 'SP01',
                'tujuan' => 'TDA03',
                'vol'    => 3000.00,
                'alamat' => 'Madrasah Al-Ikhlas Jl. Raung, Desa Mayang, Kec. Mayang',
                'desc'   => 'Permohonan droping air untuk fasilitas umum madrasah dan klinik Desa Mayang.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestamp(16, 11, 25, 0),
            ],
            [
                'id'     => 'DRP261000014',
                'user'   => $wargaMap[self::DESA_SIDOMULYO],
                'desa'   => self::DESA_SIDOMULYO,
                'coord'  => [113.9068, -8.2415], // Koridor barat Sidomulyo Silo
                'status' => 'SP03',
                'tujuan' => 'TDA01',
                'vol'    => 12000.00,
                'petugas'=> $p2->id,
                'alamat' => 'Balai Dusun Garahan Kidul, Desa Sidomulyo, Kec. Silo',
                'desc'   => 'Operasi tanggap darurat pengiriman 2 tangki air kapasitas 12.000 liter di Sidomulyo Silo.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestamp(15, 12, 30, 0),
                'fb'     => ['id' => 'FDA261000010', 'jenis' => 'selesai', 'pesan' => 'Penyaluran 2 armada tangki 12.000 liter telah tuntas diterima warga Sidomulyo.'],
                'survei' => [
                    'id'        => 'SDA261000007',
                    'petugas'   => $p2->id,
                    'kondisi'   => 'Halaman balai dusun muat 2 truk tangki bergantian, bak penampung permanen siap pakai',
                    'hasil'     => 'Debit mata air Garahan Kidul turun di bawah 20% akibat kemarau panjang sehingga 110 KK membutuhkan suplai tanggap darurat sebesar 12.000 liter.',
                    'rekom_vol' => 12000.00,
                    'rekom'     => 'Disalurkan 2 armada tangki total 12.000 liter ke bak penampung permanen Balai Dusun Garahan Kidul.',
                ],
            ],
            [
                'id'     => 'DRP261000015',
                'user'   => $wargaMap[self::DESA_RAMBIGUNDAM],
                'desa'   => self::DESA_RAMBIGUNDAM,
                'coord'  => [113.6162, -8.1965],
                'status' => 'SP02',
                'tujuan' => 'TDA01',
                'vol'    => 5000.00,
                'petugas'=> $p3->id,
                'alamat' => 'Dusun Krajan RT 04/RW 02, Desa Rambigundam, Kec. Rambipuji',
                'desc'   => 'Jadwal distribusi tangki air bersih tahap kedua untuk permukiman Rambigundam.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestamp(14, 13, 35, 0),
                'fb'     => ['id' => 'FDA261000011', 'jenis' => 'diterima', 'pesan' => 'Disetujui untuk pengiriman tahap 2 bersama Petugas Hendra Wijaya.'],
                'survei' => [
                    'id'        => 'SDA261000008',
                    'petugas'   => $p3->id,
                    'kondisi'   => 'Tandon plastik komunal 5.000 liter terpasang di simpang RT 04, akses jalan desa beraspal baik',
                    'hasil'     => 'Stok air bersih tahap pertama telah habis digunakan 38 KK. Warga masih membutuhkan pengisian ulang 5.000 liter hingga sumur gali pulih.',
                    'rekom_vol' => 5000.00,
                    'rekom'     => 'Layak dilanjutkan pengiriman tahap kedua sebesar 5.000 liter ke tandon RT 04/RW 02.',
                ],
            ],
        ];

        $spec2025 = [
            [
                'id'     => 'DRP251000001',
                'user'   => $arsipWarga,
                'desa'   => self::DESA_SEMBORO,
                'coord'  => [113.4410, -8.2035],
                'status' => 'SP03',
                'tujuan' => 'TDA01',
                'vol'    => 6000.00,
                'petugas'=> $p1->id,
                'alamat' => 'Dusun Semboro Lor RT 03/RW 01, Desa Semboro, Kec. Semboro (Arsip 2025)',
                'desc'   => '[Arsip 2025] Droping air bersih darurat untuk 40 KK warga Semboro Utara.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestampDate(2025, 10, 18, 15, 40, 22),
                't_stat' => $this->dummyTimestampDate(2025, 10, 19, 10, 15, 0),
                'fb'     => ['id' => 'FDA251000001', 'jenis' => 'selesai', 'pesan' => '[Arsip 2025] Penyaluran 6.000 liter air bersih selesai.'],
                'survei' => [
                    'id'        => 'SDA251000001',
                    'petugas'   => $p1->id,
                    'kondisi'   => 'Tandon komunal dusun tersedia dan akses jalan desa rata',
                    'hasil'     => '[Arsip 2025] Verifikasi lapangan mencatat 40 KK Semboro Utara mengalami kekeringan sumur gali dan memerlukan suplai 6.000 liter.',
                    'rekom_vol' => 6000.00,
                    'rekom'     => '[Arsip 2025] Direkomendasikan pengiriman 6.000 liter air bersih ke tandon Dusun Semboro Lor.',
                ],
            ],
            [
                'id'     => 'DRP251000002',
                'user'   => $arsipWarga,
                'desa'   => self::DESA_KALIWATES,
                'coord'  => [113.6745, -8.1835],
                'status' => 'SP03',
                'tujuan' => 'TDA01',
                'vol'    => 5000.00,
                'petugas'=> $p1->id,
                'alamat' => 'Jl. Teuku Umar RT 02/RW 04, Kel. Kaliwates, Kec. Kaliwates (Arsip 2025)',
                'desc'   => '[Arsip 2025] Suplesi air tangki untuk penanganan kekeringan sumur Kaliwates.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestampDate(2025, 10, 20, 10, 15, 0),
                'fb'     => ['id' => 'FDA251000002', 'jenis' => 'selesai', 'pesan' => '[Arsip 2025] Bantuan tangki 5.000 liter diterima warga.'],
                'survei' => [
                    'id'        => 'SDA251000002',
                    'petugas'   => $p1->id,
                    'kondisi'   => 'Gang lebar 4 meter dapat dilalui armada engkel, tersedia 2 tandon warga',
                    'hasil'     => '[Arsip 2025] Pemeriksaan lapangan memvalidasi kondisi sumur dangkal warga RT 02/RW 04 Kaliwates yang mengering.',
                    'rekom_vol' => 5000.00,
                    'rekom'     => '[Arsip 2025] Disetujui suplesi 5.000 liter menggunakan armada tangki engkel.',
                ],
            ],
            [
                'id'     => 'DRP251000003',
                'user'   => $arsipWarga,
                'desa'   => self::DESA_PUGER,
                'coord'  => [113.4750, -8.3662], // Daratan Puger Kulon Part 11
                'status' => 'SP03',
                'tujuan' => 'TDA01',
                'vol'    => 8000.00,
                'petugas'=> $p2->id,
                'alamat' => 'Dusun Mandaran Tengah, Desa Puger Kulon, Kec. Puger (Arsip 2025)',
                'desc'   => '[Arsip 2025] Distribusi air bersih darurat pesisir Puger Kulon.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestampDate(2025, 10, 23, 14, 30, 0),
                'fb'     => ['id' => 'FDA251000003', 'jenis' => 'selesai', 'pesan' => '[Arsip 2025] Distribusi 8.000 liter selesai di pesisir Puger Kulon.'],
                'survei' => [
                    'id'        => 'SDA251000003',
                    'petugas'   => $p2->id,
                    'kondisi'   => 'Area pesisir berpasir padat, tersedia bak penampung komunal 8.000 liter',
                    'hasil'     => '[Arsip 2025] Sumur warga pesisir Mandaran Tengah mengalami intrusi air asin sehingga tidak layak konsumsi dan butuh suplai 8.000 liter.',
                    'rekom_vol' => 8000.00,
                    'rekom'     => '[Arsip 2025] Salurkan 8.000 liter air tawar ke bak penampung komunal Dusun Mandaran Tengah.',
                ],
            ],
            [
                'id'     => 'DRP251000004',
                'user'   => $arsipWarga,
                'desa'   => self::DESA_KENCONG,
                'coord'  => [113.3680, -8.2770],
                'status' => 'SP04',
                'tujuan' => 'TDA01',
                'vol'    => 4000.00,
                'alamat' => 'Dusun Krajan Barat, Desa Kencong, Kec. Kencong (Arsip 2025)',
                'desc'   => '[Arsip 2025] Permohonan air bersih warga sekitar saluran air desa.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestampDate(2025, 10, 26, 11, 0, 0),
                'fb'     => ['id' => 'FDA251000004', 'jenis' => 'ditolak', 'pesan' => '[Arsip 2025] Ditolak karena saluran air bersih mandiri desa masih aktif.'],
            ],
            [
                'id'     => 'DRP251000005',
                'user'   => $arsipWarga,
                'desa'   => self::DESA_SUCO,
                'coord'  => [113.7422, -8.2595],
                'status' => 'SP02',
                'tujuan' => 'TDA02',
                'vol'    => 6000.00,
                'petugas'=> $p3->id,
                'alamat' => 'Dusun Krajan Selatan, Desa Suco, Kec. Mumbulsari (Arsip 2025)',
                'desc'   => '[Arsip 2025] Bantuan air irigasi darurat lahan hortikultura Suco.',
                'foto'   => [self::STORAGE_DROPING_TANDON],
                'time'   => $this->dummyTimestampDate(2025, 10, 28, 9, 45, 0),
                'fb'     => ['id' => 'FDA251000005', 'jenis' => 'diterima', 'pesan' => '[Arsip 2025] Dijadwalkan pengiriman 6.000 liter oleh petugas lapangan.'],
                'survei' => [
                    'id'        => 'SDA251000004',
                    'petugas'   => $p3->id,
                    'kondisi'   => 'Lahan hortikultura berada di tepi jalan desa dengan bak penampung air 6.000 liter',
                    'hasil'     => '[Arsip 2025] Tanaman cabai dan tomat seluas 4 hektar kekurangan air siram akibat saluran irigasi kering.',
                    'rekom_vol' => 6000.00,
                    'rekom'     => '[Arsip 2025] Direkomendasikan pengiriman 6.000 liter air darurat ke bak penampung lahan.',
                ],
            ],
        ];

        foreach (array_merge($spec2026, $spec2025) as $row) {
            $this->persistDropingAirEntry($row, $admin);
        }

        $this->command?->info('Droping air: seluruh 20 data (2026 & 2025), 12 survei lapangan, + feedback terverifikasi.');
    }

    private function persistDropingAirEntry(array $row, User $admin): void
    {
        $id = $row['id'];
        $idDesa = self::ensureDesaPumExists($row['desa']);
        $coord = $this->ensureUniqueValidCoordinate($idDesa, $row['coord'][0], $row['coord'][1]);
        $waktu = $row['time'];
        $waktuStatus = $row['t_stat'] ?? ($row['status'] !== 'SP01' ? $waktu->copy()->addHours(3) : null);

        $payload = [
            'id_user'             => $row['user']->id,
            'id_desa'             => $idDesa,
            'id_status_pengaduan' => $row['status'],
            'id_tujuan_droping'   => $row['tujuan'],
            'deskripsi'           => $row['desc'],
            'alamat_lokasi'       => $row['alamat'],
            'volume_air'          => $row['vol'],
            'foto'                => $this->toPgArrayLiteral(! empty($row['foto']) ? (array) $row['foto'] : [self::STORAGE_DROPING_TANDON]),
            'lokasi'              => DB::raw("ST_SetSRID(ST_MakePoint({$coord[0]}, {$coord[1]}), 4326)"),
            'tanggal_pelaporan'   => $waktu->toDateString(),
            'waktu_ubah_status'   => $waktuStatus,
            'created_at'          => $waktu,
            'updated_at'          => $waktu,
        ];

        if (DB::table('laporan_droping_air')->where('id', $id)->exists()) {
            DB::table('laporan_droping_air')->where('id', $id)->update($payload);
        } else {
            DB::table('laporan_droping_air')->insert(array_merge(['id' => $id], $payload));
        }

        $this->syncSeededPivotPetugas(
            'laporan_droping_air_petugas',
            $id,
            $row['petugas'] ?? null,
            $admin->id,
            $waktu
        );

        if (! empty($row['fb'])) {
            $fb = $row['fb'];
            DB::table('feedback_droping_air')
                ->where('id_laporan_droping', $id)
                ->where('id', '!=', $fb['id'])
                ->delete();

            $fbWaktu = $waktuStatus ?? $waktu->copy()->addHours(3);
            $fbPayload = [
                'id_laporan_droping' => $id,
                'id_validator'       => $admin->id,
                'jenis_feedback'     => $fb['jenis'],
                'pesan_feedback'     => $fb['pesan'],
                'volume_air'         => $row['vol'],
                'lampiran'           => $fb['jenis'] !== 'ditolak' ? json_encode([self::STORAGE_SURAT_TUGAS_DROPING_AIR]) : null,
                'created_at'         => $fbWaktu,
                'updated_at'         => $fbWaktu,
            ];
            if (DB::table('feedback_droping_air')->where('id', $fb['id'])->exists()) {
                DB::table('feedback_droping_air')->where('id', $fb['id'])->update($fbPayload);
            } else {
                DB::table('feedback_droping_air')->insert(array_merge(['id' => $fb['id']], $fbPayload));
            }
        }

        $expectedSdaId = $row['survei']['id'] ?? null;
        DB::table('survei_droping_air')
            ->where('id_laporan_droping', $id)
            ->when($expectedSdaId !== null, fn ($q) => $q->where('id', '!=', $expectedSdaId))
            ->delete();

        if (! empty($row['survei'])) {
            $sv = $row['survei'];
            $svWaktu = $waktuStatus
                ? $waktuStatus->copy()->subMinutes(45)
                : $waktu->copy()->addHours(2);
            if ($svWaktu->lessThanOrEqualTo($waktu)) {
                $svWaktu = $waktu->copy()->addMinutes(30);
            }

            $svPayload = [
                'id_laporan_droping'     => $id,
                'id_petugas'             => $sv['petugas'],
                'tanggal_survei'         => $svWaktu->toDateString(),
                'kondisi_lapangan'       => $sv['kondisi'],
                'hasil_survei'           => $sv['hasil'],
                'rekomendasi_volume_air' => $sv['rekom_vol'],
                'rekomendasi'            => $sv['rekom'],
                'dokumentasi'            => self::STORAGE_SURVEI_DROPING_1,
                'lokasi'                 => DB::raw("ST_SetSRID(ST_MakePoint({$coord[0]}, {$coord[1]}), 4326)"),
                'created_at'             => $svWaktu,
                'updated_at'             => $svWaktu,
            ];
            if (DB::table('survei_droping_air')->where('id', $sv['id'])->exists()) {
                DB::table('survei_droping_air')->where('id', $sv['id'])->update($svPayload);
            } else {
                DB::table('survei_droping_air')->insert(array_merge(['id' => $sv['id']], $svPayload));
            }
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // GEOLISTRIK, SURVEI GEOLISTRIK & TITIK MATA AIR (14 di 2026 + 5 di 2025 = 19)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * @param array<string, User> $wargaMap
     * @param array<int, User>    $petugasList
     */
    private function seedGeolistrikDanMataAir(User $admin, array $wargaMap, User $arsipWarga, array $petugasList): void
    {
        [$p1, $p2, $p3] = $petugasList;
        $wDefault = $wargaMap['_default'];
        $schedule = $this->geolistrikDummySchedule();

        $spec2026 = [
            // Selesai + 2 Titik Mata Air
            [
                'id'      => 'GEO261000001',
                'user'    => $wDefault,
                'desa'    => self::DESA_SUMBERSARI,
                'coord'   => [113.7218, -8.1762],
                'alamat'  => 'Jl. Kalimantan No. 37, Kel. Sumbersari, Kec. Sumbersari',
                'desc'    => 'Permohonan survei geolistrik eksplorasi air tanah di Pesantren Al-Falah. Kapasitas 300 santri kekurangan air saat musim kemarau.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'petugas' => $p1->id,
                'time'    => $schedule['laporan'],
                'fb'      => ['id' => 'FGL261000001', 'jenis' => 'diterima', 'pesan' => 'Permohonan disetujui untuk survei geolistrik komunal.'],
                'survei'  => [
                    'id'      => 'SVG261000001',
                    'petugas' => $p1->id,
                    'dok'     => self::STORAGE_SURVEI_GEO_1,
                    'catatan' => self::GEO_URAIAN_SCAN_1,
                    'time'    => $schedule['survei'],
                    'titik'   => [
                        ['id' => 'TMA261000001', 'coord' => [113.7208, -8.1755], 'foto' => self::STORAGE_MATA_AIR_1, 'ket' => self::GEO_URAIAN_SCAN_1, 'time' => $schedule['titik'][0]],
                        ['id' => 'TMA261000002', 'coord' => [113.7235, -8.1768], 'foto' => self::STORAGE_MATA_AIR_3, 'ket' => self::GEO_URAIAN_SCAN_2, 'time' => $schedule['titik'][1]],
                    ],
                ],
            ],
            [
                'id'      => 'GEO261000002',
                'user'    => $wDefault,
                'desa'    => self::DESA_KALIWATES,
                'coord'   => [113.6775, -8.1805],
                'alamat'  => 'Jl. Nusantara Blok B, Kel. Kaliwates, Kec. Kaliwates',
                'desc'    => 'Kajian potensi air tanah dalam untuk layanan kesehatan dan permukiman padat Kaliwates.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'petugas' => $p2->id,
                'time'    => $this->dummyTimestamp(26, 9, 30, 0),
                'fb'      => ['id' => 'FGL261000002', 'jenis' => 'diterima', 'pesan' => 'Survei dijadwalkan untuk Petugas Agus Pratama.'],
                'survei'  => [
                    'id'      => 'SVG261000002',
                    'petugas' => $p2->id,
                    'dok'     => self::STORAGE_SURVEI_GEO_2,
                    'catatan' => self::GEO_URAIAN_SCAN_2,
                    'titik'   => [
                        ['id' => 'TMA261000003', 'coord' => [113.6786, -8.1814], 'foto' => self::STORAGE_MATA_AIR_3, 'ket' => self::GEO_URAIAN_SCAN_2],
                        ['id' => 'TMA261000004', 'coord' => [113.6762, -8.1795], 'foto' => self::STORAGE_MATA_AIR_4, 'ket' => self::GEO_URAIAN_SCAN_3],
                    ],
                ],
            ],
            [
                'id'      => 'GEO261000003',
                'user'    => $wargaMap[self::DESA_PUGER],
                'desa'    => self::DESA_PUGER,
                'coord'   => [113.4702, -8.3638], // Daratan Puger Kulon Part 11
                'alamat'  => 'Dusun Krajan Selatan RT 02/RW 04, Desa Puger Kulon, Kec. Puger',
                'desc'    => 'Eksplorasi sumber air tanah tawar non-payau di wilayah daratan pesisir Puger Kulon.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'petugas' => $p1->id,
                'time'    => $this->dummyTimestamp(25, 10, 0, 0),
                'fb'      => ['id' => 'FGL261000003', 'jenis' => 'diterima', 'pesan' => 'Disetujui survei akuifer dalam non-payau.'],
                'survei'  => [
                    'id'      => 'SVG261000003',
                    'petugas' => $p1->id,
                    'dok'     => self::STORAGE_SURVEI_GEO_3,
                    'catatan' => self::GEO_URAIAN_SCAN_3,
                    'titik'   => [
                        ['id' => 'TMA261000005', 'coord' => [113.4694, -8.3626], 'foto' => self::STORAGE_MATA_AIR_4, 'ket' => self::GEO_URAIAN_SCAN_3],
                    ],
                ],
            ],
            [
                'id'      => 'GEO261000004',
                'user'    => $wargaMap[self::DESA_SEMBORO],
                'desa'    => self::DESA_SEMBORO,
                'coord'   => [113.4450, -8.2082],
                'alamat'  => 'Dusun Babatan Utara, Desa Semboro, Kec. Semboro',
                'desc'    => 'Survei geolistrik untuk rencana sumur dalam kelompok tani tebu dan jagung Semboro.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'petugas' => $p3->id,
                'time'    => $this->dummyTimestamp(24, 9, 15, 0),
                'fb'      => ['id' => 'FGL261000004', 'jenis' => 'diterima', 'pesan' => 'Penugasan survei geolistrik pertanian Semboro.'],
                'survei'  => [
                    'id'      => 'SVG261000004',
                    'petugas' => $p3->id,
                    'dok'     => self::STORAGE_SURVEI_GEO_1,
                    'catatan' => self::GEO_URAIAN_SCAN_1,
                    'titik'   => [
                        ['id' => 'TMA261000006', 'coord' => [113.4468, -8.2095], 'foto' => self::STORAGE_MATA_AIR_2, 'ket' => self::GEO_URAIAN_SCAN_1],
                    ],
                ],
            ],
            [
                'id'      => 'GEO261000005',
                'user'    => $wargaMap[self::DESA_KENCONG],
                'desa'    => self::DESA_KENCONG,
                'coord'   => [113.3728, -8.2708],
                'alamat'  => 'Dusun Krajan Utara RT 03/RW 02, Desa Kencong, Kec. Kencong',
                'desc'    => 'Penentuan titik pengeboran air bersih permukiman terdampak kekeringan Kencong.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'petugas' => $p2->id,
                'time'    => $this->dummyTimestamp(23, 8, 45, 0),
                'fb'      => ['id' => 'FGL261000005', 'jenis' => 'diterima', 'pesan' => 'Tim Agus Pratama ditugaskan melakukan pengukuran resistivitas.'],
                'survei'  => [
                    'id'      => 'SVG261000005',
                    'petugas' => $p2->id,
                    'dok'     => self::STORAGE_SURVEI_GEO_3,
                    'catatan' => self::GEO_URAIAN_SCAN_3,
                    'titik'   => [
                        ['id' => 'TMA261000007', 'coord' => [113.3742, -8.2698], 'foto' => self::STORAGE_MATA_AIR_4, 'ket' => self::GEO_URAIAN_SCAN_3],
                        ['id' => 'TMA261000008', 'coord' => [113.3712, -8.2695], 'foto' => self::STORAGE_MATA_AIR_1, 'ket' => self::GEO_URAIAN_SCAN_1],
                    ],
                ],
            ],
            [
                'id'      => 'GEO261000006',
                'user'    => $wargaMap[self::DESA_BALUNG_LOR],
                'desa'    => self::DESA_BALUNG_LOR,
                'coord'   => [113.5372, -8.2728],
                'alamat'  => 'Dusun Krajan Timur, Desa Balung Lor, Kec. Balung',
                'desc'    => 'Permohonan survei geolistrik untuk sumur bor komunal warga Balung Lor.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'petugas' => $p1->id,
                'time'    => $this->dummyTimestamp(22, 10, 30, 0),
                'fb'      => ['id' => 'FGL261000006', 'jenis' => 'diterima', 'pesan' => 'Disetujui untuk survei sumur bor komunal.'],
                'survei'  => [
                    'id'      => 'SVG261000006',
                    'petugas' => $p1->id,
                    'dok'     => self::STORAGE_SURVEI_GEO_1,
                    'catatan' => self::GEO_URAIAN_SCAN_1,
                    'titik'   => [
                        ['id' => 'TMA261000009', 'coord' => [113.5360, -8.2738], 'foto' => self::STORAGE_MATA_AIR_2, 'ket' => self::GEO_URAIAN_SCAN_1],
                    ],
                ],
            ],
            [
                'id'      => 'GEO261000007',
                'user'    => $wargaMap[self::DESA_PANDUMAN],
                'desa'    => self::DESA_PANDUMAN,
                'coord'   => [113.7450, -8.0820],
                'alamat'  => 'Dusun Doplang Lor, Desa Panduman, Kec. Jelbuk',
                'desc'    => 'Pencarian akuifer lereng pegunungan untuk pasokan air bersih Desa Panduman.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'petugas' => $p3->id,
                'time'    => $this->dummyTimestamp(21, 9, 45, 0),
                'fb'      => ['id' => 'FGL261000007', 'jenis' => 'diterima', 'pesan' => 'Penugasan survei geolistrik zona rawan kering Jelbuk.'],
                'survei'  => [
                    'id'      => 'SVG261000007',
                    'petugas' => $p3->id,
                    'dok'     => self::STORAGE_SURVEI_GEO_3,
                    'catatan' => self::GEO_URAIAN_SCAN_3,
                    'titik'   => [
                        ['id' => 'TMA261000010', 'coord' => [113.7462, -8.0812], 'foto' => self::STORAGE_MATA_AIR_4, 'ket' => self::GEO_URAIAN_SCAN_3],
                    ],
                ],
            ],
            [
                'id'      => 'GEO261000008',
                'user'    => $wargaMap[self::DESA_SUMBERSALAK],
                'desa'    => self::DESA_SUMBERSALAK,
                'coord'   => [113.8815, -8.1552], // Permukiman barat Sumbersalak
                'alamat'  => 'Dusun Krajan Barat, Desa Sumbersalak, Kec. Ledokombo',
                'desc'    => 'Kajian hidrogeologi untuk sumur bor alternatif kawasan lereng Desa Sumbersalak.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'petugas' => $p2->id,
                'time'    => $this->dummyTimestamp(20, 11, 10, 0),
                'fb'      => ['id' => 'FGL261000008', 'jenis' => 'diterima', 'pesan' => 'Disetujui survei resistivitas Desa Sumbersalak.'],
                'survei'  => [
                    'id'      => 'SVG261000008',
                    'petugas' => $p2->id,
                    'dok'     => self::STORAGE_SURVEI_GEO_1,
                    'catatan' => self::GEO_URAIAN_SCAN_1,
                    'titik'   => [
                        ['id' => 'TMA261000011', 'coord' => [113.8828, -8.1566], 'foto' => self::STORAGE_MATA_AIR_1, 'ket' => self::GEO_URAIAN_SCAN_1],
                    ],
                ],
            ],
            [
                'id'      => 'GEO261000009',
                'user'    => $wargaMap[self::DESA_SIDOMULYO],
                'desa'    => self::DESA_SIDOMULYO,
                'coord'   => [113.9035, -8.2442], // Permukiman barat Sidomulyo Silo
                'alamat'  => 'Dusun Garahan Jati, Desa Sidomulyo, Kec. Silo',
                'desc'    => 'Kajian hidrogeologi geolistrik untuk mitigasi krisis air permukiman Sidomulyo Silo.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'petugas' => $p1->id,
                'time'    => $this->dummyTimestamp(19, 10, 5, 0),
                'fb'      => ['id' => 'FGL261000009', 'jenis' => 'diterima', 'pesan' => 'Disetujui untuk survei celah batuan Sidomulyo.'],
                'survei'  => [
                    'id'      => 'SVG261000009',
                    'petugas' => $p1->id,
                    'dok'     => self::STORAGE_SURVEI_GEO_2,
                    'catatan' => self::GEO_URAIAN_SCAN_2,
                    'titik'   => [
                        ['id' => 'TMA261000012', 'coord' => [113.9018, -8.2452], 'foto' => self::STORAGE_MATA_AIR_3, 'ket' => self::GEO_URAIAN_SCAN_2],
                        ['id' => 'TMA261000013', 'coord' => [113.9048, -8.2460], 'foto' => self::STORAGE_MATA_AIR_4, 'ket' => self::GEO_URAIAN_SCAN_3],
                    ],
                ],
            ],
            // Variasi status: Selesai Survei NIHIL MATA AIR (0 titik_mata_air — lokasi tidak layak bor)
            [
                'id'      => 'GEO261000010',
                'user'    => $wargaMap[self::DESA_ARJASA],
                'desa'    => self::DESA_ARJASA,
                'coord'   => [113.7475, -8.1168],
                'alamat'  => 'Dusun Biting RT 03/RW 04, Desa Arjasa, Kec. Arjasa',
                'desc'    => 'Permohonan asesmen geolistrik untuk rencana pengeboran sumur kelompok tani Arjasa.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'petugas' => $p3->id,
                'time'    => $this->dummyTimestamp(18, 8, 20, 0),
                'fb'      => ['id' => 'FGL261000010', 'jenis' => 'diterima', 'pesan' => 'Tim ditugaskan mengukur profil resistivitas tanah di Dusun Biting.'],
                'survei'  => [
                    'id'      => 'SVG261000010',
                    'petugas' => $p3->id,
                    'dok'     => self::STORAGE_SURVEI_GEO_4,
                    'catatan' => self::GEO_URAIAN_TIDAK_LAYAK,
                    'titik'   => [], // 0 titik mata air!
                ],
            ],
            // Diproses (sudah diterima + ditugaskan petugas, BELUM ada hasil survei)
            [
                'id'      => 'GEO261000011',
                'user'    => $wargaMap[self::DESA_KERTOSARI],
                'desa'    => self::DESA_KERTOSARI,
                'coord'   => [113.7642, -8.1715],
                'alamat'  => 'Dusun Kertosari Tengah, Desa Kertosari, Kec. Pakusari',
                'desc'    => 'Kajian potensi air tanah komunal untuk warga perumahan pinggiran Kertosari Pakusari.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'petugas' => $p2->id,
                'time'    => $this->dummyTimestamp(16, 13, 15, 0),
                'fb'      => ['id' => 'FGL261000011', 'jenis' => 'diterima', 'pesan' => 'Disetujui dan ditugaskan ke Petugas Agus Pratama, siap input survei geolistrik.'],
            ],
            // Ditolak Admin (untuk keperluan komersial pribadi)
            [
                'id'      => 'GEO261000012',
                'user'    => $wargaMap[self::DESA_KALISAT],
                'desa'    => self::DESA_KALISAT,
                'coord'   => [113.8095, -8.1268],
                'alamat'  => 'Jl. Diponegoro Kalisat, Desa Kalisat, Kec. Kalisat',
                'desc'    => 'Cek tanah buat sumur usaha pencucian mobil pribadi.', // Non-komunal / alasan tidak sesuai prioritas BPBD
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'time'    => $this->dummyTimestamp(14, 15, 0, 0),
                'fb'      => ['id' => 'FGL261000012', 'jenis' => 'ditolak', 'pesan' => 'Ditolak: survei geolistrik BPBD diprioritaskan untuk layanan komunal publik/pertanian terdampak kekeringan, bukan usaha komersial pribadi.'],
            ],
            // Revisi Admin (meminta kelengkapan data lahan komunal)
            [
                'id'      => 'GEO261000013',
                'user'    => $wargaMap[self::DESA_MAYANG],
                'desa'    => self::DESA_MAYANG,
                'coord'   => [113.7835, -8.1898],
                'alamat'  => 'Dusun Krajan Timur, Desa Mayang, Kec. Mayang',
                'desc'    => 'Eksplorasi geolistrik sumber air baku warga Desa Mayang.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'time'    => $this->dummyTimestamp(12, 10, 40, 0),
                'fb'      => ['id' => 'FGL261000013', 'jenis' => 'ditolak', 'pesan' => 'Mohon lengkapi surat kesediaan lahan milik kas desa/komunal beserta estimasi jumlah penerima manfaat.'],
            ],
            // Menunggu — Alasan singkat/kurang jelas untuk uji review admin
            [
                'id'      => 'GEO261000014',
                'user'    => $wargaMap[self::DESA_RAMBIGUNDAM],
                'desa'    => self::DESA_RAMBIGUNDAM,
                'coord'   => [113.6138, -8.1988],
                'alamat'  => 'Dusun Krajan, Desa Rambigundam, Kec. Rambipuji',
                'desc'    => 'Mau ngebor sumur di halaman, tolong dicek tanahnya secepatnya.', // Kalimat singkat/kurang informatif
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'time'    => $this->dummyTimestamp(9, 11, 20, 0),
            ],
        ];

        $spec2025 = [
            [
                'id'      => 'GEO251000001',
                'user'    => $arsipWarga,
                'desa'    => self::DESA_KENCONG,
                'coord'   => [113.3765, -8.2738],
                'alamat'  => 'Dusun Krajan Selatan RT 01/RW 03, Desa Kencong, Kec. Kencong (Arsip 2025)',
                'desc'    => '[Arsip 2025] Permohonan survei geolistrik untuk rencana sumur bor kelompok tani Kencong.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'petugas' => $p1->id,
                'time'    => $this->dummyTimestampDate(2025, 10, 20, 11, 5, 40),
                'fb'      => ['id' => 'FGL251000001', 'jenis' => 'diterima', 'pesan' => '[Arsip 2025] Permohonan diterima untuk eksplorasi air tanah pertanian.'],
                'survei'  => [
                    'id'      => 'SVG251000001',
                    'petugas' => $p1->id,
                    'dok'     => self::STORAGE_SURVEI_GEO_2,
                    'catatan' => '[Arsip 2025] ' . self::GEO_URAIAN_SCAN_2,
                    'time'    => $this->dummyTimestampDate(2025, 10, 24, 13, 50, 0),
                    'titik'   => [
                        ['id' => 'TMA251000001', 'coord' => [113.3775, -8.2726], 'foto' => self::STORAGE_MATA_AIR_3, 'ket' => '[Arsip 2025] ' . self::GEO_URAIAN_SCAN_2, 'time' => $this->dummyTimestampDate(2025, 10, 24, 14, 25, 10)],
                    ],
                ],
            ],
            [
                'id'      => 'GEO251000002',
                'user'    => $arsipWarga,
                'desa'    => self::DESA_PUGER,
                'coord'   => [113.4718, -8.3612], // Daratan Puger Kulon Part 11
                'alamat'  => 'Dusun Krajan Utara, Desa Puger Kulon, Kec. Puger (Arsip 2025)',
                'desc'    => '[Arsip 2025] Survei geolistrik air tanah tawar pesisir daratan Puger Kulon.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'petugas' => $p2->id,
                'time'    => $this->dummyTimestampDate(2025, 10, 23, 10, 30, 0),
                'fb'      => ['id' => 'FGL251000002', 'jenis' => 'diterima', 'pesan' => '[Arsip 2025] Survei dilaksanakan oleh Petugas Agus Pratama.'],
                'survei'  => [
                    'id'      => 'SVG251000002',
                    'petugas' => $p2->id,
                    'dok'     => self::STORAGE_SURVEI_GEO_2,
                    'catatan' => '[Arsip 2025] ' . self::GEO_URAIAN_SCAN_2,
                    'titik'   => [
                        ['id' => 'TMA251000002', 'coord' => [113.4705, -8.3602], 'foto' => self::STORAGE_MATA_AIR_3, 'ket' => '[Arsip 2025] ' . self::GEO_URAIAN_SCAN_2],
                    ],
                ],
            ],
            [
                'id'      => 'GEO251000003',
                'user'    => $arsipWarga,
                'desa'    => self::DESA_KALIWATES,
                'coord'   => [113.6795, -8.1798],
                'alamat'  => 'Jl. Sultan Agung Barat, Kel. Kaliwates, Kec. Kaliwates (Arsip 2025)',
                'desc'    => '[Arsip 2025] Eksplorasi air tanah dalam penunjang sarana publik Kaliwates.',
                'foto'    => [self::STORAGE_GEOLISTRIK_LAHAN],
                'petugas' => $p3->id,
                'time'    => $this->dummyTimestampDate(2025, 10, 25, 13, 0, 0),
                'fb'      => ['id' => 'FGL251000003', 'jenis' => 'diterima', 'pesan' => '[Arsip 2025] Tim Hendra Wijaya melakukan survei geolistrik.'],
                'survei'  => [
                    'id'      => 'SVG251000003',
                    'petugas' => $p3->id,
                    'dok'     => self::STORAGE_SURVEI_GEO_1,
                    'catatan' => '[Arsip 2025] ' . self::GEO_URAIAN_SCAN_1,
                    'titik'   => [
                        ['id' => 'TMA251000003', 'coord' => [113.6805, -8.1806], 'foto' => self::STORAGE_MATA_AIR_2, 'ket' => '[Arsip 2025] ' . self::GEO_URAIAN_SCAN_1],
                    ],
                ],
            ],
            [
                'id'     => 'GEO251000004',
                'user'   => $arsipWarga,
                'desa'   => self::DESA_SEMBORO,
                'coord'  => [113.4395, -8.2045],
                'alamat' => 'Dusun Semboro Pasar Barat, Desa Semboro, Kec. Semboro (Arsip 2025)',
                'desc'   => '[Arsip 2025] Kajian sumur bor cadangan pertanian Semboro.',
                'foto'   => [self::STORAGE_GEOLISTRIK_LAHAN],
                'time'   => $this->dummyTimestampDate(2025, 10, 27, 14, 20, 0),
            ],
            [
                'id'     => 'GEO251000005',
                'user'   => $arsipWarga,
                'desa'   => self::DESA_BALUNG_LOR,
                'coord'  => [113.5418, -8.2672],
                'alamat' => 'Jl. Ambulu Utara, Desa Balung Lor, Kec. Balung (Arsip 2025)',
                'desc'   => '[Arsip 2025] Permohonan survei geolistrik kelompok pembudidaya ikan air tawar Balung.',
                'foto'   => [self::STORAGE_GEOLISTRIK_LAHAN],
                'time'   => $this->dummyTimestampDate(2025, 10, 29, 9, 15, 0),
                'fb'     => ['id' => 'FGL251000004', 'jenis' => 'ditolak', 'pesan' => '[Arsip 2025] Permohonan ditolak karena peruntukan kolam komersial pribadi di luar prioritas kemanusiaan BPBD.'],
            ],
        ];

        foreach (array_merge($spec2026, $spec2025) as $row) {
            $this->persistGeolistrikEntry($row, $admin);
        }

        $this->command?->info('Geolistrik & Mata Air: seluruh 19 laporan, 13 survei (termasuk nihil akuifer), & titik mata air terverifikasi.');
    }

    private function persistGeolistrikEntry(array $row, User $admin): void
    {
        $id = $row['id'];
        $idDesa = self::ensureDesaPumExists($row['desa']);
        $coord = $this->ensureUniqueValidCoordinate($idDesa, $row['coord'][0], $row['coord'][1]);
        $waktuLaporan = $row['time'];

        $payload = [
            'id_user'           => $row['user']->id,
            'id_desa'           => $idDesa,
            'deskripsi'         => $row['desc'],
            'alamat_lokasi'     => $row['alamat'],
            'foto'              => $this->toPgArrayLiteral(! empty($row['foto']) ? (array) $row['foto'] : [self::STORAGE_GEOLISTRIK_LAHAN]),
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint({$coord[0]}, {$coord[1]}), 4326)"),
            'tanggal_pelaporan' => $waktuLaporan->toDateString(),
            'created_at'        => $waktuLaporan,
            'updated_at'        => $waktuLaporan,
        ];

        if (DB::table('laporan_geolistrik')->where('id', $id)->exists()) {
            DB::table('laporan_geolistrik')->where('id', $id)->update($payload);
        } else {
            DB::table('laporan_geolistrik')->insert(array_merge(['id' => $id], $payload));
        }

        $this->syncSeededPivotPetugas(
            'laporan_geolistrik_petugas',
            $id,
            $row['petugas'] ?? null,
            $admin->id,
            $waktuLaporan
        );

        if (! empty($row['fb'])) {
            $fb = $row['fb'];
            DB::table('feedback_geolistrik')
                ->where('id_laporan_geolistrik', $id)
                ->where('id', '!=', $fb['id'])
                ->delete();

            $fbWaktu = $waktuLaporan->copy()->addHours(4);
            $fbPayload = [
                'id_laporan_geolistrik' => $id,
                'id_validator'          => $admin->id,
                'jenis_feedback'        => $fb['jenis'],
                'pesan_feedback'        => $fb['pesan'],
                'lampiran'              => $fb['jenis'] !== 'ditolak' ? json_encode([self::STORAGE_SURAT_TUGAS_GEOLISTRIK]) : null,
                'created_at'            => $fbWaktu,
                'updated_at'            => $fbWaktu,
            ];
            if (DB::table('feedback_geolistrik')->where('id', $fb['id'])->exists()) {
                DB::table('feedback_geolistrik')->where('id', $fb['id'])->update($fbPayload);
            } else {
                DB::table('feedback_geolistrik')->insert(array_merge(['id' => $fb['id']], $fbPayload));
            }
        }

        if (! empty($row['survei'])) {
            $sv = $row['survei'];
            $waktuSurvei = $sv['time'] ?? $waktuLaporan->copy()->addDays(3);

            $svPayload = [
                'id_laporan_geolistrik' => $id,
                'id_petugas'            => $sv['petugas'],
                'tanggal_survei'        => $waktuSurvei->toDateString(),
                'catatan_hasil'         => $sv['catatan'],
                'dokumentasi'           => $sv['dok'],
                'created_at'            => $waktuSurvei,
                'updated_at'            => $waktuSurvei,
            ];

            if (DB::table('survei_geolistrik')->where('id', $sv['id'])->exists()) {
                DB::table('survei_geolistrik')->where('id', $sv['id'])->update($svPayload);
            } else {
                DB::table('survei_geolistrik')->insert(array_merge(['id' => $sv['id']], $svPayload));
            }

            $expectedTmaIds = array_column($sv['titik'] ?? [], 'id');
            DB::table('titik_mata_air')
                ->where('id_survei_geolistrik', $sv['id'])
                ->when(! empty($expectedTmaIds), fn ($q) => $q->whereNotIn('id', $expectedTmaIds))
                ->when(empty($expectedTmaIds), fn ($q) => $q)
                ->delete();

            foreach ($sv['titik'] ?? [] as $tIdx => $t) {
                $tCoord = $this->ensureUniqueValidCoordinate($idDesa, $t['coord'][0], $t['coord'][1]);
                $waktuTitik = $t['time'] ?? $waktuSurvei->copy()->addMinutes(30 + ($tIdx * 20));
                $tPayload = [
                    'id_survei_geolistrik' => $sv['id'],
                    'lokasi'               => DB::raw("ST_SetSRID(ST_MakePoint({$tCoord[0]}, {$tCoord[1]}), 4326)"),
                    'foto_scan'            => $t['foto'],
                    'keterangan'           => $t['ket'],
                    'created_at'           => $waktuTitik,
                    'updated_at'           => $waktuTitik,
                ];
                if (DB::table('titik_mata_air')->where('id', $t['id'])->exists()) {
                    DB::table('titik_mata_air')->where('id', $t['id'])->update($tPayload);
                } else {
                    DB::table('titik_mata_air')->insert(array_merge(['id' => $t['id']], $tPayload));
                }
            }
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // EMBUNG
    // ─────────────────────────────────────────────────────────────────────────

    private function seedEmbung(): void
    {
        $this->call(EmbungSeeder::class);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // KOREKSI OTOMATIS TITIK MELENCENG & PULAU KOSONG
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Memperbaiki titik koordinat yang berada di luar poligon desanya maupun titik di Puger Kulon
     * yang terlanjur jatuh ke pulau tak berpenghuni Nusa Barung (lat < -8.40).
     */
    private function fixMismatchedLegacyCoordinates(): void
    {
        // Khusus Puger Kulon (35.09.08.2004): pindahkan titik yang berada di Nusa Barung (lat < -8.40) ke daratan Part 11
        $pugerMainland = self::DESA_SETTLEMENT_ANCHORS[self::DESA_PUGER];
        foreach (['laporan_kekeringan', 'laporan_droping_air', 'laporan_geolistrik'] as $tbl) {
            DB::statement(
                "UPDATE {$tbl}
                 SET lokasi = ST_SetSRID(ST_MakePoint(?, ?), 4326)
                 WHERE id_desa = ? AND ST_Y(lokasi) < -8.40",
                [$pugerMainland[0], $pugerMainland[1], self::DESA_PUGER]
            );
        }

        // Perbaiki titik yang keluar batas administratif poligon desanya ke jangkar permukiman / PointOnSurface
        foreach (['laporan_kekeringan', 'laporan_droping_air', 'laporan_geolistrik'] as $tbl) {
            $outRows = DB::select("
                SELECT t.id, t.id_desa
                FROM {$tbl} t
                JOIN desa d ON d.id = t.id_desa
                WHERE NOT ST_Covers(d.lokasi, t.lokasi)
            ");
            foreach ($outRows as $row) {
                $coord = $this->fallbackCoordForDesa($row->id_desa);
                DB::statement(
                    "UPDATE {$tbl} SET lokasi = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?",
                    [$coord[0], $coord[1], $row->id]
                );
            }
        }

        // Sinkronkan titik survei lapangan & titik mata air bila melenceng dari poligon desa induknya
        DB::statement('
            UPDATE survei_lapangan s
            SET lokasi = l.lokasi
            FROM laporan_kekeringan l
            JOIN desa d ON d.id = l.id_desa
            WHERE s.id_laporan = l.id AND (NOT ST_Covers(d.lokasi, s.lokasi) OR (l.id_desa = ? AND ST_Y(s.lokasi) < -8.40))
        ', [self::DESA_PUGER]);

        DB::statement('
            UPDATE titik_mata_air tma
            SET lokasi = g.lokasi
            FROM survei_geolistrik sg
            JOIN laporan_geolistrik g ON g.id = sg.id_laporan_geolistrik
            JOIN desa d ON d.id = g.id_desa
            WHERE tma.id_survei_geolistrik = sg.id AND (NOT ST_Covers(d.lokasi, tma.lokasi) OR (g.id_desa = ? AND ST_Y(tma.lokasi) < -8.40))
        ', [self::DESA_PUGER]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SPATIAL & ASSET HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Memastikan koordinat berada di dalam poligon desa (dan di daratan jika Puger Kulon),
     * serta menggeser sangat halus (~40-90m) apabila koordinat persis sama sudah dipakai marker lain.
     */
    private function ensureUniqueValidCoordinate(string $idDesa, float $lng, float $lat): array
    {
        if (! $this->isPointValidForDesa($idDesa, $lng, $lat)) {
            [$lng, $lat] = $this->fallbackCoordForDesa($idDesa);
        }

        $key = sprintf('%.6f,%.6f', $lng, $lat);
        if (! isset($this->usedCoordinates[$key])) {
            $this->usedCoordinates[$key] = true;
            return [round($lng, 6), round($lat, 6)];
        }

        // Geser sedikit dalam radius permukiman (~50m - 220m) agar tidak menumpuk di piksel persis sama
        for ($step = 1; $step <= 16; $step++) {
            $angle = ($step * 45) * (M_PI / 180);
            $dist = 0.0005 * (intdiv($step - 1, 4) + 1);
            $candLng = round($lng + ($dist * cos($angle)), 6);
            $candLat = round($lat + ($dist * sin($angle)), 6);
            $candKey = sprintf('%.6f,%.6f', $candLng, $candLat);

            if (! isset($this->usedCoordinates[$candKey]) && $this->isPointValidForDesa($idDesa, $candLng, $candLat)) {
                $this->usedCoordinates[$candKey] = true;
                return [$candLng, $candLat];
            }
        }

        return [round($lng, 6), round($lat, 6)];
    }

    private function isPointValidForDesa(string $idDesa, float $lng, float $lat): bool
    {
        if ($idDesa === self::DESA_PUGER && $lat < -8.385) {
            return false; // Tolak wilayah Pulau Nusa Barung
        }

        $row = DB::selectOne(
            'SELECT ST_Covers(lokasi, ST_SetSRID(ST_MakePoint(?, ?), 4326)) as covers FROM desa WHERE id = ?',
            [$lng, $lat, $idDesa]
        );

        return (bool) ($row?->covers ?? false);
    }

    private function fallbackCoordForDesa(string $idDesa): array
    {
        if (isset(self::DESA_SETTLEMENT_ANCHORS[$idDesa])) {
            $anchor = self::DESA_SETTLEMENT_ANCHORS[$idDesa];
            if ($this->isPointValidForDesa($idDesa, $anchor[0], $anchor[1])) {
                return [$anchor[0], $anchor[1]];
            }
        }

        $desa = DB::table('desa')
            ->selectRaw('ST_X(ST_PointOnSurface(lokasi)) as lng, ST_Y(ST_PointOnSurface(lokasi)) as lat')
            ->where('id', $idDesa)
            ->first();

        return $desa ? [(float) $desa->lng, (float) $desa->lat] : [113.7020, -8.1686];
    }

    private function seedDummyAssets(): void
    {
        $mappings = [
            self::ASSET_KEKERINGAN_SAWAH => [self::STORAGE_KEKERINGAN_SAWAH],
            self::ASSET_KEKERINGAN_SUMUR => [self::STORAGE_KEKERINGAN_SUMUR],
            self::ASSET_KEKERINGAN_TANAH => [self::STORAGE_KEKERINGAN_TANAH],
            self::ASSET_DROPING_TANDON   => [self::STORAGE_DROPING_TANDON, self::STORAGE_SURVEI_DROPING_1],
            self::ASSET_GEOLISTRIK_LAHAN => [self::STORAGE_GEOLISTRIK_LAHAN],
            self::ASSET_MATA_AIR_SCAN    => [self::STORAGE_MATA_AIR_1, self::STORAGE_MATA_AIR_2, self::STORAGE_SURVEI_GEO_1],
            self::ASSET_GEO_SCAN_2       => [self::STORAGE_MATA_AIR_3, self::STORAGE_SURVEI_GEO_2],
            self::ASSET_GEO_SCAN_3       => [self::STORAGE_MATA_AIR_4, self::STORAGE_SURVEI_GEO_3],
            self::ASSET_GEO_TIDAK_LAYAK  => [self::STORAGE_SURVEI_GEO_4],
            self::ASSET_SURVEI_LAPANGAN  => [self::STORAGE_SURVEI_LAPANGAN_2026, self::STORAGE_SURVEI_LAPANGAN_2025],
        ];

        $disk = config('filesystems.default_upload_disk', 'public');
        $fileStorage = new FileStorageService($disk);

        foreach ($mappings as $assetFilename => $targetPaths) {
            $sourcePath = module_path('Laporan', 'database/data/' . $assetFilename);
            if (! File::exists($sourcePath)) {
                $this->command?->warn("Aset dummy tidak ditemukan: {$sourcePath}");
                continue;
            }

            $content = File::get($sourcePath);
            foreach ($targetPaths as $targetPath) {
                Storage::disk($disk)->put($targetPath, $content);
                $fileStorage->generateThumbnailFromExisting($targetPath, force: true);
            }
        }

        $pdfMappings = [
            self::ASSET_SURAT_TUGAS_KEKERINGAN  => [self::STORAGE_SURAT_TUGAS_KEKERINGAN],
            self::ASSET_SURAT_TUGAS_DROPING_AIR => [self::STORAGE_SURAT_TUGAS_DROPING_AIR],
            self::ASSET_SURAT_TUGAS_GEOLISTRIK  => [self::STORAGE_SURAT_TUGAS_GEOLISTRIK],
        ];

        foreach ($pdfMappings as $assetFilename => $targetPaths) {
            $sourcePath = module_path('Laporan', 'database/data/' . $assetFilename);
            if (! File::exists($sourcePath)) {
                $this->command?->warn("Aset PDF dummy tidak ditemukan: {$sourcePath}");
                continue;
            }

            $content = File::get($sourcePath);
            foreach ($targetPaths as $targetPath) {
                Storage::disk($disk)->put($targetPath, $content);
            }
        }
    }

    private function toPgArrayLiteral(array $items): string
    {
        $escaped = array_map(
            fn ($item) => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $item) . '"',
            $items
        );

        return '{' . implode(',', $escaped) . '}';
    }

    private function kekeringanDummySchedule(): array
    {
        return [
            'KKR261000001' => [
                'laporan'  => $this->dummyTimestamp(21, 8, 15, 12),
                'feedback' => $this->dummyTimestamp(20, 10, 42, 5),
                'survei'   => $this->dummyTimestamp(19, 13, 30, 0),
            ],
            'KKR261000002' => [
                'laporan'  => $this->dummyTimestamp(14, 14, 20, 45),
                'feedback' => $this->dummyTimestamp(13, 9, 10, 30),
            ],
            'KKR261000003' => [
                'laporan'  => $this->dummyTimestamp(9, 19, 5, 18),
                'feedback' => $this->dummyTimestamp(8, 11, 25, 40),
            ],
            'KKR261000004' => [
                'laporan'  => $this->dummyTimestamp(2, 7, 48, 33),
            ],
            'KKR261000005' => [
                'laporan'  => $this->dummyTimestamp(2, 16, 35, 9),
            ],
        ];
    }

    private function dropingAirDummySchedule(): array
    {
        return [
            'DRP261000001' => [
                'laporan'           => $this->dummyTimestamp(16, 8, 5, 10),
                'waktu_ubah_status' => $this->dummyTimestamp(16, 11, 20, 0),
            ],
            'DRP261000002' => [
                'laporan'           => $this->dummyTimestamp(7, 13, 55, 42),
                'waktu_ubah_status' => $this->dummyTimestamp(7, 15, 10, 0),
            ],
            'DRP261000003' => [
                'laporan'           => $this->dummyTimestamp(3, 21, 18, 5),
                'waktu_ubah_status' => null,
            ],
        ];
    }

    private function geolistrikDummySchedule(): array
    {
        return [
            'laporan' => $this->dummyTimestamp(20, 9, 30, 14),
            'survei'  => $this->dummyTimestamp(10, 14, 15, 0),
            'titik'   => [
                $this->dummyTimestamp(10, 14, 45, 20),
                $this->dummyTimestamp(10, 15, 12, 35),
            ],
        ];
    }

    private function dummyTimestamp(int $daysAgo, int $hourWib, int $minute, int $second = 0): Carbon
    {
        return Carbon::now('Asia/Jakarta')
            ->subDays($daysAgo)
            ->setTime($hourWib, $minute, $second)
            ->utc();
    }

    private function dummyTimestampDate(int $year, int $month, int $day, int $hourWib, int $minute, int $second = 0): Carbon
    {
        return Carbon::create($year, $month, $day, $hourWib, $minute, $second, 'Asia/Jakarta')->utc();
    }

    private static function ensureDesaPumExists(string $kodePum): string
    {
        $exists = DB::table('desa')->where('id', $kodePum)->whereNull('deleted_at')->exists();
        if ($exists) {
            return $kodePum;
        }

        $kecamatanPrefix = substr($kodePum, 0, 8);
        $fallbackKec = DB::table('desa')->where('id', 'like', $kecamatanPrefix . '%')->whereNull('deleted_at')->value('id');
        if ($fallbackKec) {
            return $fallbackKec;
        }

        return (string) DB::table('desa')->whereNull('deleted_at')->value('id');
    }

    /**
     * Semai tim penugasan petugas ke tabel pivot secara idempoten (minimal 2 petugas bila ditugaskan).
     *
     * @param  string|array<int, string>|null  $rawPetugas
     */
    private function syncSeededPivotPetugas(
        string $pivotTable,
        string $idLaporan,
        string|array|null $rawPetugas,
        string $adminId,
        Carbon $timestamp
    ): void {
        if (empty($rawPetugas)) {
            DB::table($pivotTable)->where('id_laporan', $idLaporan)->delete();

            return;
        }

        $teamIds = is_array($rawPetugas) ? array_values(array_unique($rawPetugas)) : [$rawPetugas];

        if (count($teamIds) < 2) {
            foreach ($this->petugasIdsPool as $candidateId) {
                if (! in_array($candidateId, $teamIds, true)) {
                    $teamIds[] = $candidateId;
                    if (count($teamIds) >= 2) {
                        break;
                    }
                }
            }
        }

        DB::table($pivotTable)
            ->where('id_laporan', $idLaporan)
            ->whereNotIn('id_petugas', $teamIds)
            ->delete();

        $existingIds = DB::table($pivotTable)
            ->where('id_laporan', $idLaporan)
            ->pluck('id_petugas')
            ->all();

        foreach ($teamIds as $petugasId) {
            if (in_array($petugasId, $existingIds, true)) {
                continue;
            }

            DB::table($pivotTable)->insert([
                'id_laporan'      => $idLaporan,
                'id_petugas'      => $petugasId,
                'ditugaskan_oleh' => $adminId,
                'created_at'      => $timestamp,
                'updated_at'      => $timestamp,
            ]);
        }

        $this->syncSeededRiwayatPenugasan($pivotTable, $idLaporan, $teamIds, $adminId, $timestamp);
    }

    /**
     * Semai riwayat penugasan petugas secara idempoten mengikuti data tim pivot seeder.
     *
     * @param  array<int, string>  $teamIds
     */
    private function syncSeededRiwayatPenugasan(
        string $pivotTable,
        string $idLaporan,
        array $teamIds,
        string $adminId,
        Carbon $timestamp
    ): void {
        $jenisMap = [
            'laporan_kekeringan_petugas'  => RiwayatPenugasan::JENIS_KEKERINGAN,
            'laporan_droping_air_petugas' => RiwayatPenugasan::JENIS_DROPING_AIR,
            'laporan_geolistrik_petugas'  => RiwayatPenugasan::JENIS_GEOLISTRIK,
        ];

        $jenisLaporan = $jenisMap[$pivotTable] ?? null;
        if ($jenisLaporan === null || $teamIds === []) {
            return;
        }

        $existingCount = DB::table('riwayat_penugasan_petugas')
            ->where('jenis_laporan', $jenisLaporan)
            ->where('id_laporan', $idLaporan)
            ->whereNull('deleted_at')
            ->count();

        if ($existingCount > 0) {
            return;
        }

        $buildSnapshot = static function (array $ids): array {
            $usersById = User::query()
                ->whereIn('id', $ids)
                ->get(['id', 'nama_panjang'])
                ->keyBy('id');

            return array_values(array_map(static function (string $id) use ($usersById): array {
                return [
                    'id'           => $id,
                    'nama_panjang' => $usersById->get($id)?->nama_panjang ?? $id,
                ];
            }, $ids));
        };

        // Simulasikan pergantian tim pada dua tiket contoh agar UI riwayat memiliki histori multi-entri realistis
        if (in_array($idLaporan, ['KKR261000001', 'DRP261000001'], true) && count($this->petugasIdsPool) >= 3) {
            $initialTeam = [$this->petugasIdsPool[0], $this->petugasIdsPool[2]];
            $awalAt = $timestamp->copy()->addMinutes(5);

            RiwayatPenugasan::create([
                'id'               => KeygenService::generateEntityId(table: 'riwayat_penugasan_petugas', prefix: 'RWP', pkColumn: 'id'),
                'jenis_laporan'    => $jenisLaporan,
                'id_laporan'       => $idLaporan,
                'ditugaskan_oleh'  => $adminId,
                'sumber'           => RiwayatPenugasan::SUMBER_FEEDBACK,
                'petugas_ids'      => $initialTeam,
                'petugas_snapshot' => $buildSnapshot($initialTeam),
                'catatan'          => 'Penugasan awal tim lapangan saat validasi.',
                'created_at'       => $awalAt,
                'updated_at'       => $awalAt,
            ]);

            $reassignedAt = $timestamp->copy()->addMinutes(20);
            RiwayatPenugasan::create([
                'id'               => KeygenService::generateEntityId(table: 'riwayat_penugasan_petugas', prefix: 'RWP', pkColumn: 'id'),
                'jenis_laporan'    => $jenisLaporan,
                'id_laporan'       => $idLaporan,
                'ditugaskan_oleh'  => $adminId,
                'sumber'           => RiwayatPenugasan::SUMBER_TUGASKAN,
                'petugas_ids'      => $teamIds,
                'petugas_snapshot' => $buildSnapshot($teamIds),
                'catatan'          => 'Pembaruan komposisi tim petugas lapangan.',
                'created_at'       => $reassignedAt,
                'updated_at'       => $reassignedAt,
            ]);

            return;
        }

        RiwayatPenugasan::create([
            'id'               => KeygenService::generateEntityId(table: 'riwayat_penugasan_petugas', prefix: 'RWP', pkColumn: 'id'),
            'jenis_laporan'    => $jenisLaporan,
            'id_laporan'       => $idLaporan,
            'ditugaskan_oleh'  => $adminId,
            'sumber'           => RiwayatPenugasan::SUMBER_FEEDBACK,
            'petugas_ids'      => $teamIds,
            'petugas_snapshot' => $buildSnapshot($teamIds),
            'catatan'          => 'Penugasan tim petugas lapangan.',
            'created_at'       => $timestamp,
            'updated_at'       => $timestamp,
        ]);
    }
}
