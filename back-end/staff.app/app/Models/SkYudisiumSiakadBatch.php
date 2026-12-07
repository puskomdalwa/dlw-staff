<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SkYudisiumSiakadBatch extends Model
{
    use HasFactory;

    protected $table = 'sk_yudisium_siakad_batches';

    protected $guarded = ['id'];

    protected $casts = [
        'batch_number' => 'integer',
        'total_batches' => 'integer',
        'total_items' => 'integer',
        'updated_count' => 'integer',
        'not_found_count' => 'integer',
        'http_status' => 'integer',
        'attempts' => 'integer',
        'not_found_nims' => 'array',
        'items' => 'array',
        'sent_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function prodi()
    {
        return $this->belongsTo(Prodi::class, 'prodi_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
