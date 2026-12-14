<?php

namespace App\Console\Commands;

use App\Services\Sk6SignatureService;
use Illuminate\Console\Command;

class ExpireSk6SignaturesCommand extends Command
{
    protected $signature = 'sk6:expire-signatures';

    protected $description = 'Reset TTD SK6 (Idaroh Syuun 1 bulan, Keamanan 3 bulan) yang telah melewati masa aktif pada SK6 yang belum selesai.';

    public function handle(Sk6SignatureService $signatureService): int
    {
        $expiredCount = $signatureService->expireOverdueSignatures();
        $this->info("Total tanda tangan SK6 kadaluarsa yang direset: {$expiredCount}");

        return self::SUCCESS;
    }
}
