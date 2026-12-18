<?php

namespace App\Services;

class IdMaskingService
{
    /**
     * Pola regex untuk mengenali format ID entitas bisnis asli di database.
     * Format: [PREFIX 3 HURUF][ANGKA 8-14 DIGIT]
     * Contoh: KKR261100001, WRG2609000001, GEO261100001, DPA261100001, SLK261100001, ADM2609000001, PTG2609000001
     */
    public const ENTITY_ID_REGEX = '/^[A-Z]{3}[0-9]{8,14}$/';

    /**
     * Byte penanda versi token Deterministik SIV (v2).
     */
    protected const TOKEN_VERSION_SIV = "\x02";

    /**
     * Batas maksimum entri memoization per proses untuk menjaga konsumsi memori konstan
     * pada queue worker maupun Laravel Octane.
     */
    protected const MAX_MASK_MEMO_SIZE = 1000;

    /**
     * Cache pasangan subkey kriptografi per secret string agar aman lintas rotasi/test.
     *
     * @var array<string, array{enc: string, mac: string}>
     */
    protected static array $derivedKeyCache = [];

    /**
     * Memoization token hasil masking per (fingerprint kunci + id asli).
     * Mengurangi operasi OpenSSL/HMAC berulang untuk ID yang muncul berkali-kali
     * pada daftar terpaginasi (mis. id_admin / id_petugas / id_user).
     *
     * @var array<string, string>
     */
    protected static array $maskMemo = [];

    /**
     * Turunkan pasangan subkey kriptografi (16-byte AES-128 encKey + 16-byte HMAC macKey)
     * dari string secret menggunakan SHA-256 penuh dengan memoization per secret.
     *
     * @return array{enc: string, mac: string}
     */
    protected static function deriveKeyPair(string $secret): array
    {
        if (isset(self::$derivedKeyCache[$secret])) {
            return self::$derivedKeyCache[$secret];
        }

        if (count(self::$derivedKeyCache) >= 32) {
            self::$derivedKeyCache = [];
        }

        $digest = hash('sha256', $secret.'-sinergi-id-masking', true);

        return self::$derivedKeyCache[$secret] = [
            'enc' => substr($digest, 0, 16),
            'mac' => substr($digest, 16, 16),
        ];
    }

    /**
     * Turunkan kunci kriptografi 16-byte (AES-128) dari string secret.
     */
    protected static function deriveKey(string $secret): string
    {
        return self::deriveKeyPair($secret)['enc'];
    }

    /**
     * Ambil string secret utama yang sedang aktif.
     */
    protected static function getPrimarySecret(): string
    {
        return (string) (config('app.id_masking_key') ?: config('app.key', 'base64:q+N3/AZMiJiuGsdSZU1WgG5bKw0Gk77OLWglIFrW/M4='));
    }

    /**
     * Kunci utama aktif yang digunakan untuk mengenkripsi ID keluar.
     * Prioritas:
     * 1. ID_MASKING_KEY (Kunci mandiri independen di .env)
     * 2. APP_KEY (Fallback darurat jika ID_MASKING_KEY belum disetel)
     */
    public static function getPrimaryKey(): string
    {
        return self::deriveKey(self::getPrimarySecret());
    }

    /**
     * Fingerprint singkat kunci aktif untuk versioning cache pre-masked secara otomatis.
     */
    public static function keyFingerprint(): string
    {
        return substr(hash('sha256', self::getPrimarySecret()), 0, 8);
    }

    /**
     * Daftar pasangan kunci kandidat untuk dekripsi (mendukung rotasi kunci / key rotation).
     * Urutan:
     * 1. Kunci Utama aktif (ID_MASKING_KEY)
     * 2. Kunci Sebelumnya (ID_MASKING_PREVIOUS_KEYS)
     * 3. Kunci Legacy APP_KEY (jika berbeda dari ID_MASKING_KEY)
     *
     * @return array<int, array{enc: string, mac: string}>
     */
    protected static function getCandidateKeyPairs(): array
    {
        $pairs = [];
        $seenEnc = [];

        $appendSecret = static function (string $secret) use (&$pairs, &$seenEnc): void {
            if ($secret === '') {
                return;
            }
            $pair = self::deriveKeyPair($secret);
            if (! isset($seenEnc[$pair['enc']])) {
                $seenEnc[$pair['enc']] = true;
                $pairs[] = $pair;
            }
        };

        $appendSecret(self::getPrimarySecret());

        foreach ((array) config('app.id_masking_previous_keys', []) as $prev) {
            if (is_string($prev) && $prev !== '') {
                $appendSecret($prev);
            }
        }

        $appKey = (string) config('app.key');
        if ($appKey !== '') {
            $appendSecret($appKey);
        }

        return $pairs;
    }

    /**
     * Daftar seluruh kunci kandidat untuk dekripsi (mendukung rotasi kunci / key rotation).
     */
    public static function getCandidateKeys(): array
    {
        return array_map(
            static fn (array $pair): string => $pair['enc'],
            self::getCandidateKeyPairs()
        );
    }

    /**
     * Bersihkan cache kunci & token di memori proses (berguna untuk pengujian unit).
     */
    public static function clearCache(): void
    {
        self::$derivedKeyCache = [];
        self::$maskMemo = [];
    }

