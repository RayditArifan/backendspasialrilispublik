<?php

namespace Modules\MasterData\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Kecamatan extends Model
{
    use SoftDeletes;

    protected $table = 'kecamatan';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['nama_kecamatan', 'luas_wilayah_km2', 'lokasi'];

    protected $hidden = ['lokasi', 'deleted_at'];

    protected function casts(): array
    {
        return [
            'luas_wilayah_km2' => 'float',
        ];
    }

    /**
     * Backward-compatibility accessor untuk kode yang mungkin masih memanggil luas_wilayah.
     */
    public function getLuasWilayahAttribute(): ?float
    {
        return $this->luas_wilayah_km2 !== null ? (float) $this->luas_wilayah_km2 : null;
    }

    public function desa()
    {
        return $this->hasMany(Desa::class, 'id_kecamatan');
    }
}
