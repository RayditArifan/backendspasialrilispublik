<?php

namespace Modules\Laporan\Http\Requests\Concerns;

use App\Services\IdMaskingService;
use Illuminate\Validation\Validator;
use Modules\Auth\Models\User;

trait NormalizesPetugasIds
{
    /**
     * Dekode raw JSON body fallback (mis. text/plain) dan rapikan spasi tersembunyi pada nama key.
     */
    protected function normalizeRawInputAndTrimKeys(): void
    {
        if (empty($this->all()) && ! empty($this->getContent())) {
            $rawJson = json_decode($this->getContent(), true);
            if (is_array($rawJson)) {
                $this->merge($rawJson);
            }
        }

        $trimmedInputs = [];
        foreach ($this->all() as $key => $value) {
            if (is_string($key)) {
                $trimmedKey = trim($key);
                if ($trimmedKey !== $key) {
                    $trimmedInputs[$trimmedKey] = $value;
                }
            }
        }
        if (! empty($trimmedInputs)) {
            $this->merge($trimmedInputs);
        }
    }

    /**
     * Normalisasi dan dekripsi token masking pada array petugas_ids (mendukung JSON string multipart).
     */
    protected function normalizePetugasIdsInput(bool $allowNullWhenEmpty): void
    {
        if (! $this->exists('petugas_ids')) {
            return;
        }

        $petugasIds = $this->input('petugas_ids');

        if (is_string($petugasIds)) {
            $trimmedValue = trim($petugasIds);
            if ($trimmedValue === '') {
                $petugasIds = [];
            } elseif (str_starts_with($trimmedValue, '[')) {
                $decodedIds = json_decode($trimmedValue, true);
                $petugasIds = is_array($decodedIds) ? $decodedIds : $petugasIds;
            }
        }

        if (! is_array($petugasIds)) {
            return;
        }

        $unmaskedIds = array_values(array_map(
            static fn ($id) => is_string($id) ? IdMaskingService::unmask(trim($id)) : $id,
            $petugasIds,
        ));

        $this->merge([
            'petugas_ids' => ($unmaskedIds === [] && $allowNullWhenEmpty) ? null : $unmaskedIds,
        ]);
    }

    /**
     * Aturan validasi bersama untuk daftar multi-petugas (minimal 2 petugas lapangan).
     *
     * @return array<string, string>
     */
    protected function petugasIdsRules(bool $required): array
    {
        $presence = $required ? 'required' : 'nullable';

        return [
            'petugas_ids'   => "{$presence}|array|min:2",
            'petugas_ids.*' => 'required|string|distinct|exists:users,id',
        ];
    }

    /**
     * Pesan validasi bersama untuk daftar multi-petugas.
     *
     * @return array<string, string>
     */
    protected function petugasIdsMessages(): array
    {
        return [
            'petugas_ids.required'   => 'Pilih minimal 2 petugas untuk laporan yang disetujui.',
            'petugas_ids.min'        => 'Pilih minimal 2 petugas untuk laporan yang disetujui.',
            'petugas_ids.array'      => 'Daftar petugas harus berupa array.',
            'petugas_ids.*.required' => 'ID petugas tidak boleh kosong.',
            'petugas_ids.*.distinct' => 'ID petugas tidak boleh duplikat.',
            'petugas_ids.*.exists'   => 'Petugas yang dipilih tidak ditemukan.',
        ];
    }

    /**
     * Validasi jumlah minimum saat key petugas_ids dikirim dan pastikan semua ID ber-role ptg.
     */
    protected function validatePetugasRoles(Validator $validator, bool $requireMinimumWhenPresent): void
    {
        $rawPetugasIds = $this->input('petugas_ids');
        $petugasIds = is_array($rawPetugasIds) ? $rawPetugasIds : [];

        if ($this->exists('petugas_ids')
            && $requireMinimumWhenPresent
            && count($petugasIds) < 2
            && ! $validator->errors()->has('petugas_ids')) {
            $validator->errors()->add('petugas_ids', 'Pilih minimal 2 petugas untuk laporan yang disetujui.');
        }

        $validStringIds = array_values(array_filter(
            $petugasIds,
            static fn ($id): bool => is_string($id) && $id !== ''
        ));

        if ($validStringIds === []) {
            return;
        }

        $usersById = User::whereIn('id', $validStringIds)->get()->keyBy('id');

        foreach ($petugasIds as $index => $id) {
            $petugas = is_string($id) ? $usersById->get($id) : null;
            if ($petugas && ! $petugas->isPetugas()) {
                $validator->errors()->add("petugas_ids.{$index}", 'User yang ditugaskan harus memiliki peran Petugas Lapangan (ptg).');
            }
        }
    }
}
