<?php

namespace Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Auth\Http\Requests\ForgotPasswordRequest;
use Modules\Auth\Http\Requests\LoginRequest;
use Modules\Auth\Http\Requests\RegisterRequest;
use Modules\Auth\Http\Requests\ResetPasswordRequest;
use Modules\Auth\Http\Resources\UserResource;
use Modules\Auth\Services\AuthService;
use Modules\Auth\Services\PasswordService;
use OpenApi\Attributes as OA;

class AuthController extends Controller
{
    public function __construct(
        protected AuthService $authService,
        protected PasswordService $passwordService,
    ) {}

    #[OA\Post(
        path: '/api/v1/register',
        summary: 'Registrasi warga baru',
        description: 'Membuat akun warga. Field `id_role` sengaja ditolak (422): akun baru selalu berperan `wrg`. `lokasi` wajib berupa GeoJSON Point dan titiknya harus berada di dalam wilayah Kabupaten Jember; `id_desa` opsional (kosongkan/`null` agar di-resolve otomatis dari koordinat). Batas laju: 5 permintaan per menit per IP.',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Kirim `application/json`.',
            content: new OA\JsonContent(
                required: ['email', 'password', 'password_confirmation', 'nama_panjang', 'alamat', 'no_hp', 'nik', 'lokasi', 'pernyataan_kebenaran'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 64, example: 'budi.warga@example.com'),
                    new OA\Property(property: 'password', type: 'string', minLength: 8, maxLength: 100, description: 'Minimal 8 karakter, harus mengandung huruf/karakter dan angka/nomor.', example: 'Password123'),
                    new OA\Property(property: 'password_confirmation', type: 'string', example: 'Password123'),
                    new OA\Property(property: 'nama_panjang', type: 'string', maxLength: 100, example: 'Budi Warga'),
                    new OA\Property(property: 'alamat', type: 'string', example: 'Dusun Krajan RT 02 / RW 05, Jemberlor'),
                    new OA\Property(property: 'no_hp', type: 'string', maxLength: 13, example: '081234567899'),
                    new OA\Property(property: 'nik', type: 'string', description: 'Tepat 16 digit dan belum dipakai akun aktif lain.', example: '3509101200000009'),
                    new OA\Property(property: 'lokasi', ref: '#/components/schemas/GeoJsonPoint'),
                    new OA\Property(property: 'pernyataan_kebenaran', type: 'boolean', example: true, description: 'Pernyataan kebenaran data wajib disetujui (`true`). Mendukung alias key `setuju_pernyataan`.'),
                    new OA\Property(property: 'id_desa', type: 'string', nullable: true, example: null, description: 'Kode PUM desa/kelurahan (kdepum). Opsional (`null` = deteksi otomatis dari koordinat; contoh untuk `[113.7020, -8.1686]`: `35.09.20.1006`).'),
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Akun berhasil dibuat',
                content: new OA\JsonContent(ref: '#/components/schemas/RegisterResponse'),
            ),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        ],
    )]
    public function daftar(RegisterRequest $request): JsonResponse
    {
        $user = $this->authService->daftarkanPengguna($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil dibuat',
            'data' => (new UserResource($user))->resolve(),
        ], 201);
    }

    #[OA\Post(
        path: '/api/v1/login',
        summary: 'Login pengguna',
        description: 'Menukar email dan password dengan JWT Bearer token (`data.access_token`). Pilih preset peran di dropdown Example (Admin BPBD, Super Admin, Petugas, Warga). Batas laju: 5 percobaan per menit per kombinasi IP + email.',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'password'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'admin@sinergispasial.id'),
                    new OA\Property(property: 'password', type: 'string', example: 'password'),
                ],
                examples: [
                    new OA\Examples(
                        example: 'admin_bpbd',
                        summary: 'Admin BPBD (adm)',
                        value: ['email' => 'admin@sinergispasial.id', 'password' => 'password'],
                    ),
                    new OA\Examples(
                        example: 'super_admin',
                        summary: 'Super Admin (sadm)',
                        value: ['email' => 'superadmin@sinergispasial.id', 'password' => 'password'],
                    ),
                    new OA\Examples(
                        example: 'petugas_lapangan',
                        summary: 'Petugas Lapangan (ptg)',
                        value: ['email' => 'budi.santoso@gmail.com', 'password' => 'password'],
                    ),
                    new OA\Examples(
                        example: 'warga',
                        summary: 'Warga (wrg)',
                        value: ['email' => 'siti.aminah@gmail.com', 'password' => 'password'],
                    ),
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Login berhasil.',
                content: new OA\JsonContent(ref: '#/components/schemas/LoginResponse'),
            ),
            new OA\Response(
                response: 401,
                description: 'Pesan spesifik: "Akun belum terdaftar" atau "Email/password salah. Silakan coba lagi". Akun nonaktif juga ditolak ("Akun tidak aktif, hubungi admin.").',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Email/password salah. Silakan coba lagi'),
                    ],
                ),
            ),
            new OA\Response(
                response: 422,
                description: 'Email atau password tidak dikirim: "Data tidak boleh kosong".',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Data tidak boleh kosong'),
                        new OA\Property(
                            property: 'errors',
                            type: 'object',
                            example: [
                                'email' => ['Data tidak boleh kosong'],
                                'password' => ['Data tidak boleh kosong'],
                            ],
                        ),
                    ],
                ),
            ),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        ],
    )]
    public function masuk(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->otentikasiMasuk($request);
        $user = $result['user'];
        $token = $result['token'];

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'nama_panjang' => $user->nama_panjang,
                    'email' => $user->email,
                    'id_role' => $user->id_role,
                ],
                'access_token' => $token,
                'token_type' => 'Bearer',
            ],
        ]);
    }

    #[OA\Get(
        path: '/api/v1/me',
        summary: 'Profil akun yang sedang login',
        description: 'Mengembalikan data akun pemilik token beserta relasi role dan desa.',
        tags: ['Authentication'],
        security: [['sanctum' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Data akun berhasil diambil',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/UserResource'),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        ],
    )]
    public function profilSaya(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'data' => (new UserResource($user->load(['role', 'desa.kecamatan'])))->resolve(),
        ]);
    }

    #[OA\Post(
        path: '/api/v1/logout',
        summary: 'Logout (cabut token saat ini)',
        description: 'Memasukkan JWT Bearer token yang sedang digunakan ke daftar blacklist sehingga tidak berlaku lagi.',
        tags: ['Authentication'],
        security: [['sanctum' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Berhasil Logout',
                content: new OA\JsonContent(ref: '#/components/schemas/ActionSuccess'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        ],
    )]
    public function keluar(Request $request): JsonResponse
    {
        try {
            auth('api')->logout();
        } catch (\Throwable) {
            // Token sudah invalid atau expired
        }

        return response()->json([
            'success' => true,
            'message' => 'Berhasil Logout',
        ]);
    }

    #[OA\Post(
        path: '/api/v1/password/forgot',
        summary: 'Kirim tautan reset password',
        description: 'Mengirim email berisi token reset ke alamat yang terdaftar. Batas laju: 30 permintaan per 30 menit per IP. Pada lingkungan lokal, dengan `MAIL_MAILER=log`, token reset dapat dilihat di `storage/logs/laravel.log`.',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'warga@sinergispasial.id'),
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Jika email terdaftar dan aktif, link reset password telah dikirim.',
                content: new OA\JsonContent(ref: '#/components/schemas/ActionSuccess'),
            ),
            new OA\Response(
                response: 422,
                description: 'Email belum terdaftar atau akun tidak aktif (pesan sengaja spesifik, bukan generik).',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Email belum terdaftar'),
                        new OA\Property(
                            property: 'errors',
                            type: 'object',
                            example: [
                                'email' => ['Email belum terdaftar'],
                            ],
                        ),
                    ],
                ),
            ),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    public function lupaPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $this->passwordService->kirimTautanReset($request->validated('email'));

        return response()->json([
            'success' => true,
            'message' => 'Jika email terdaftar dan aktif, link reset password telah dikirim.',
        ]);
    }

    #[OA\Post(
        path: '/api/v1/password/reset',
        summary: 'Atur ulang password dengan token',
        description: 'Memakai token dari email reset. Batas laju: 5 percobaan per menit per IP.',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['token', 'email', 'password', 'password_confirmation'],
                properties: [
                    new OA\Property(property: 'token', type: 'string', description: 'Token mentah dari email / log.', example: 'a1b2c3d4e5f6'),
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'warga@sinergispasial.id'),
                    new OA\Property(property: 'password', type: 'string', minLength: 8, maxLength: 100, description: 'Minimal 8 karakter, WAJIB kombinasi huruf besar, huruf kecil, dan angka.', example: 'PasswordBaru123'),
                    new OA\Property(property: 'password_confirmation', type: 'string', example: 'PasswordBaru123'),
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Password berhasil diperbarui',
                content: new OA\JsonContent(ref: '#/components/schemas/ActionSuccess'),
            ),
            new OA\Response(
                response: 422,
                description: 'Token tidak valid/kadaluarsa, email belum terdaftar, akun tidak aktif, atau konfirmasi password tidak sama.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Token reset password tidak valid atau sudah kedaluwarsa.'),
                        new OA\Property(
                            property: 'errors',
                            type: 'object',
                            example: [
                                'token' => ['Token reset password tidak valid atau sudah kedaluwarsa.'],
                            ],
                        ),
                    ],
                ),
            ),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        ],
    )]
    public function aturUlangPassword(ResetPasswordRequest $request): JsonResponse
    {
        $this->passwordService->prosesResetPassword($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil diperbarui',
        ]);
    }

    // ── Alias Kompatibilitas Bahasa Inggris ─────────────────────────────
    public function register(RegisterRequest $request): JsonResponse
    {
        return $this->daftar($request);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        return $this->masuk($request);
    }

    public function me(Request $request): JsonResponse
    {
        return $this->profilSaya($request);
    }

    public function logout(Request $request): JsonResponse
    {
        return $this->keluar($request);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        return $this->lupaPassword($request);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        return $this->aturUlangPassword($request);
    }
}
