<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuratKeteranganUjianKomprehensifDiniyah extends Model
{
    protected $table = 'surat_keterangan_ujian_komprehensif_diniyah';

    protected $guarded = [];

    protected $casts = [
        'komprehensif_synced_at' => 'datetime',
    ];

    public function prodi(): BelongsTo
    {
        return $this->belongsTo(Prodi::class, 'prodi_id');
    }

    public function tandaTangan(): BelongsTo
    {
        return $this->belongsTo(TandaTangan::class, 'tanda_tangan_id');
    }
}
