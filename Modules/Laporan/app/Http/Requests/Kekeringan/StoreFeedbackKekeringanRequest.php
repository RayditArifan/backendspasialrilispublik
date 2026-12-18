<?php

namespace Modules\Laporan\Http\Requests\Kekeringan;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Laporan\Http\Requests\Concerns\NormalizesFeedbackInputs;

class StoreFeedbackKekeringanRequest extends FormRequest
{
    use NormalizesFeedbackInputs;

    public function rules(): array
    {
        return array_merge([
            'tahap_feedback'            => 'nullable|string|in:screening_awal,keputusan_akhir',
            'jenis_feedback'            => 'required|string|in:diterima,ditolak',
            'pesan_feedback'            => 'required|string',
            'status_berdasarkan_survei' => 'nullable|string|in:valid,tidak_valid',
            'lampiran'                  => 'nullable|array|max:3',
            'lampiran.*'                => 'file|mimetypes:application/pdf,image/jpeg,image/png,image/webp|max:5120',
        ], $this->petugasFeedbackRules());
    }
}
