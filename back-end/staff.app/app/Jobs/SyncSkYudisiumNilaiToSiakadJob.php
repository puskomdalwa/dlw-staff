<?php

namespace App\Jobs;

use App\Models\SkYudisiumSiakadBatch;
use App\Services\TransKrsDetailService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncSkYudisiumNilaiToSiakadJob implements ShouldQueue
{
    use Queueable;

    public $tries = 3;

    public $backoff = [10, 30, 60];

    public function __construct(public int $siakadBatchId)
    {
    }

    public function handle(): void
    {
        $batch = SkYudisiumSiakadBatch::find($this->siakadBatchId);
        if (! $batch) {
            Log::warning("SyncSkYudisiumNilaiToSiakadJob: batch ID {$this->siakadBatchId} tidak ditemukan.");
            return;
        }

        $batch = TransKrsDetailService::syncBatchRecord($batch);

        $siakadUrl = config('services.siakad.url') ?: config('simkeu.simkeu_url');
        if (
            $batch->status === 'failed'
            && ! empty($siakadUrl)
            && (int) ($batch->http_status ?? 0) >= 500
            && is_array($batch->items)
            && $batch->items !== []
        ) {
            throw new \RuntimeException(
                "Sync SIAKAD batch {$batch->batch_id} (#{$batch->batch_number}) gagal (HTTP {$batch->http_status}): {$batch->response_message}"
            );
        }
    }

    public function failed(Throwable $exception): void
    {
        $batch = SkYudisiumSiakadBatch::find($this->siakadBatchId);
        if (! $batch) {
            return;
        }

        $batch->update([
            'status' => 'failed',
            'response_message' => mb_substr($exception->getMessage(), 0, 1000),
            'finished_at' => now(),
        ]);
    }
}
