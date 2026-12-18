<?php

namespace Modules\Auth\Models;

use App\Traits\CleansUpFileOnDelete;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Modules\Auth\Notifications\ResetPasswordNotification;
use Modules\Auth\Services\KeygenService;
use Modules\MasterData\Models\Desa;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements CanResetPasswordContract, MustVerifyEmail, JWTSubject
{
    use CanResetPassword, CleansUpFileOnDelete, HasFactory, Notifiable, SoftDeletes;

    public const ROLE_ADMIN = 'adm';

    public const ROLE_WARGA = 'wrg';

    public const ROLE_PETUGAS = 'ptg';

    public const ROLE_SUPER_ADMIN = 'sadm';

    protected $table = 'users';

    // Primary key non-incrementing string (VARCHAR(13))
    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected array $fileFields = [];

    protected $fillable = [
        'id',
        'id_role',
        'id_desa',
        'nik',
        'email',
        'nama_panjang',
        'password',
        'alamat',
        'no_hp',
        'lokasi',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'lokasi',
        'deleted_at',
        'pivot',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $user): void {
            // Generate otomatis ID berformat jika belum diisi manual
            if (empty($user->id)) {
                $user->id = KeygenService::generateUserId($user->id_role ?? 'wrg');
            }
        });
    }

    /**
     * Override pengiriman email notifikasi reset password kustom
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function getNameAttribute(): string
    {
        return $this->nama_panjang ?? 'User';
    }

    public function getLokasiGeojsonAttribute(): ?array
    {
        if (isset($this->attributes['lokasi_json'])) {
            return json_decode($this->attributes['lokasi_json'], true);
        }
        if ($this->id) {
            $geojson = DB::selectOne('SELECT ST_AsGeoJSON(lokasi) as geojson FROM users WHERE id = ?', [$this->id])?->geojson;

            return $geojson ? json_decode($geojson, true) : null;
        }

        return null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->id_role === self::ROLE_SUPER_ADMIN;
    }

    public function isAdmin(): bool
    {
        return $this->id_role === self::ROLE_ADMIN;
    }

    public function hasAdminAccess(): bool
    {
        return in_array($this->id_role, [self::ROLE_ADMIN, self::ROLE_SUPER_ADMIN], true);
    }

    public function isWarga(): bool
    {
        return $this->id_role === self::ROLE_WARGA;
    }

    public function isPetugas(): bool
    {
        return $this->id_role === self::ROLE_PETUGAS;
    }

    public function role()
    {
        return $this->belongsTo(Role::class, 'id_role');
    }

    public function desa()
    {
        return $this->belongsTo(Desa::class, 'id_desa');
    }

    public function tugasKekeringan()
    {
        return $this->belongsToMany(
            \Modules\Laporan\Models\Kekeringan\LaporanKekeringan::class,
            'laporan_kekeringan_petugas',
            'id_petugas',
            'id_laporan'
        )->withTimestamps();
    }

    public function tugasGeolistrik()
    {
        return $this->belongsToMany(
            \Modules\Laporan\Models\Geolistrik\LaporanGeolistrik::class,
            'laporan_geolistrik_petugas',
            'id_petugas',
            'id_laporan'
        )->withTimestamps();
    }

    public function tugasDropingAir()
    {
        return $this->belongsToMany(
            \Modules\Laporan\Models\DropingAir\LaporanDropingAir::class,
            'laporan_droping_air_petugas',
            'id_petugas',
            'id_laporan'
        )->withTimestamps();
    }

    /**
     * Get the identifier that will be stored in the subject claim of the JWT.
     */
    public function getJWTIdentifier(): mixed
    {
        return $this->getKey();
    }

    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     */
    public function getJWTCustomClaims(): array
    {
        return [
            'id_role'      => $this->id_role,
            'nama_panjang' => $this->nama_panjang,
            'email'        => $this->email,
            'id_desa'      => $this->id_desa,
        ];
    }
}
