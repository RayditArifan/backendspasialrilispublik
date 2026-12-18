<?php

namespace Modules\MasterData\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Desa extends Model
{
    use SoftDeletes;

    protected $table = 'desa';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id_kecamatan',
        'nama_desa',
        'lokasi',
    ];

    protected $hidden = [
        'lokasi',
        'deleted_at',
    ];

    public function kecamatan()
    {
        return $this->belongsTo(Kecamatan::class, 'id_kecamatan');
    }

    /**
     * Format array/JSON agar berbentuk flat object tanpa redundansi id_kecamatan di dalam objek kecamatan bersarang.
     */
    public function toArray(): array
    {
        $attributes = parent::toArray();

        if ($this->relationLoaded('kecamatan')) {
            $attributes['nama_kecamatan'] = $this->kecamatan?->nama_kecamatan;
            unset($attributes['kecamatan']);
        }

        return $attributes;
    }
}
