<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sk6_signatures', function (Blueprint $table) {
            if (!Schema::hasColumn('sk6_signatures', 'expires_at')) {
                $table->timestamp('expires_at')->nullable()->after('signed_at');
            }
            if (!Schema::hasColumn('sk6_signatures', 'last_expired_at')) {
                $table->timestamp('last_expired_at')->nullable()->after('expires_at');
            }
            $table->index(['step_key', 'status', 'expires_at'], 'sk6_sig_expiry_idx');
        });

        // Backfill expires_at for currently approved idaroh_syuun (1 month) and keamanan (3 months) rows
        $monthsByStep = [
            'idaroh_syuun' => 1,
            'keamanan' => 3,
        ];

        DB::table('sk6_signatures')
            ->whereIn('step_key', array_keys($monthsByStep))
            ->where('status', 'approved')
            ->whereNotNull('signed_at')
            ->whereNull('expires_at')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($monthsByStep) {
                foreach ($rows as $row) {
                    $months = $monthsByStep[$row->step_key] ?? null;
                    if ($months === null) {
                        continue;
                    }
                    $expiresAt = Carbon::parse($row->signed_at)->addMonths($months);
                    DB::table('sk6_signatures')
                        ->where('id', $row->id)
                        ->update(['expires_at' => $expiresAt]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sk6_signatures', function (Blueprint $table) {
            $table->dropIndex('sk6_sig_expiry_idx');
            if (Schema::hasColumn('sk6_signatures', 'last_expired_at')) {
                $table->dropColumn('last_expired_at');
            }
            if (Schema::hasColumn('sk6_signatures', 'expires_at')) {
                $table->dropColumn('expires_at');
            }
        });
    }
};
