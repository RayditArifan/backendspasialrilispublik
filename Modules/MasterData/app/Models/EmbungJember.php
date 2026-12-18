<?php

namespace Modules\MasterData\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmbungJember extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'embung_jember';

    protected $primaryKey = 'id_embung';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $fillable = [
        'nama_embung',
        'desa_kelurahan',
        'kecamatan',
        'latitude',
        'longitude',
        'luas_m2',
        'fungsi_utama',
        'kondisi_infrastruktur',
        'lokasi',
    ];

    protected $hidden = [
        'lokasi', // PostGIS Point geometry binary
        'deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'luas_m2' => 'decimal:2',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
