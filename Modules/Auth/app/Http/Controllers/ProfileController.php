<?php

namespace Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Auth\Http\Requests\UpdateProfileRequest;
use Modules\Auth\Http\Resources\UserResource;
use Modules\Auth\Models\User;
use OpenApi\Attributes as OA;

class ProfileController extends Controller
{

    #[OA\Get(
        path: '/api/v1/profile',
        summary: 'Lihat profil sendiri',
        description: 'Mengembalikan `UserResource` pemilik token yang dibungkus Laravel dalam kunci `data` (`{"data": {...}}`). Field `nik`, `alamat`, dan `no_hp` muncul untuk pemilik akun atau Super Admin.',
        tags: ['Profil'],
        security: [['sanctum' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Data profil berhasil diambil',
                content: new OA\JsonContent(ref: '#/components/schemas/UserResourceWrapped'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        ],
    )]
    public function lihatProfil(): UserResource
    {
        /** @var User $user */
        $user = request()->user()->load(['role', 'desa.kecamatan']);

        return new UserResource($user);
    }

    #[OA\Put(
        path: '/api/v1/profile',
        summary: 'Perbarui profil sendiri',
        description: 'Semua field bersifat opsional (`sometimes`). Mengubah password mewajibkan `current_password` dan `password_confirmation`. Jika `lokasi` dikirim, `id_desa` dapat dikosongkan (`null`) agar dideteksi otomatis atau harus cocok dengan poligon wilayah titik tersebut.',
        tags: ['Profil'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 64, nullable: true),
                    new OA\Property(property: 'nama_panjang', type: 'string', maxLength: 100, nullable: true),
                    new OA\Property(property: 'nik', type: 'string', nullable: true, description: 'Tepat 16 digit dan belum dipakai akun lain.'),
                    new OA\Property(property: 'alamat', type: 'string', nullable: true),
                    new OA\Property(property: 'no_hp', type: 'string', maxLength: 13, nullable: true),
                    new OA\Property(property: 'id_desa', type: 'string', nullable: true, description: 'Kode PUM desa/kelurahan (kdepum). Opsional.'),
                    new OA\Property(property: 'lokasi', ref: '#/components/schemas/GeoJsonPoint', nullable: true),
                    new OA\Property(property: 'current_password', type: 'string', nullable: true, description: 'Wajib bila mengirim `password`.'),
                    new OA\Property(property: 'password', type: 'string', nullable: true, minLength: 8, description: 'Minimal 8 karakter, kombinasi huruf besar, kecil, dan angka.'),
                    new OA\Property(property: 'password_confirmation', type: 'string', nullable: true, description: 'Wajib bila mengirim `password`.'),
                ],
                examples: [
                    new OA\Examples(
                        example: 'ubah_nama_alamat',
                        summary: 'Ubah nama & alamat (aman untuk semua akun)',
                        value: [
                            'nama_panjang' => 'Nama Demo Diperbarui',
                            'alamat' => 'Jl. Kalimantan No. 37, Jember',
                        ],
                    ),
                    new OA\Examples(
                        example: 'ubah_lokasi_jember',
                        summary: 'Ubah lokasi koordinat Jemberlor (Patrang)',
                        value: [
                            'id_desa' => null,
                            'lokasi' => [
                                'type' => 'Point',
                                'coordinates' => [113.7020, -8.1686],
                            ],
                        ],
                    ),
                    new OA\Examples(
                        example: 'ganti_password',
                        summary: 'Ganti password akun',
                        value: [
                            'current_password' => 'password',
                            'password' => 'PasswordBaru123',
                            'password_confirmation' => 'PasswordBaru123',
                        ],
                    ),
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Data berhasil diubah',
                content: new OA\JsonContent(ref: '#/components/schemas/UserDetailResponse'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function perbaruiProfil(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        if (isset($data['password']) && ! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Password lama tidak sesuai.'],
            ]);
        }

        DB::transaction(function () use ($data, $user): void {
            $attributes = collect($data)->only(['email', 'nama_panjang', 'nik', 'alamat', 'no_hp', 'id_desa'])->all();

            if (isset($attributes['email'])) {
                $attributes['email'] = strtolower($attributes['email']);
            }
            if (isset($data['password'])) {
                $attributes['password'] = Hash::make($data['password']);
            }

            $user->fill($attributes)->save();

            if (isset($data['lokasi'])) {
                DB::update(
                    'UPDATE users SET lokasi = ST_SetSRID(ST_GeomFromGeoJSON(?), 4326) WHERE id = ?',
                    [json_encode($data['lokasi'], JSON_THROW_ON_ERROR), $user->id],
                );
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Data berhasil diubah',
            'data' => (new UserResource($user->fresh()->load(['role', 'desa.kecamatan'])))->resolve(),
        ]);
    }
}
