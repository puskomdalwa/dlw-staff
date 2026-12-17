<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('surat_keterangan_ujian_komprehensif_diniyah', function (Blueprint $table) {
            if (!Schema::hasColumn('surat_keterangan_ujian_komprehensif_diniyah', 'nilai_komprehensif_angka')) {
                $table->string('nilai_komprehensif_angka', 20)->nullable()->after('kelas_pondok');
            }
            if (!Schema::hasColumn('surat_keterangan_ujian_komprehensif_diniyah', 'nilai_komprehensif_huruf')) {
                $table->string('nilai_komprehensif_huruf', 10)->nullable()->after('nilai_komprehensif_angka');
            }
            if (!Schema::hasColumn('surat_keterangan_ujian_komprehensif_diniyah', 'status_komprehensif')) {
                $table->string('status_komprehensif', 50)->nullable()->after('nilai_komprehensif_huruf');
            }
            if (!Schema::hasColumn('surat_keterangan_ujian_komprehensif_diniyah', 'komprehensif_synced_at')) {
                $table->timestamp('komprehensif_synced_at')->nullable()->after('status_komprehensif');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('surat_keterangan_ujian_komprehensif_diniyah', function (Blueprint $table) {
            $cols = array_values(array_filter([
                Schema::hasColumn('surat_keterangan_ujian_komprehensif_diniyah', 'nilai_komprehensif_angka') ? 'nilai_komprehensif_angka' : null,
                Schema::hasColumn('surat_keterangan_ujian_komprehensif_diniyah', 'nilai_komprehensif_huruf') ? 'nilai_komprehensif_huruf' : null,
                Schema::hasColumn('surat_keterangan_ujian_komprehensif_diniyah', 'status_komprehensif') ? 'status_komprehensif' : null,
                Schema::hasColumn('surat_keterangan_ujian_komprehensif_diniyah', 'komprehensif_synced_at') ? 'komprehensif_synced_at' : null,
            ]));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
