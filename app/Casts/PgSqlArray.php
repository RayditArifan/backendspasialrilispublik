<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

class PgSqlArray implements CastsAttributes
{
    /**
     * Mengubah data dari PostgreSQL array string (format: "{item1,item2}") menjadi PHP array.
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null) {
            return null;
        }

        if (is_array($value)) {
            return $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value, '{}');
            if ($trimmed === '') {
                return [];
            }

            // Gunakan str_getcsv untuk memecah elemen array dan menghapus escaping tanda kutip
            $parsed = str_getcsv($trimmed);

            return array_map(function ($item) {
                return $item === 'NULL' ? null : $item;
            }, $parsed);
        }

        return (array) $value;
    }

    /**
     * Mengubah PHP array menjadi string literal array PostgreSQL (format: '{"item1","item2"}').
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $items = is_array($value) ? $value : [$value];
        if (empty($items)) {
            return '{}';
        }

        $escaped = array_map(function ($item) {
            if ($item === null) {
                return 'NULL';
            }
            $escapedItem = str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $item);

            return '"'.$escapedItem.'"';
        }, $items);

        return '{'.implode(',', $escaped).'}';
    }
}

