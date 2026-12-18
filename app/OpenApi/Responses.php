<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Komponen respons OpenAPI (bagian `components.responses`).
 *
 * Dipakai ulang oleh anotasi endpoint lewat
 * `new OA\Response(response: 401, ref: '#/components/responses/Unauthorized')`.
 */
#[OA\Response(
    response: 'Unauthorized',
    description: 'Token JWT Bearer tidak dikirim, tidak valid, kedaluwarsa, atau sudah masuk blacklist (setelah logout).',
    content: new OA\JsonContent(
        properties: [
            new OA\Property(property: 'message', type: 'string', example: 'Unauthenticated.'),
        ],
    ),
)]
#[OA\Response(
    response: 'Forbidden',
    description: 'Peran pengguna tidak berhak mengakses endpoint ini.',
    content: new OA\JsonContent(
        properties: [
            new OA\Property(property: 'success', type: 'boolean', example: false),
            new OA\Property(property: 'message', type: 'string', example: 'Akses ditolak: Admin BPBD tidak berhak mengakses akun Admin atau Super Admin.'),
        ],
    ),
)]
#[OA\Response(
    response: 'NotFound',
    description: 'Data tidak ditemukan, atau titik koordinat berada di luar wilayah Kabupaten Jember beserta radius perkiraan.',
    content: new OA\JsonContent(
        properties: [
            new OA\Property(property: 'message', type: 'string', example: 'Titik lokasi berada di luar wilayah Kabupaten Jember, dan tidak ada desa dalam radius 300 meter.'),
        ],
    ),
)]
#[OA\Response(
    response: 'ValidationError',
    description: 'Validasi gagal. Pesan sengaja spesifik per field agar frontend bisa menampilkannya langsung.',
    content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'),
)]
#[OA\Response(
    response: 'TooManyRequests',
    description: 'Melewati batas laju (rate limit). Sertakan header Retry-After sebelum mencoba lagi.',
    content: new OA\JsonContent(
        properties: [
            new OA\Property(property: 'message', type: 'string', example: 'Too Many Attempts.'),
        ],
    ),
)]
#[OA\Response(
    response: 'ServerError',
    description: 'Galat tak terduga di server (mis. koneksi database atau layanan peta bermasalah).',
    content: new OA\JsonContent(
        properties: [
            new OA\Property(property: 'message', type: 'string', example: 'Server Error'),
        ],
    ),
)]
class Responses
{
    //
}
