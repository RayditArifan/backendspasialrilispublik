<?php

namespace Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\FileStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Auth\Http\Requests\CreateManagedUserRequest;
use Modules\Auth\Http\Requests\UpdateManagedUserRequest;
use Modules\Auth\Http\Resources\UserResource;
use Modules\Auth\Models\LogAktivitasAdmin;
use Modules\Auth\Models\User;
use Modules\Auth\Services\KeygenService;
use OpenApi\Attributes as OA;

class UserManagementController extends Controller
{

    /**
     * Menampilkan daftar pengguna dengan filter dan pembatasan hak akses role.
     * - Admin BPBD (adm): Hanya dapat melihat daftar Warga (wrg) dan Petugas Lapangan (ptg).
     * - Super Admin (sadm): Dapat melihat seluruh peran pengguna (adm, ptg, wrg, sadm).
     */
    #[OA\Get(
        path: '/api/v1/admin/users',
        summary: 'Daftar pengguna (Admin BPBD & Super Admin)',
        description: 'Guard `admin-access`: hanya `adm` dan `sadm`. Admin BPBD hanya melihat akun `wrg` dan `ptg` (filter di luar wewenang menghasilkan daftar kosong), sedangkan Super Admin melihat semua peran. Urut `created_at` menurun.',
        tags: ['Admin - Pengguna'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/q'),
            new OA\Parameter(ref: '#/components/parameters/role_filter'),
            new OA\Parameter(ref: '#/components/parameters/is_active_filter'),
            new OA\Parameter(ref: '#/components/parameters/per_page'),
            new OA\Parameter(ref: '#/components/parameters/page'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Koleksi pengguna terpaginasi',
                content: new OA\JsonContent(ref: '#/components/schemas/UserListResponse'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function daftarPengguna(Request $request)
    {
        $currentUser = $request->user();

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'in:adm,wrg,ptg,sadm'],
            'is_active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = User::query()
            ->select([
                'id',
                'id_role',
                'id_desa',
                'nik',
                'email',
                'nama_panjang',
                'is_active',
                'created_at',
                'updated_at',
                DB::raw('ST_AsGeoJSON(lokasi) as lokasi_json'),
            ])
            ->with(['role:id,nama_role', 'desa:id,id_kecamatan,nama_desa', 'desa.kecamatan:id,nama_kecamatan']);

        // Batasan role: Admin BPBD hanya boleh melihat warga & petugas
        if ($currentUser->id_role === User::ROLE_ADMIN) {
            $query->whereIn('id_role', [User::ROLE_WARGA, User::ROLE_PETUGAS]);
            if (isset($filters['role']) && ! in_array($filters['role'], [User::ROLE_WARGA, User::ROLE_PETUGAS], true)) {
                $query->whereRaw('1 = 0'); // Filter di luar wewenang menghasilkan kosong
            }
        } elseif (isset($filters['role'])) {
            $query->where('id_role', $filters['role']);
        }

        $users = $query
            ->when($filters['q'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('nama_panjang', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%")
                        ->orWhere('nik', 'ilike', "%{$search}%");
                });
            })
            ->when(array_key_exists('is_active', $filters), fn ($query) => $query->where('is_active', $filters['is_active']))
            ->orderByDesc('created_at')
            ->paginate($filters['per_page'] ?? 25)
            ->withQueryString();

        return UserResource::collection($users)->additional(['success' => true]);
    }

    /**
     * Membuat akun pengguna baru oleh Admin atau Super Admin.
     * - Admin BPBD: Hanya boleh membuat Warga (wrg) dan Petugas Lapangan (ptg).
     * - Super Admin: Boleh membuat Admin BPBD (adm), Petugas Lapangan (ptg), dan Warga (wrg).
     */
    #[OA\Post(
        path: '/api/v1/admin/users',
        summary: 'Buat akun pengguna baru',
        description: 'Field yang wajib bergantung pada `id_role`: untuk `ptg`/`wrg`, `id_desa` dan `lokasi` (atau `latitude`/`longitude`) WAJIB (`id_desa` boleh dikosongkan/`null` untuk auto-deteksi dari koordinat); untuk `adm`, `id_desa`, `lokasi`, `latitude`, dan `longitude` DILARANG dikirim (422). Admin BPBD (`adm`) hanya boleh membuat akun `ptg` (422 bila memilih `adm`/`wrg` lewat validasi FormRequest); Super Admin (`sadm`) dapat membuat `adm`, `ptg`, dan `wrg`. Pilih preset di dropdown Example sesuai peran yang dibuat.',
        tags: ['Admin - Pengguna'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Kirim `application/json`.',
            content: new OA\JsonContent(
                required: ['id_role', 'nik', 'email', 'nama_panjang', 'password', 'password_confirmation', 'alamat', 'no_hp'],
                properties: [
                    new OA\Property(property: 'id_role', type: 'string', enum: ['adm', 'ptg', 'wrg'], example: 'ptg'),
                    new OA\Property(property: 'id_desa', type: 'string', nullable: true, description: 'Kode PUM desa/kelurahan (kdepum). Opsional/null untuk `ptg`/`wrg` bila mengirim koordinat (otomatis terisi), DILARANG untuk `adm`.'),
                    new OA\Property(property: 'lokasi', ref: '#/components/schemas/GeoJsonPoint', nullable: true, description: 'Wajib untuk `ptg`/`wrg` (atau kirim `latitude` & `longitude`), DILARANG untuk `adm`.'),
                    new OA\Property(property: 'latitude', type: 'number', format: 'float', nullable: true, description: 'Alternatif dari `lokasi` untuk `ptg`/`wrg`; DILARANG untuk `adm`.'),
                    new OA\Property(property: 'longitude', type: 'number', format: 'float', nullable: true, description: 'Alternatif dari `lokasi` untuk `ptg`/`wrg`; DILARANG untuk `adm`.'),
                    new OA\Property(property: 'nik', type: 'string', description: 'Tepat 16 digit dan belum dipakai.', example: '3509101200000099'),
                    new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 64, example: 'petugas.baru@sinergispasial.id'),
                    new OA\Property(property: 'nama_panjang', type: 'string', maxLength: 100, example: 'Petugas Baru'),
                    new OA\Property(property: 'password', type: 'string', minLength: 8, description: 'Minimal 8 karakter, kombinasi huruf besar, kecil, dan angka.', example: 'Rahasia123'),
                    new OA\Property(property: 'password_confirmation', type: 'string', example: 'Rahasia123'),
                    new OA\Property(property: 'alamat', type: 'string', example: 'Jl. Kalimantan No. 1, Jember'),
                    new OA\Property(property: 'no_hp', type: 'string', maxLength: 13, example: '081234567893'),
                ],
                examples: [
                    new OA\Examples(
                        example: 'buat_petugas_ptg',
                        summary: 'Petugas Lapangan (ptg) - bisa dibuat Admin & Super Admin',
                        value: [
                            'id_role' => 'ptg',
                            'id_desa' => null,
                            'lokasi' => [
                                'type' => 'Point',
                                'coordinates' => [113.7020, -8.1686],
                            ],
                            'nik' => '3509101200000099',
                            'email' => 'petugas.baru@sinergispasial.id',
                            'nama_panjang' => 'Petugas Baru Demo',
                            'password' => 'Rahasia123',
                            'password_confirmation' => 'Rahasia123',
                            'alamat' => 'Jl. Kalimantan No. 1, Jember',
                            'no_hp' => '081234567893',
                        ],
                    ),
                    new OA\Examples(
                        example: 'buat_admin_adm',
                        summary: 'Admin BPBD (adm) - khusus Super Admin, tanpa id_desa & lokasi',
                        value: [
                            'id_role' => 'adm',
                            'nik' => '3509101200000098',
                            'email' => 'admin.baru@sinergispasial.id',
                            'nama_panjang' => 'Admin Baru Demo',
                            'password' => 'Rahasia123',
                            'password_confirmation' => 'Rahasia123',
                            'alamat' => 'Kantor BPBD Kab. Jember',
                            'no_hp' => '081234567894',
                        ],
                    ),
                    new OA\Examples(
                        example: 'buat_warga_wrg',
                        summary: 'Warga (wrg) - khusus Super Admin',
                        value: [
                            'id_role' => 'wrg',
                            'id_desa' => null,
                            'lokasi' => [
                                'type' => 'Point',
                                'coordinates' => [113.7236, -8.1753],
                            ],
                            'nik' => '3509101200000097',
                            'email' => 'warga.baru@sinergispasial.id',
                            'nama_panjang' => 'Warga Baru Demo',
                            'password' => 'Rahasia123',
                            'password_confirmation' => 'Rahasia123',
                            'alamat' => 'Jl. Sumbersari No. 10, Jember',
                            'no_hp' => '081234567895',
                        ],
                    ),
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Akun berhasil dibuat.',
                content: new OA\JsonContent(ref: '#/components/schemas/UserDetailResponse'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function tambahPengguna(CreateManagedUserRequest $request): JsonResponse
    {
        $currentUser = $request->user();
        $data = $request->validated();

        if ($currentUser->id_role === User::ROLE_ADMIN && $data['id_role'] !== User::ROLE_PETUGAS) {
            abort(403, 'Akses ditolak: Admin BPBD hanya berhak membuat akun Petugas Lapangan.');
        }

        $data['password'] = Hash::make($data['password']);

        $user = KeygenService::createUser($data, $data['lokasi'] ?? null);
        $user->load(['role', 'desa.kecamatan']);

        $this->catatAktivitasAdmin($request, 'create_user', $user->id, ['id_role' => $user->id_role]);

        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil dibuat.',
            'data' => (new UserResource($user))->resolve(),
        ], 201);
    }

    /**
     * Menampilkan rincian pengguna berdasarkan ID.
     */
    #[OA\Get(
        path: '/api/v1/admin/users/{user}',
        summary: 'Detail satu pengguna',
        description: 'Mengembalikan `UserResource` yang dibungkus Laravel dalam kunci `data` (`{"data": {...}}`). Admin BPBD dilarang membuka akun `adm`/`sadm` (403).',
        tags: ['Admin - Pengguna'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/user_id'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detail pengguna',
                content: new OA\JsonContent(ref: '#/components/schemas/UserResourceWrapped'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function detailPengguna(Request $request, User $user): UserResource
    {
        $currentUser = $request->user();

        if ($currentUser->id_role === User::ROLE_ADMIN && ! in_array($user->id_role, [User::ROLE_WARGA, User::ROLE_PETUGAS], true)) {
            abort(403, 'Akses ditolak: Admin BPBD tidak berhak mengakses akun Admin atau Super Admin.');
        }

        return new UserResource($user->load(['role', 'desa.kecamatan']));
    }

    /**
     * Memperbarui data pengguna.
     * - Admin BPBD: Dapat mengubah Warga dan Petugas, termasuk menaikkan warga jadi petugas (atau sebaliknya).
     *   TIDAK BISA mengubah warga/petugas menjadi Admin.
     * - Super Admin: Memiliki wewenang penuh memperbarui akun Admin BPBD, Petugas, dan Warga.
     */
    #[OA\Put(
        path: '/api/v1/admin/users/{user}',
        summary: 'Perbarui data pengguna',
        description: 'Semua field opsional (`sometimes`). Admin BPBD hanya boleh mengelola `wrg`/`ptg` dan tidak boleh menaikkan peran menjadi `adm` atau `sadm` (pelanggaran aturan peran mengembalikan 422 via FormRequest). Mengubah akun Super Admin lain ditolak.',
        tags: ['Admin - Pengguna'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/user_id'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'id_role', type: 'string', nullable: true, enum: ['adm', 'ptg', 'wrg']),
                    new OA\Property(property: 'id_desa', type: 'string', nullable: true, description: 'Kode PUM desa/kelurahan (kdepum). Kosongkan bila mengirim `lokasi` untuk deteksi otomatis.'),
                    new OA\Property(property: 'lokasi', ref: '#/components/schemas/GeoJsonPoint', nullable: true),
                    new OA\Property(property: 'nik', type: 'string', nullable: true, description: 'Tepat 16 digit dan unik.'),
                    new OA\Property(property: 'email', type: 'string', format: 'email', nullable: true),
                    new OA\Property(property: 'nama_panjang', type: 'string', nullable: true),
                    new OA\Property(property: 'password', type: 'string', nullable: true, minLength: 8),
                    new OA\Property(property: 'alamat', type: 'string', nullable: true),
                    new OA\Property(property: 'no_hp', type: 'string', nullable: true),
                    new OA\Property(property: 'is_active', type: 'boolean', nullable: true, description: 'Set `false` untuk menonaktifkan akun; akun nonaktif tidak dapat login.'),
                ],
                examples: [
                    new OA\Examples(
                        example: 'ubah_role_petugas',
                        summary: 'Ubah peran menjadi Petugas Lapangan (ptg)',
                        value: [
                            'id_role' => 'ptg',
                        ],
                    ),
                    new OA\Examples(
                        example: 'ubah_role_warga',
                        summary: 'Kembalikan peran menjadi Warga (wrg)',
                        value: [
                            'id_role' => 'wrg',
                        ],
                    ),
                    new OA\Examples(
                        example: 'ubah_data_aman',
                        summary: 'Ubah nama & alamat tanpa bentrok NIK/Email',
                        value: [
                            'nama_panjang' => 'Siti Aminah',
                            'alamat' => 'Jl. Sumbersari No. 2, Jember',
                            'no_hp' => '081234567892',
                            'is_active' => true,
                        ],
                    ),
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Data pengguna berhasil diperbarui.',
                content: new OA\JsonContent(ref: '#/components/schemas/UserDetailResponse'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function perbaruiPengguna(UpdateManagedUserRequest $request, User $user): JsonResponse
    {
        $currentUser = $request->user();
        $data = $request->validated();

        if ($currentUser->id_role === User::ROLE_ADMIN) {
            if (! in_array($user->id_role, [User::ROLE_WARGA, User::ROLE_PETUGAS], true)) {
                abort(403, 'Akses ditolak: Admin BPBD tidak berhak mengubah akun Admin atau Super Admin.');
            }
            if (isset($data['id_role']) && in_array($data['id_role'], [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN], true)) {
                abort(403, 'Akses ditolak: Admin BPBD tidak dapat menaikkan peran pengguna menjadi Admin atau Super Admin.');
            }
        }

        DB::transaction(function () use ($data, $user): void {
            $attributes = collect($data)->only([
                'id_role', 'id_desa', 'nik', 'email', 'nama_panjang', 'alamat', 'no_hp', 'is_active',
            ])->filter(fn ($val) => $val !== null)->all();

            $emailChanged = false;
            if (isset($attributes['email'])) {
                $attributes['email'] = strtolower($attributes['email']);
                $emailChanged = $attributes['email'] !== strtolower((string) $user->email);
            }

            if (! empty($data['password'])) {
                $attributes['password'] = Hash::make($data['password']);
            }

            $user->fill($attributes)->save();

            // Update geometri lokasi jika disertakan
            if (isset($data['lokasi']) && is_array($data['lokasi'])) {
                DB::update(
                    'UPDATE users SET lokasi = ST_SetSRID(ST_GeomFromGeoJSON(?), 4326) WHERE id = ?',
                    [json_encode($data['lokasi'], JSON_THROW_ON_ERROR), $user->id]
                );
            }
        });

        $user->refresh()->load(['role', 'desa.kecamatan']);
        $this->catatAktivitasAdmin($request, 'update_user', $user->id, ['id_role' => $user->id_role]);

        return response()->json([
            'success' => true,
            'message' => 'Data pengguna berhasil diperbarui.',
            'data' => (new UserResource($user))->resolve(),
        ]);
    }

    /**
     * Menghapus akun pengguna (Soft Delete).
     * - Admin BPBD: Hanya boleh menghapus akun Warga atau Petugas Lapangan.
     * - Super Admin: Dapat menghapus Admin BPBD, Petugas, dan Warga.
     */
    #[OA\Delete(
        path: '/api/v1/admin/users/{user}',
        summary: 'Hapus akun pengguna (soft delete)',
        description: 'Email lama dicatat di `log_aktivitas_admin`, lalu diubah menjadi `deleted+<id>@deleted.invalid` dan akun di-soft-delete agar NIK/email bisa dipakai ulang. Akun sendiri (422) dan akun Super Admin (422) tidak dapat dihapus lewat endpoint ini. Admin BPBD hanya boleh menghapus `wrg`/`ptg` (403). **Tips Demo:** Gunakan ID user baru hasil `POST /api/v1/admin/users` agar akun dummy utama (`WRG2611000001`/`PTG2611000001`) tidak ikut terhapus saat demo.',
        tags: ['Admin - Pengguna'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/user_id'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Akun berhasil dihapus',
                content: new OA\JsonContent(ref: '#/components/schemas/ActionSuccess'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(
                response: 422,
                description: 'Akun sendiri tidak dapat dihapus., atau Akun super admin tidak dapat dihapus melalui endpoint ini.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'),
            ),
        ],
    )]
    public function hapusPengguna(Request $request, User $user): JsonResponse
    {
        $currentUser = $request->user();

        if ($user->is($currentUser)) {
            throw ValidationException::withMessages(['user' => ['Akun sendiri tidak dapat dihapus.']]);
        }

        if ($user->id_role === User::ROLE_SUPER_ADMIN) {
            throw ValidationException::withMessages(['user' => ['Akun super admin tidak dapat dihapus melalui endpoint ini.']]);
        }

        if ($currentUser->id_role === User::ROLE_ADMIN && ! in_array($user->id_role, [User::ROLE_WARGA, User::ROLE_PETUGAS], true)) {
            abort(403, 'Akses ditolak: Admin BPBD tidak berhak menghapus akun Admin atau Super Admin.');
        }

        $this->catatAktivitasAdmin($request, 'delete_user', $user->id, ['email' => $user->email, 'id_role' => $user->id_role]);

        DB::transaction(function () use ($user): void {
            $user->email = 'deleted+'.$user->id.'@deleted.invalid';
            $user->save();
            $user->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil dihapus',
        ]);
    }

    private function catatAktivitasAdmin(Request $request, string $action, ?string $targetId, array $detail = []): void
    {
        $idAdmin = $request->user()?->id;
        $ip = $request->ip();
        $detailJson = $detail ? json_encode($detail, JSON_THROW_ON_ERROR) : null;

        if ($idAdmin) {
            defer(fn () => LogAktivitasAdmin::catat(
                idAdmin: $idAdmin,
                aksi: $action,
                detail: $detailJson,
                targetIdUser: $targetId,
                ipAddress: $ip
            ));
        }
    }
}
