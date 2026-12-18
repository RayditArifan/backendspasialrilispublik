<?php

namespace Modules\Laporan\Models\DropingAir;

use Illuminate\Database\Eloquent\Model;

class TujuanDropingAir extends Model
{
    public const RUMAH_TANGGA = 'TDA01';
    public const KEBUN_PERTANIAN = 'TDA02';
    public const LAINNYA = 'TDA03';
    public const PETERNAKAN = 'TDA04';

    protected $table = 'tujuan_droping_air';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'nama_tujuan',
    ];

    public $timestamps = true;
}
