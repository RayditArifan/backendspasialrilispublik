<?php

namespace Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Auth\Models\LogAktivitasAdmin;
use OpenApi\Attributes as OA;

class LogAktivitasController extends Controller
{
    /**
     * Menampilkan daftar riwayat audit log aktivitas admin.
     * Hanya dapat diakses oleh Admin BPBD dan Super Admin.
     */
    #[OA\Get(
        path: '/api/v1/admin/log-aktivitas',
        summary: 'Riwayat log audit admin',
        description: 'Guard `admin-access`: hanya `adm` dan `sadm`. Menampilkan aksi `create_user`, `update_user`, `delete_user`, `tugaskan_petugas`, `tugaskan_petugas_droping_air`, dan `tugaskan_petugas_geolistrik` beserta pelaku dan targetnya, diurutkan dari `waktu` terbaru.',
        tags: ['Admin - Log Audit'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/aksi_filter'),
            new OA\Parameter(ref: '#/components/parameters/id_admin_filter'),
            new OA\Parameter(ref: '#/components/parameters/target_id_filter'),
            new OA\Parameter(ref: '#/components/parameters/per_page'),
            new OA\Parameter(ref: '#/components/parameters/page'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Daftar log audit terpaginasi',
                content: new OA\JsonContent(ref: '#/components/schemas/PaginatedLogAktivitas'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
        ],
    )]
    public function daftarLog(Request $request): JsonResponse
    {
        $query = LogAktivitasAdmin::query()
            ->with([
                'admin:id,nama_panjang,email,id_role',
                'targetUser:id,nama_panjang,email,id_role',
            ]);

        // Filter opsional
        if ($request->filled('aksi')) {
            $query->where('aksi', $request->query('aksi'));
        }

        if ($request->filled('id_admin')) {
            $query->where('id_admin', $request->query('id_admin'));
        }

        if ($request->filled('target_id_user')) {
            $query->where('target_id_user', $request->query('target_id_user'));
        }

        $logs = $query
            ->orderByDesc('created_at')
            ->paginate(min($request->integer('per_page', 25), 100));

        return response()->json([
            'success' => true,
            'data' => $logs,
        ]);
    }
}
