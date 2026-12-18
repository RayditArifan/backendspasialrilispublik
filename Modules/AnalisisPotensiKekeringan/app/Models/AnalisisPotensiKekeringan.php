<?php

namespace Modules\AnalisisPotensiKekeringan\Models;

use Illuminate\Database\Eloquent\Model;

class AnalisisPotensiKekeringan extends Model
{
    protected $table = 'analisis_potensi_kekeringan';

    protected $fillable = [
        'kode',
        'nama_layer',
        'tahun',
        'metode_klasifikasi',
        'bounds',
        'image_path',
        'legenda_kelas',
        'is_active',
    ];

    protected $casts = [
        'tahun'         => 'integer',
        'bounds'        => 'array',
        'legenda_kelas' => 'array',
        'is_active'     => 'boolean',
    ];

    public function getImageApiUrl(): string
    {
        return url("/api/v1/analisis-potensi-kekeringan/{$this->kode}/image");
    }
}