    /**
     * Enkripsi ID asli database menjadi token URL-Safe Base64 secara deterministik
     * menggunakan pola Synthetic IV (SIV, RFC 5297): satu ID selalu menghasilkan token
     * identik di seluruh endpoint sehingga stateless, cache-friendly, anti-enumerasi,
     * dan tahan tampering via tag HMAC-SHA256 64-bit.
     */
    public static function mask(?string $id): ?string
    {
        if (empty($id) || ! is_string($id)) {
            return $id;
        }

        // Hanya enkripsi jika string cocok dengan pola entity ID
        if (preg_match(self::ENTITY_ID_REGEX, $id) !== 1) {
            return $id;
        }

        $pair = self::deriveKeyPair(self::getPrimarySecret());
        $memoKey = $pair['enc'].'|'.$id;

        if (isset(self::$maskMemo[$memoKey])) {
            return self::$maskMemo[$memoKey];
        }

        // Turunkan 8-byte Synthetic IV / Authentication Tag deterministik dari plaintext ID + macKey
        $siv = substr(hash_hmac('sha256', 'siv-v2|'.$id, $pair['mac'], true), 0, 8);
        $iv = substr(hash_hmac('sha256', 'ctr-v2|'.$siv, $pair['enc'], true), 0, 16);
        $ciphertext = openssl_encrypt($id, 'AES-128-CTR', $pair['enc'], OPENSSL_RAW_DATA, $iv);

        if ($ciphertext === false) {
            return $id;
        }

        $raw = self::TOKEN_VERSION_SIV.$siv.$ciphertext;
        $token = rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');

        if (count(self::$maskMemo) >= self::MAX_MASK_MEMO_SIZE) {
            self::$maskMemo = [];
        }

        return self::$maskMemo[$memoKey] = $token;
    }

    /**
     * Dekripsi token acak kembali ke ID asli database.
     * Mendukung token Deterministik SIV (v2), token random-salt legacy (v1), serta rotasi kunci.
     * Jika input sudah berupa ID asli (misal KKR261100001), mengembalikan ID apa adanya.
     */
    public static function unmask(?string $masked): ?string
    {
        if (empty($masked) || ! is_string($masked)) {
            return $masked;
        }

        // 1. Jika sudah berupa ID asli database, kembalikan langsung
        if (preg_match(self::ENTITY_ID_REGEX, $masked) === 1) {
            return $masked;
        }

        // 2. Tolak cepat string yang tidak mungkin token Base64URL valid (panjang token 24..36 char)
        $len = strlen($masked);
        if ($len < 16 || $len > 64 || strspn($masked, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_') !== $len) {
            return $masked;
        }

        $remainder = $len % 4;
        $padded = $remainder ? $masked.str_repeat('=', 4 - $remainder) : $masked;
        $raw = base64_decode(strtr($padded, '-_', '+/'), true);

        if ($raw === false) {
            return $masked;
        }

        $keyPairs = self::getCandidateKeyPairs();
        $rawLen = strlen($raw);

        // 3. Dekripsi format Deterministik SIV (v2): version(1) + siv(8) + ciphertext(11..17)
        if ($rawLen >= 20 && $rawLen <= 26 && $raw[0] === self::TOKEN_VERSION_SIV) {
            $siv = substr($raw, 1, 8);
            $ciphertext = substr($raw, 9);

            foreach ($keyPairs as $pair) {
                $iv = substr(hash_hmac('sha256', 'ctr-v2|'.$siv, $pair['enc'], true), 0, 16);
                $decrypted = openssl_decrypt($ciphertext, 'AES-128-CTR', $pair['enc'], OPENSSL_RAW_DATA, $iv);

                if ($decrypted !== false && preg_match(self::ENTITY_ID_REGEX, $decrypted) === 1) {
                    $expectedSiv = substr(hash_hmac('sha256', 'siv-v2|'.$decrypted, $pair['mac'], true), 0, 8);
                    if (hash_equals($expectedSiv, $siv)) {
                        return $decrypted;
                    }
                }
            }

            return $masked;
        }

        // 4. Fallback kompatibilitas token v1 random-salt: salt(4) + ciphertext(11..17) + checksum(3)
        if ($rawLen >= 18 && $rawLen <= 24) {
            $salt = substr($raw, 0, 4);
            $checksum = substr($raw, -3);
            $ciphertext = substr($raw, 4, -3);

            foreach ($keyPairs as $pair) {
                $key = $pair['enc'];
                $expectedChecksum = substr(hash_hmac('sha256', $salt.$ciphertext, $key, true), 0, 3);
                if (hash_equals($expectedChecksum, $checksum)) {
                    $iv = substr(hash('sha256', $salt.$key, true), 0, 16);
                    $decrypted = openssl_decrypt($ciphertext, 'AES-128-CTR', $key, OPENSSL_RAW_DATA, $iv);

                    if ($decrypted !== false && preg_match(self::ENTITY_ID_REGEX, $decrypted) === 1) {
                        return $decrypted;
                    }
                }
            }
        }

        return $masked; // Gagal didekripsi / token tampered
    }

    /**
     * Cek apakah sebuah string adalah ID entitas asli database.
     */
    public static function isEntityId(?string $str): bool
    {
        return ! empty($str) && is_string($str) && preg_match(self::ENTITY_ID_REGEX, $str) === 1;
    }
}
