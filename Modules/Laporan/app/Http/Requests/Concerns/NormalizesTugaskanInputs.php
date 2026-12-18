<?php

namespace Modules\Laporan\Http\Requests\Concerns;

trait NormalizesTugaskanInputs
{
    use NormalizesPetugasIds;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasAdminAccess();
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeRawInputAndTrimKeys();
        $this->normalizePetugasIdsInput(allowNullWhenEmpty: false);
    }

    public function rules(): array
    {
        return $this->petugasIdsRules(required: true);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $this->validatePetugasRoles($validator, requireMinimumWhenPresent: true);
        });
    }

    public function messages(): array
    {
        return $this->petugasIdsMessages();
    }
}
