<?php

namespace Modules\Laporan\Http\Requests\Geolistrik;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Laporan\Http\Requests\Concerns\NormalizesFeedbackInputs;

class StoreFeedbackGeolistrikRequest extends FormRequest
{
    use NormalizesFeedbackInputs;

    public function rules(): array
    {
        return array_merge([
            'jenis_feedback' => 'required|string|in:diterima,ditolak,revisi',
            'pesan_feedback' => 'required|string',
            'lampiran'       => 'nullable|array|max:3',
            'lampiran.*'     => 'file|mimetypes:application/pdf,image/jpeg,image/png,image/webp|max:5120',
        ], $this->petugasFeedbackRules());
    }
}
