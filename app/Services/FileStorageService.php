<?php

namespace App\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class FileStorageService
{
    // ─── Folder Constants ────────────────────────────────────────────────────────

    public const DIR_LAPORAN_KEKERINGAN = 'laporan/kekeringan';

    public const DIR_LAPORAN_DROPING_AIR = 'laporan/droping-air';

    public const DIR_LAPORAN_GEOLISTRIK = 'laporan/geolistrik';

    public const DIR_SURVEI_LAPANGAN = 'survei/lapangan';

    public const DIR_SURVEI_DROPING_AIR = 'survei/droping-air';

    public const DIR_SURVEI_GEOLISTRIK = 'survei/geolistrik';

    public const DIR_FEEDBACK_LAPORAN = 'feedback/laporan';

    public const DIR_FEEDBACK_DROPING_AIR = 'feedback/droping-air';

    public const DIR_FEEDBACK_GEOLISTRIK = 'feedback/geolistrik';

    public const DIR_TITIK_MATA_AIR = 'mata-air';

    public const DIR_KATALOG = 'katalog';

    // ─── Directory to Prefix Mapping ─────────────────────────────────────────────
    public const DIRECTORY_PREFIX_MAP = [
        self::DIR_LAPORAN_DROPING_AIR => 'Dropingair',
        self::DIR_LAPORAN_KEKERINGAN => 'Kekeringan',
        self::DIR_LAPORAN_GEOLISTRIK => 'Geolistrik',
        self::DIR_SURVEI_LAPANGAN => 'SurveiLapangan',
        self::DIR_SURVEI_DROPING_AIR => 'SurveiDropingAir',
        self::DIR_SURVEI_GEOLISTRIK => 'SurveiGeolistrik',
        self::DIR_FEEDBACK_LAPORAN => 'FeedbackLaporan',
        self::DIR_FEEDBACK_DROPING_AIR => 'FeedbackDropingair',
        self::DIR_FEEDBACK_GEOLISTRIK => 'FeedbackGeolistrik',
        self::DIR_TITIK_MATA_AIR => 'MataAir',
        self::DIR_KATALOG => 'Katalog',
    ];

