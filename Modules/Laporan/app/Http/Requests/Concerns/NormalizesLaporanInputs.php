<?php

namespace Modules\Laporan\Http\Requests\Concerns;

trait NormalizesLaporanInputs
{
    /**
     * Normalisasi input umum pada form laporan:
     * - Bersihkan trailing space pada key
     * - Konversi single file foto ke array
     * - Konversi latitude & longitude ke objek GeoJSON Point lokasi
     */
    protected function prepareForValidation(): void
    {
        // 0. Bersihkan spasi tersembunyi di ujung nama key (misal 'deskripsi ' -> 'deskripsi')
        $trimmedInputs = [];
        foreach ($this->all() as $key => $value) {
            $trimmedKey = trim($key);
            if ($trimmedKey !== $key) {
                $trimmedInputs[$trimmedKey] = $value;
            }
        }
        if (! empty($trimmedInputs)) {
            $this->merge($trimmedInputs);
        }

        // 1. Normalisasi single file foto menjadi array jika di Swagger/Postman/form-data ditulis key 'foto'
        $rawFoto = $this->files->get('foto');
        if ($rawFoto !== null && ! is_array($rawFoto)) {
            $this->files->set('foto', [$rawFoto]);
            $this->convertedFiles = null;
        } elseif (! $this->hasFile('foto') && ($this->input('foto') === '' || $this->input('foto') === [] || $this->input('foto') === null)) {
            $this->offsetUnset('foto');
            $this->request->remove('foto');
        }

        // Bersihkan foto_url kosong (misal [] atau [""] dari Swagger/frontend) agar required_without akurat
        if ($this->has('foto_url')) {
            $rawFotoUrls = $this->input('foto_url');
            $cleanedUrls = is_array($rawFotoUrls)
                ? array_values(array_filter($rawFotoUrls, static fn ($u) => is_string($u) && trim($u) !== ''))
                : (is_string($rawFotoUrls) && trim($rawFotoUrls) !== '' ? [trim($rawFotoUrls)] : []);

            if (empty($cleanedUrls)) {
                $this->offsetUnset('foto_url');
                $this->request->remove('foto_url');
            } else {
                $this->merge(['foto_url' => $cleanedUrls]);
            }
        }

        // 2. Decode lokasi jika dikirim sebagai string JSON pada multipart/form-data
        if ($this->has('lokasi') && is_string($this->input('lokasi'))) {
            $decoded = json_decode($this->input('lokasi'), true);
            if (is_array($decoded)) {
                $this->merge(['lokasi' => $decoded]);
            }
        }

        // 3. Normalisasi latitude & longitude menjadi objek GeoJSON lokasi
        $latitude = $this->input('latitude');
        $longitude = $this->input('longitude');

        if ($latitude !== null && $longitude !== null && ! $this->has('lokasi')) {
            $this->merge([
                'lokasi' => [
                    'type' => 'Point',
                    'coordinates' => [(float) $longitude, (float) $latitude],
                ],
            ]);
        }
    }
}

