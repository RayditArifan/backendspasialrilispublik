<?php

namespace Tests\Unit;

use App\Services\FileStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class FileStorageServiceTest extends TestCase
{
    protected FileStorageService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->service = new FileStorageService('public');
    }

    public function test_can_store_and_normalize_image_to_webp(): void
    {
        // Buat file fake image JPEG 2000x2000 px
        $file = UploadedFile::fake()->image('avatar.jpg', 2400, 1800);

        $path = $this->service->storeImage($file, FileStorageService::DIR_LAPORAN_KEKERINGAN);

        // Path harus berakhiran .webp dan mengikuti format Kekeringan-YYYY-MM-RandomID10.webp
        $this->assertStringEndsWith('.webp', $path);
        $this->assertStringStartsWith('laporan/kekeringan/', $path);
        $this->assertMatchesRegularExpression(
            '/^laporan\/kekeringan\/Kekeringan-\d{4}-\d{2}-[a-z0-9]{10}\.webp$/',
            $path
        );

        // File harus ada di fake disk
        Storage::disk('public')->assertExists($path);

        // Dimensi hasil kompresi default harus <= 1280
        $content = Storage::disk('public')->get($path);
        $image = @imagecreatefromstring($content);
        $this->assertNotFalse($image);
        $this->assertLessThanOrEqual(1280, imagesx($image));
        $this->assertLessThanOrEqual(1280, imagesy($image));
        imagedestroy($image);
    }

    public function test_can_store_pdf_document_without_destructive_reencode(): void
    {
        $dummyPdfContent = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";
        $file = UploadedFile::fake()->createWithContent('surat.pdf', $dummyPdfContent);

        $path = $this->service->storeDocument($file, FileStorageService::DIR_FEEDBACK_LAPORAN);

        $this->assertStringEndsWith('.pdf', $path);
        $this->assertStringStartsWith('feedback/laporan/', $path);
        $this->assertMatchesRegularExpression(
            '/^feedback\/laporan\/FeedbackLaporan-\d{4}-\d{2}-[a-z0-9]{10}\.pdf$/',
            $path
        );
        Storage::disk('public')->assertExists($path);
        $this->assertEquals($dummyPdfContent, Storage::disk('public')->get($path));
    }

    public function test_rejects_unsupported_file_mime_type(): void
    {
        $file = UploadedFile::fake()->create('malicious.php', 10, 'application/x-php');

        $this->expectException(InvalidArgumentException::class);
        $this->service->storeImage($file, FileStorageService::DIR_LAPORAN_KEKERINGAN);
    }

    public function test_can_replace_file_and_clean_up_old_file(): void
    {
        // Simpan file pertama
        $file1 = UploadedFile::fake()->image('old.png', 500, 500);
        $oldPath = $this->service->storeImage($file1, FileStorageService::DIR_LAPORAN_KEKERINGAN);
        Storage::disk('public')->assertExists($oldPath);

        // Ganti dengan file kedua
        $file2 = UploadedFile::fake()->image('new.jpg', 600, 600);
        $newPath = $this->service->replaceFile($oldPath, $file2, FileStorageService::DIR_LAPORAN_KEKERINGAN);

        // File lama terhapus, file baru ada
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);
    }

    public function test_gracefully_handles_deletion_of_non_existent_file(): void
    {
        $deleted = $this->service->deleteFile('laporan/kekeringan/does-not-exist.webp');
        $this->assertFalse($deleted);
    }

    public function test_normalizes_non_standard_jpeg_mime_types(): void
    {
        $image = imagecreatetruecolor(100, 100);
        ob_start();
        imagejpeg($image);
        $jpegData = ob_get_clean();
        imagedestroy($image);

        $file = UploadedFile::fake()->createWithContent('custom.jpg', $jpegData);
        $path = $this->service->storeImage($file, FileStorageService::DIR_LAPORAN_KEKERINGAN);

        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_can_generate_url_from_path(): void
    {
        $this->assertNull($this->service->url(null));
        $this->assertNull($this->service->url('   '));
        $this->assertNull($this->service->url('/storage/'));
        $this->assertEquals('https://example.com/foto.jpg', $this->service->url('https://example.com/foto.jpg'));

        $url = $this->service->url('laporan/test.webp');
        $this->assertStringContainsString('/storage/laporan/test.webp', $url);

        // Normalisasi path manual yang sudah diawali storage/ atau backslash agar tidak double /storage/storage/
        foreach ([
            'storage/laporan/test.webp',
            '/storage/laporan/test.webp',
            'Storage\\laporan\\test.webp',
            '/storage/storage/laporan/test.webp',
        ] as $variant) {
            $normalizedUrl = $this->service->url($variant);
            $this->assertSame($url, $normalizedUrl);
            $this->assertStringNotContainsString('/storage/storage/', $normalizedUrl);
        }
    }

    public function test_generate_filename_format_and_random_id_length(): void
    {
        $currentPeriod = now()->format('Y-m');

        // Test direktori droping-air
        $dropingName = $this->service->generateFilename(FileStorageService::DIR_LAPORAN_DROPING_AIR, 'webp');
        $this->assertMatchesRegularExpression("/^Dropingair-{$currentPeriod}-[a-z0-9]{10}\.webp$/", $dropingName);

        // Test direktori survei lapangan
        $surveiName = $this->service->generateFilename(FileStorageService::DIR_SURVEI_LAPANGAN, 'webp');
        $this->assertMatchesRegularExpression("/^SurveiLapangan-{$currentPeriod}-[a-z0-9]{10}\.webp$/", $surveiName);

        // Test custom prefix override
        $customName = $this->service->generateFilename('custom/dir', 'pdf', 'LaporanKhusus');
        $this->assertMatchesRegularExpression("/^LaporanKhusus-{$currentPeriod}-[a-z0-9]{10}\.pdf$/", $customName);

        // Verifikasi dua kali generate menghasilkan RandomID berbeda (tidak kolisi)
        $name1 = $this->service->generateFilename(FileStorageService::DIR_LAPORAN_DROPING_AIR, 'webp');
        $name2 = $this->service->generateFilename(FileStorageService::DIR_LAPORAN_DROPING_AIR, 'webp');
        $this->assertNotEquals($name1, $name2);
    }

    public function test_can_store_palette_png_image_to_webp(): void
    {
        $paletteImage = imagecreate(200, 150);
        imagecolorallocate($paletteImage, 255, 255, 255);
        $red = imagecolorallocate($paletteImage, 220, 38, 38);
        imagefilledrectangle($paletteImage, 20, 20, 180, 130, $red);

        ob_start();
        imagepng($paletteImage);
        $pngBinary = ob_get_clean();
        imagedestroy($paletteImage);

        $file = UploadedFile::fake()->createWithContent('palette.png', $pngBinary);
        $path = $this->service->storeImage($file, FileStorageService::DIR_LAPORAN_KEKERINGAN);

        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_store_image_generates_thumbnail_for_large_and_fast_path_webp(): void
    {
        // 1. Upload gambar besar (2400x1800)
        $largeFile = UploadedFile::fake()->image('large.jpg', 2400, 1800);
        $largePath = $this->service->storeImage($largeFile, FileStorageService::DIR_LAPORAN_GEOLISTRIK);
        $largeThumbPath = $this->service->thumbnailPath($largePath);

        $this->assertNotNull($largeThumbPath);
        $this->assertStringContainsString('/thumbs/', $largeThumbPath);
        Storage::disk('public')->assertExists($largeThumbPath);

        $thumbContent = Storage::disk('public')->get($largeThumbPath);
        $thumbImage = @imagecreatefromstring($thumbContent);
        $this->assertNotFalse($thumbImage);
        $this->assertLessThanOrEqual(FileStorageService::THUMBNAIL_MAX_WIDTH, imagesx($thumbImage));
        $this->assertLessThanOrEqual(FileStorageService::THUMBNAIL_MAX_HEIGHT, imagesy($thumbImage));
        imagedestroy($thumbImage);

        // 2. Upload WebP <= 100 KB (kena fast-path) tetap harus menghasilkan thumbnail
        $canvas = imagecreatetruecolor(800, 600);
        $blue = imagecolorallocate($canvas, 30, 144, 255);
        imagefilledrectangle($canvas, 0, 0, 800, 600, $blue);
        ob_start();
        imagewebp($canvas, null, 75);
        $webpBinary = ob_get_clean();
        imagedestroy($canvas);

        $smallWebp = UploadedFile::fake()->createWithContent('fastpath.webp', $webpBinary);
        $fastPath = $this->service->storeImage($smallWebp, FileStorageService::DIR_LAPORAN_GEOLISTRIK);
        $fastThumbPath = $this->service->thumbnailPath($fastPath);

        $this->assertNotNull($fastThumbPath);
        Storage::disk('public')->assertExists($fastThumbPath);
        $this->assertSame($this->service->url($fastThumbPath), $this->service->thumbnailUrl($fastPath));
    }

    public function test_thumbnail_url_handles_fallback_pdf_and_external_urls(): void
    {
        // PDF tidak memiliki thumbnail
        $this->assertNull($this->service->thumbnailPath('survei/lapangan/laporan.pdf'));
        $this->assertNull($this->service->thumbnailUrl('survei/lapangan/laporan.pdf'));
        $this->assertNull($this->service->thumbnailUrl('https://example.com/dokumen.pdf'));

        // URL eksternal gambar mengembalikan URL aslinya sebagai fallback
        $this->assertSame('https://example.com/foto.jpg', $this->service->thumbnailUrl('https://example.com/foto.jpg'));

        // File gambar lokal yang belum memiliki thumbnail fallback ke URL asli (tanpa 404)
        $legacyPath = 'laporan/kekeringan/Kekeringan-2026-10-legacy001.webp';
        Storage::disk('public')->put($legacyPath, 'dummy');
        $this->assertSame($this->service->url($legacyPath), $this->service->thumbnailUrl($legacyPath));
        $this->assertNull($this->service->thumbnailUrl($legacyPath, fallbackToOriginal: false));
    }

    public function test_delete_and_replace_file_also_cleans_up_thumbnail(): void
    {
        $file1 = UploadedFile::fake()->image('old.png', 700, 700);
        $oldPath = $this->service->storeImage($file1, FileStorageService::DIR_LAPORAN_KEKERINGAN);
        $oldThumb = $this->service->thumbnailPath($oldPath);

        Storage::disk('public')->assertExists($oldPath);
        Storage::disk('public')->assertExists($oldThumb);

        $file2 = UploadedFile::fake()->image('new.jpg', 700, 700);
        $newPath = $this->service->replaceFile($oldPath, $file2, FileStorageService::DIR_LAPORAN_KEKERINGAN);
        $newThumb = $this->service->thumbnailPath($newPath);

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertMissing($oldThumb);
        Storage::disk('public')->assertExists($newPath);
        Storage::disk('public')->assertExists($newThumb);
    }

    public function test_generate_thumbnail_from_existing_is_idempotent(): void
    {
        $file = UploadedFile::fake()->image('existing.jpg', 900, 600);
        $path = $this->service->storeImage($file, FileStorageService::DIR_TITIK_MATA_AIR, generateThumbnail: false);
        $thumbPath = $this->service->thumbnailPath($path);

        Storage::disk('public')->assertMissing($thumbPath);

        $this->assertTrue($this->service->generateThumbnailFromExisting($path));
        Storage::disk('public')->assertExists($thumbPath);

        // Tanpa --force, tidak dibuat ulang
        $this->assertFalse($this->service->generateThumbnailFromExisting($path, force: false));
        // Dengan --force, dibuat ulang
        $this->assertTrue($this->service->generateThumbnailFromExisting($path, force: true));
    }

    public function test_can_detect_heic_iphone_and_compress_gif_to_webp(): void
    {
        // 1. GIF dikompresi ke WebP
        $gifImage = imagecreatetruecolor(120, 120);
        ob_start();
        imagegif($gifImage);
        $gifBinary = ob_get_clean();
        imagedestroy($gifImage);

        $gifFile = UploadedFile::fake()->createWithContent('anim.gif', $gifBinary);
        $gifPath = $this->service->storeDocument($gifFile, FileStorageService::DIR_SURVEI_DROPING_AIR);
        $this->assertStringEndsWith('.webp', $gifPath);
        $this->assertStringStartsWith('survei/droping-air/SurveiDropingAir-', $gifPath);
        Storage::disk('public')->assertExists($gifPath);

        // 2. HEIC iPhone terdeteksi lewat ISO BMFF ftypheic magic bytes & disimpan aman
        $heicHeader = "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic";
        $heicFile = UploadedFile::fake()->createWithContent('IMG_0001.heic', $heicHeader);

        $this->assertTrue($this->service->isSupportedDocument($heicFile));
        $heicPath = $this->service->storeDocument($heicFile, FileStorageService::DIR_SURVEI_DROPING_AIR);
        $this->assertStringStartsWith('survei/droping-air/SurveiDropingAir-', $heicPath);
        Storage::disk('public')->assertExists($heicPath);
    }
}
