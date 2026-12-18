<?php

namespace Modules\Laporan\Models\Concerns;

trait HasNomorTiket
{
    /**
     * ngambir id lpoorna asli dari db tanpa di encrypt untuk nantinya dikirim juga ke fe
     */
    public function getNomorTiketAttribute(): ?string
    {
        return $this->attributes['id'] ?? null;
    }
}