    // ─── Allowed Mime Types (Checked via binary magic bytes) ─────────────────────
    public const ALLOWED_IMAGE_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/avif',
        'image/gif',
        'image/bmp',
        'image/heic',
        'image/heif',
        'image/heic-sequence',
        'image/heif-sequence',
    ];

    public const ALLOWED_DOCUMENT_MIMES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/avif',
        'image/gif',
        'image/bmp',
        'image/heic',
        'image/heif',
        'image/heic-sequence',
        'image/heif-sequence',
    ];

    public const DOCUMENT_VALIDATION_MIMES_RULE = 'mimetypes:application/pdf,image/jpeg,image/png,image/webp,image/avif,image/gif,image/bmp,image/heic,image/heif,image/heic-sequence,image/heif-sequence';

    public const THUMBNAIL_DIR = 'thumbs';

    public const THUMBNAIL_MAX_WIDTH = 360;

    public const THUMBNAIL_MAX_HEIGHT = 360;

    public const THUMBNAIL_QUALITY = 68;

    public const THUMBNAIL_TARGET_MAX_BYTES = 20 * 1024;

    public const IMAGE_EXTENSIONS = [
        'jpg',
        'jpeg',
        'png',
        'webp',
        'avif',
        'gif',
        'bmp',
        'heic',
        'heif',
    ];

    protected string $disk;

    public function __construct(?string $disk = null)
    {
        $this->disk = $disk ?? config('filesystems.default_upload_disk', 'public');
    }

    /**
     * Dapatkan nama disk yang digunakan.
     */
    public function getDisk(): string
    {
        return $this->disk;
    }

    /**
     * Cek apakah file yang diunggah merupakan dokumen/gambar yang didukung (termasuk HEIC/HEIF via magic bytes).
     */
    public function isSupportedDocument(UploadedFile $file): bool
    {
        return in_array($this->detectRealMime($file), self::ALLOWED_DOCUMENT_MIMES, true);
    }

    /**
     * Cek apakah file yang diunggah merupakan gambar yang didukung (termasuk HEIC/HEIF via magic bytes).
     */
    public function isSupportedImage(UploadedFile $file): bool
    {
        return in_array($this->detectRealMime($file), self::ALLOWED_IMAGE_MIMES, true);
    }

    /**
     * Dapatkan URL publik dari relative storage path.
     */
    public function url(?string $path): ?string
    {
        $cleanPath = is_string($path) ? trim($path) : '';
        if ($cleanPath === '') {
            return null;
        }

        // Jika path sudah merupakan URL lengkap (misal foto eksternal atau URL publik absolut)
        if ($this->isExternalUrl($cleanPath)) {
            return $cleanPath;
        }

        $normalized = $this->normalizeStoragePath($cleanPath);
        if ($normalized === null) {
            return null;
        }

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($this->disk);

        return $disk->url($normalized);
    }

    /**
     * Turunkan relative storage path thumbnail WebP dari path gambar asli.
     */
    public function thumbnailPath(?string $path): ?string
    {
        $normalized = $this->normalizeStoragePath($path);
        if ($normalized === null) {
            return null;
        }

        $extension = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
        if (! in_array($extension, self::IMAGE_EXTENSIONS, true)) {
            return null;
        }

        $dir = pathinfo($normalized, PATHINFO_DIRNAME);
        $name = pathinfo($normalized, PATHINFO_FILENAME);
        if ($name === '') {
            return null;
        }

        if ($dir === '.' || $dir === '') {
            return self::THUMBNAIL_DIR.'/'.$name.'.webp';
        }

        if (basename($dir) === self::THUMBNAIL_DIR) {
            return $dir.'/'.$name.'.webp';
        }

        return $dir.'/'.self::THUMBNAIL_DIR.'/'.$name.'.webp';
    }

    /**
     * Dapatkan URL publik thumbnail dari relative storage path (dengan fallback aman ke URL asli).
     */
    public function thumbnailUrl(?string $path, bool $fallbackToOriginal = true): ?string
    {
        $cleanPath = is_string($path) ? trim($path) : '';
        if ($cleanPath === '') {
            return null;
        }

        if ($this->isExternalUrl($cleanPath)) {
            $urlPath = (string) (parse_url($cleanPath, PHP_URL_PATH) ?? '');
            if (strtolower(pathinfo($urlPath, PATHINFO_EXTENSION)) === 'pdf') {
                return null;
            }

            return $fallbackToOriginal ? $cleanPath : null;
        }

        $thumbPath = $this->thumbnailPath($cleanPath);
        if ($thumbPath === null) {
            return null;
        }

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($this->disk);

        // Pada disk lokal, pastikan file thumbnail benar-benar ada sebelum mengembalikan URL-nya
        // agar foto lama sebelum fitur thumbnail tidak menghasilkan 404.
        if (config("filesystems.disks.{$this->disk}.driver") === 'local') {
            if ($disk->exists($thumbPath)) {
                return $disk->url($thumbPath);
            }

            return $fallbackToOriginal ? $this->url($cleanPath) : null;
        }

        return $disk->url($thumbPath);
    }

    /**
     * Generate nama file terstruktur anti-scraping: {Prefix}-{YYYY}-{MM}-{RandomId10}.{extension}
     * Contoh: Dropingair-2026-11-a8f9c2d1b4.webp
     */
    public function generateFilename(string $directory, string $extension, ?string $customPrefix = null): string
    {
        $cleanDir = trim($directory, '/');
        $prefix = $customPrefix
            ?? self::DIRECTORY_PREFIX_MAP[$cleanDir]
            ?? Str::studly(basename($cleanDir) ?: 'File');

        $period = now()->format('Y-m');
        $randomId = Str::lower(Str::random(10));
        $ext = ltrim($extension, '.');

        return "{$prefix}-{$period}-{$randomId}.{$ext}";
    }

    /**
     * Simpan satu file gambar dengan kompresi & normalisasi ke WebP.
     *
     * @param  string  $directory  (Gunakan konstanta DIR_*)
     * @param  int  $maxWidth  (Maksimal lebar, default 1280px)
     * @param  int  $maxHeight  (Maksimal tinggi, default 1280px)
     * @param  int  $quality  (Kualitas WebP 1-100, default 75)
     * @param  string|null  $customPrefix  (Opsional prefix nama file)
     * @return string Relative storage path (misal: "laporan/droping-air/Dropingair-2026-11-a8f9c2d1b4.webp")
     */
    public function storeImage(
        UploadedFile $file,
        string $directory,
        int $maxWidth = 1280,
        int $maxHeight = 1280,
        int $quality = 75,
        ?string $customPrefix = null,
        bool $generateThumbnail = true
    ): string {
        $realMime = $this->detectRealMime($file);
        if (! in_array($realMime, self::ALLOWED_IMAGE_MIMES, true)) {
            throw new InvalidArgumentException("Tipe file tidak didukung: {$realMime}. Hanya JPG, PNG, WebP, AVIF, GIF, BMP, atau HEIC/HEIF yang diizinkan.");
        }

        $sourcePath = $file->getRealPath();
        $extension = 'webp';
        $binary = '';

        // Jika sudah WebP kecil (<= 100 KB) dengan dimensi normal, simpan tanpa re-encode ulang
        if ($sourcePath && $this->shouldStoreWebpDirectly($file, $realMime, $sourcePath, $maxWidth, $maxHeight)) {
            $binary = (string) file_get_contents($sourcePath);
        } elseif ($sourcePath) {
            // Lakukan normalisasi & konversi ke WebP (fallback ekstensi asli bila decoder HEIC/AVIF belum tersedia di server)
            $result = $this->normalizePathToWebp(
                $sourcePath,
                $realMime,
                $maxWidth,
                $maxHeight,
                $quality,
                fallbackToRawOnFailure: true,
                fallbackExtension: $file->getClientOriginalExtension() ?: null
            );

            $extension = $result['extension'] ?? $this->resolveFallbackExtension($realMime, $file->getClientOriginalExtension() ?: null);
            $binary = $result['binary'] ?? (string) file_get_contents($sourcePath);
        }

        $filename = $this->generateFilename($directory, $extension, $customPrefix);
        $targetPath = trim($directory, '/').'/'.$filename;

        Storage::disk($this->disk)->put($targetPath, $binary);

        if ($generateThumbnail && $sourcePath) {
            $this->storeThumbnailFromPath($sourcePath, $realMime, $targetPath);
        }

        return $targetPath;
    }

    /**
     * Buat thumbnail WebP untuk file gambar yang sudah tersimpan di storage disk.
     */
    public function generateThumbnailFromExisting(string $originalPath, bool $force = false): bool
    {
        $normalized = $this->normalizeStoragePath($originalPath);
        if ($normalized === null) {
            return false;
        }

        $thumbPath = $this->thumbnailPath($normalized);
        if ($thumbPath === null || $thumbPath === $normalized) {
            return false;
        }

        $disk = Storage::disk($this->disk);
        if (! $disk->exists($normalized)) {
            return false;
        }

        if (! $force && $disk->exists($thumbPath)) {
            return false;
        }

        $rawBinary = $disk->get($normalized);
        if ($rawBinary === null || $rawBinary === '') {
            return false;
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'thumb_');
        if ($tempFile === false) {
            return false;
        }

        try {
            file_put_contents($tempFile, $rawBinary);
            $mime = $this->detectRealMimeFromPath($tempFile);
            if (! in_array($mime, self::ALLOWED_IMAGE_MIMES, true)) {
                return false;
            }

            return $this->storeThumbnailFromPath($tempFile, $mime, $normalized);
        } finally {
            @unlink($tempFile);
        }
    }

    /**
     * Simpan satu file dokumen (PDF atau gambar scan) tanpa kompresi destruktif.
     *
     * @return string Relative storage path (misal: "feedback/laporan/FeedbackLaporan-2026-11-a8f9c2d1b4.pdf")
     */
    public function storeDocument(
        UploadedFile $file,
        string $directory,
        ?string $customPrefix = null,
        bool $generateThumbnail = true
    ): string {
        $realMime = $this->detectRealMime($file);
        if (! in_array($realMime, self::ALLOWED_DOCUMENT_MIMES, true)) {
            throw new InvalidArgumentException("Tipe dokumen tidak didukung: {$realMime}. Hanya PDF dan Gambar yang diizinkan.");
        }

        // Jika dokumen adalah gambar, optimasi ke WebP
        if (in_array($realMime, self::ALLOWED_IMAGE_MIMES, true)) {
            return $this->storeImage(
                $file,
                $directory,
                customPrefix: $customPrefix,
                generateThumbnail: $generateThumbnail
            );
        }

        // Untuk PDF, simpan dengan nama acak aman
        $extension = 'pdf';
        $filename = $this->generateFilename($directory, $extension, $customPrefix);
        $targetPath = trim($directory, '/').'/'.$filename;

        Storage::disk($this->disk)->put($targetPath, file_get_contents($file->getRealPath()));

        return $targetPath;
    }

    /**
     * Simpan file otomatis: mengenali gambar vs dokumen.
     */
    public function storeFile(UploadedFile $file, string $directory, ?string $customPrefix = null): string
    {
        $realMime = $this->detectRealMime($file);

        if ($realMime === 'application/pdf') {
            return $this->storeDocument($file, $directory, $customPrefix);
        }

        return $this->storeImage($file, $directory, customPrefix: $customPrefix);
    }

    /**
     * Simpan banyak file gambar sekaligus.
     *
     * @param  array<UploadedFile>  $files
     * @return array<string> Daftar relative storage path
     */
    public function storeMultipleImages(array $files, string $directory, ?string $customPrefix = null): array
    {
        $paths = [];
        foreach ($files as $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $paths[] = $this->storeImage($file, $directory, customPrefix: $customPrefix);
            }
        }

        return $paths;
    }

    /**
     * Simpan banyak file dokumen sekaligus.
     *
     * @param  array<UploadedFile>  $files
     * @return array<string>
     */
    public function storeMultipleDocuments(array $files, string $directory, ?string $customPrefix = null): array
    {
        $paths = [];
        foreach ($files as $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $paths[] = $this->storeDocument($file, $directory, $customPrefix);
            }
        }

        return $paths;
    }

    /**
     * Simpan file dokumen lampiran sekaligus beserta metadata nama aslinya.
     * Cocok untuk feedback / survei yang menyimpan array [{"nama_file": "...", "url_file": "..."}].
     *
     * @param  array<UploadedFile>  $files
     * @return array<array{nama_file: string, url_file: string}>
     */
    public function storeDocumentAttachments(array $files, string $directory, ?string $customPrefix = null): array
    {
        $attachments = [];
        foreach ($files as $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $attachments[] = [
                    'nama_file' => $file->getClientOriginalName(),
                    'url_file' => $this->storeDocument($file, $directory, $customPrefix, generateThumbnail: false),
                ];
            }
        }

        return $attachments;
    }

    /**
     * Gabungkan upload gambar baru dan daftar URL gambar eksternal/lama.
     *
     * @param  array<UploadedFile>  $uploadedFiles
     * @param  array<string>  $existingUrls
     * @return array<string>
     */
    public function combineUploadedAndUrls(
        array $uploadedFiles,
        string $directory,
        array $existingUrls = [],
        ?string $customPrefix = null
    ): array {
        $paths = ! empty($uploadedFiles)
            ? $this->storeMultipleImages($uploadedFiles, $directory, $customPrefix)
            : [];

        return array_values(array_filter(array_merge($paths, $existingUrls)));
    }

    /**
     * Ganti file lama dengan file baru (hapus file lama secara graceful).
     *
     * @return string Path file baru
     */
    public function replaceFile(
        ?string $oldPath,
        UploadedFile $newFile,
        string $directory,
        bool $isDocument = false,
        ?string $customPrefix = null
    ): string {
        $newPath = $isDocument
            ? $this->storeDocument($newFile, $directory, $customPrefix)
            : $this->storeImage($newFile, $directory, customPrefix: $customPrefix);

        // Hapus file lama jika ada dan berbeda dari file baru
        if ($oldPath && $oldPath !== $newPath) {
            $this->deleteFile($oldPath);
        }

        return $newPath;
    }

    /**
     * Hapus file secara aman & graceful (tidak pernah melempar exception atau membatalkan DB transaction).
     */
    public function deleteFile(?string $path): bool
    {
        $normalized = $this->normalizeStoragePath($path);
        if ($normalized === null) {
            return false;
        }

        try {
            $disk = Storage::disk($this->disk);
            $deleted = false;

            if ($disk->exists($normalized)) {
                $deleted = $disk->delete($normalized);
            }

            $thumbPath = $this->thumbnailPath($normalized);
            if ($thumbPath !== null && $thumbPath !== $normalized && $disk->exists($thumbPath)) {
                $disk->delete($thumbPath);
            }

            return $deleted;
        } catch (\Throwable $e) {
            Log::warning("FileStorageService: Gagal menghapus file '{$path}': ".$e->getMessage());

            return false;
        }
    }

    /**
     * Hapus banyak file secara sekaligus.
     *
     * @param  array<string|null>  $paths
     */
    public function deleteMultipleFiles(array $paths): void
    {
        foreach ($paths as $path) {
            $this->deleteFile($path);
        }
    }

    // ─── Private Processing Helpers ─────────────────────────────────────────────

    /**
     * Cek apakah string merupakan URL HTTP/HTTPS absolut.
     */
    protected function isExternalUrl(string $path): bool
    {
        return preg_match('#^https?://#i', $path) === 1;
    }

    /**
     * Cek apakah WebP yang diunggah sudah memenuhi batas ukuran & dimensi sehingga aman disimpan langsung.
     */
    protected function shouldStoreWebpDirectly(
        UploadedFile $file,
        string $mime,
        string $sourcePath,
        int $maxWidth,
        int $maxHeight
    ): bool {
        if ($mime !== 'image/webp' || $file->getSize() > 100 * 1024) {
            return false;
        }

        $imageInfo = @getimagesize($sourcePath);

        return $imageInfo !== false && $imageInfo[0] <= $maxWidth && $imageInfo[1] <= $maxHeight;
    }

    /**
     * Normalisasi path relatif disk storage (abaikan null, string kosong, dan URL eksternal).
     */
    protected function normalizeStoragePath(?string $path): ?string
    {
        $cleanPath = is_string($path) ? trim($path) : '';
        if ($cleanPath === '' || $this->isExternalUrl($cleanPath)) {
            return null;
        }

        $normalized = ltrim(str_replace('\\', '/', $cleanPath), '/');
        while (str_starts_with(strtolower($normalized), 'storage/')) {
            $normalized = ltrim(substr($normalized, strlen('storage/')), '/');
        }

        return $normalized !== '' ? $normalized : null;
    }

    /**
     * Deteksi MIME type riil dari header/binary file (bukan cuma ekstensi string).
     */
    protected function detectRealMime(UploadedFile $file): string
    {
        return $this->detectRealMimeFromPath($file->getRealPath(), $file->getClientMimeType());
    }

    /**
     * Deteksi MIME type riil dari path file lokal.
     */
    protected function detectRealMimeFromPath(?string $path, ?string $fallbackMime = null): string
    {
        if (! $path || ! file_exists($path)) {
            $mime = $fallbackMime ?: 'application/octet-stream';
        } else {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $path);
            finfo_close($finfo);

            $mime = $mime ?: ($fallbackMime ?: 'application/octet-stream');
        }

        $lowerMime = strtolower($mime);

        // Normalisasi alias non-standar JPEG, BMP, dan HEIC/HEIF
        if (in_array($lowerMime, ['image/jpg', 'image/pjpeg'], true)) {
            return 'image/jpeg';
        }

        if ($lowerMime === 'image/x-ms-bmp') {
            return 'image/bmp';
        }

        if (in_array($lowerMime, ['image/x-heic', 'image/x-heif'], true)) {
            return str_contains($lowerMime, 'heif') ? 'image/heif' : 'image/heic';
        }

        // Fallback deteksi container ISO BMFF (HEIC/HEIF iPhone) bila finfo mengembalikan octet-stream
        if (in_array($lowerMime, ['application/octet-stream', 'video/mp4', 'application/mp4'], true) && $path && file_exists($path)) {
            $header = @file_get_contents($path, false, null, 0, 16);
            if (is_string($header) && strlen($header) >= 12 && substr($header, 4, 4) === 'ftyp') {
                $brand = strtolower(substr($header, 8, 4));
                if (in_array($brand, ['heic', 'heix', 'hevc', 'hevx'], true)) {
                    return 'image/heic';
                }
                if (in_array($brand, ['mif1', 'msf1', 'heif'], true)) {
                    return 'image/heif';
                }
            }
        }

        return $lowerMime;
    }

    /**
     * Buat dan simpan thumbnail WebP dari file sumber ke lokasi thumbs/.
     */
    protected function storeThumbnailFromPath(string $sourcePath, string $mime, string $originalStoragePath): bool
    {
        $thumbPath = $this->thumbnailPath($originalStoragePath);
        if ($thumbPath === null) {
            return false;
        }

        $result = $this->normalizePathToWebp(
            $sourcePath,
            $mime,
            self::THUMBNAIL_MAX_WIDTH,
            self::THUMBNAIL_MAX_HEIGHT,
            self::THUMBNAIL_QUALITY,
            self::THUMBNAIL_TARGET_MAX_BYTES,
            fallbackToRawOnFailure: false
        );

        if ($result === null || $result['binary'] === '') {
            return false;
        }

        Storage::disk($this->disk)->put($thumbPath, $result['binary']);

        return true;
    }

    /**
     * Tentukan ekstensi fallback berdasarkan MIME real (atau ekstensi asli client) saat konversi WebP tidak tersedia.
     */
    protected function resolveFallbackExtension(string $mime, ?string $fallbackExtension = null): string
    {
        return match ($mime) {
            'image/heic', 'image/heic-sequence' => 'heic',
            'image/heif', 'image/heif-sequence' => 'heif',
            'image/avif' => 'avif',
            'image/gif' => 'gif',
            'image/bmp' => 'bmp',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => strtolower($fallbackExtension ?: 'jpg'),
        };
    }

    /**
     * Normalisasi gambar dari path file lokal dan konversi ke WebP dengan target ukuran adaptif.
     *
     * @return array{binary: string, extension: string}|null
     */
    protected function normalizePathToWebp(
        string $sourcePath,
        string $mime,
        int $maxWidth,
        int $maxHeight,
        int $quality,
        int $targetMaxBytes = 95 * 1024,
        bool $fallbackToRawOnFailure = true,
        ?string $fallbackExtension = null
    ): ?array {
        // Buat GD Image Resource sesuai tipe sumber
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($sourcePath),
            'image/png' => @imagecreatefrompng($sourcePath),
            'image/webp' => @imagecreatefromwebp($sourcePath),
            'image/gif' => @imagecreatefromgif($sourcePath),
            'image/bmp' => function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($sourcePath) : null,
            'image/avif' => function_exists('imagecreatefromavif') ? @imagecreatefromavif($sourcePath) : null,
            'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence' => $this->decodeHeicToGdImage($sourcePath),
            default => null,
        };

        if (! $image) {
            // Fallback jika GD/decoder gagal membuka: simpan raw dengan ekstensi aslinya atau batalkan untuk thumbnail
            if (! $fallbackToRawOnFailure) {
                return null;
            }

            return [
                'binary' => (string) file_get_contents($sourcePath),
                'extension' => $this->resolveFallbackExtension($mime, $fallbackExtension),
            ];
        }

        // Konversi palette image (PNG 8-bit indexed) ke truecolor agar imagewebp() tidak melempar ErrorException
        if (function_exists('imagepalettetotruecolor') && ! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        // Koreksi orientasi EXIF (kamera smartphone sering merekam rotasi di EXIF)
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $rotated = $this->correctExifOrientation($image, $sourcePath);
            if ($rotated !== $image) {
                imagedestroy($image);
                $image = $rotated;
            }
        }

        $origWidth = imagesx($image);
        $origHeight = imagesy($image);

        // Hitung resize proporsional jika melebihi maxWidth atau maxHeight
        $scale = min(1.0, $maxWidth / max($origWidth, 1), $maxHeight / max($origHeight, 1));

        if ($scale < 1.0) {
            $newWidth = (int) round($origWidth * $scale);
            $newHeight = (int) round($origHeight * $scale);

            $resized = imagecreatetruecolor($newWidth, $newHeight);

            // Pertahankan transparansi untuk PNG/WebP
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
            imagefilledrectangle($resized, 0, 0, $newWidth, $newHeight, $transparent);

            imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);
            imagedestroy($image);
            $image = $resized;
        } else {
            // Pastikan alpha channel diaktifkan pada resource saat ini
            imagealphablending($image, true);
            imagesavealpha($image, true);
        }

        // Simpan ke output buffer dalam format WebP
        ob_start();
        $success = imagewebp($image, null, $quality);
        $binary = ob_get_clean();

        // Target adaptive compression agar ukuran file sesuai batas target
        if ($success && strlen($binary) > $targetMaxBytes) {
            $currQuality = $quality;
            while (strlen($binary) > $targetMaxBytes && $currQuality >= 40) {
                $currQuality -= 15;
                ob_start();
                imagewebp($image, null, $currQuality);
                $binary = ob_get_clean();
            }
        }

        imagedestroy($image);

        if (! $success || empty($binary)) {
            if (! $fallbackToRawOnFailure) {
                return null;
            }

            return [
                'binary' => (string) file_get_contents($sourcePath),
                'extension' => $this->resolveFallbackExtension($mime, $fallbackExtension),
            ];
        }

        return [
            'binary' => $binary,
            'extension' => 'webp',
        ];
    }

    /**
     * Coba decode file HEIC/HEIF iPhone menjadi GD Image menggunakan Imagick atau CLI (heif-convert / magick).
     *
     * @return \GdImage|false|null
     */
    protected function decodeHeicToGdImage(string $sourcePath)
    {
        if (extension_loaded('imagick') && class_exists(\Imagick::class)) {
            try {
                $imagick = new \Imagick($sourcePath);
                $imagick->setImageFormat('png');
                $blob = $imagick->getImageBlob();
                $imagick->clear();

                return @imagecreatefromstring($blob) ?: null;
            } catch (\Throwable $e) {
                Log::warning('FileStorageService: Gagal decode HEIC via Imagick: '.$e->getMessage());
            }
        }

        $tempPng = sys_get_temp_dir().DIRECTORY_SEPARATOR.'heic_conv_'.uniqid('', true).'.png';

        foreach ([['heif-convert', $sourcePath, $tempPng], ['magick', $sourcePath, $tempPng]] as $command) {
            try {
                $res = Process::timeout(30)->run($command);
                if ($res->successful() && file_exists($tempPng)) {
                    $binary = file_get_contents($tempPng);
                    @unlink($tempPng);

                    return is_string($binary) ? (@imagecreatefromstring($binary) ?: null) : null;
                }
            } catch (\Throwable) {
                // Abaikan jika binary CLI tidak tersedia di OS
            }
        }

        @unlink($tempPng);

        return null;
    }

    /**
     * Memperbaiki rotasi gambar berdasarkan tag EXIF Orientation kamera HP.
     *
     * @param  \GdImage  $image
     * @return \GdImage
     */
    protected function correctExifOrientation($image, string $filePath)
    {
        $exif = @exif_read_data($filePath);
        if (! $exif || ! isset($exif['Orientation'])) {
            return $image;
        }

        $orientation = (int) $exif['Orientation'];

        return match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
    }
}
