<?php

namespace Modules\Laporan\Http\Requests\Concerns;

trait NormalizesFeedbackInputs
{
    use NormalizesPetugasIds;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasAdminAccess();
    }

    /**
     * Aturan validasi bersama untuk penugasan multi-petugas pada feedback (minimal 2 bila dikirim).
     *
     * @return array<string, string>
     */
    protected function petugasFeedbackRules(): array
    {
        return $this->petugasIdsRules(required: false);
    }

    /**
     * Pesan validasi bersama untuk penugasan multi-petugas pada feedback.
     *
     * @return array<string, string>
     */
    protected function petugasFeedbackMessages(): array
    {
        return $this->petugasIdsMessages();
    }

    public function messages(): array
    {
        return $this->petugasFeedbackMessages();
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $requiresAssignment = $this->input('jenis_feedback') === 'diterima'
                && $this->input('tahap_feedback') !== 'keputusan_akhir';

            $this->validatePetugasRoles($validator, $requiresAssignment);
        });
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeRawInputAndTrimKeys();

        $requiresAssignment = $this->input('jenis_feedback') === 'diterima'
            && $this->input('tahap_feedback') !== 'keputusan_akhir';

        // Array kosong pada non-persetujuan dinormalkan ke null agar tidak terbentur rule min:2
        $this->normalizePetugasIdsInput(allowNullWhenEmpty: ! $requiresAssignment);

        // Normalisasi single file lampiran menjadi array jika dikirim via form-data (Swagger/Postman)
        $rawLampiran = $this->files->get('lampiran');
        if ($rawLampiran !== null && ! is_array($rawLampiran)) {
            $this->files->set('lampiran', [$rawLampiran]);
            $this->convertedFiles = null;
        }
    }
}

