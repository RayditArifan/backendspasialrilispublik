<?php

namespace Modules\Laporan\Models\DropingAir;

use Illuminate\Database\Eloquent\Model;

class StatusPengaduan extends Model
{
    public const MENUNGGU = 'SP01';
    public const PROSES = 'SP02';
    public const SELESAI = 'SP03';
    public const DITOLAK = 'SP04';

    protected $table = 'status_pengaduan';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'status_pengaduan',
    ];

    public $timestamps = true;
}
