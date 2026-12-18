<?php

namespace Modules\Laporan\Http\Requests\DropingAir;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Laporan\Http\Requests\Concerns\NormalizesFeedbackInputs;

class StoreFeedbackDropingAirRequest extends FormRequest
{
    use NormalizesFeedbackInputs;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->isAdmin();
    }

    public function rules(): array
    {
        return array_merge([
            'jenis_feedback' => 'required|string|in:diterima,ditolak,selesai',
            'pesan_feedback' => 'required|string',
            'volume_air' => 'nullable|numeric|min:1',
            'lampiran' => 'nullable|array|max:3',
            'lampiran.*' => 'file|mimetypes:application/pdf,image/jpeg,image/png,image/webp|max:5120',
        ], $this->petugasFeedbackRules());
    }

    public function messages(): array
    {
        return array_merge($this->petugasFeedbackMessages(), [
            'jenis_feedback.required' => 'Keputusan verifikasi (diterima/ditolak/selesai) wajib dipilih.',
            'pesan_feedback.required' => 'Catatan verifikasi atau jadwal armada wajib diisi.',
        ]);
    }
}
