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
        if (Schema::hasTable('mahasiswa_sidang')) {
            Schema::table('mahasiswa_sidang', function (Blueprint $table) {
                if (!Schema::hasColumn('mahasiswa_sidang', 'daftar_sidang_skripsi_id')) {
                    $table->foreignId('daftar_sidang_skripsi_id')
                        ->nullable()
                        ->after('jadwal_sidang_id')
                        ->constrained('daftar_sidang_skripsi')
                        ->onDelete('cascade');
                }

                if (Schema::hasColumn('mahasiswa_sidang', 'pengajuan_judul_id')) {
                    $table->unsignedBigInteger('pengajuan_judul_id')->nullable()->change();
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('mahasiswa_sidang')) {
            Schema::table('mahasiswa_sidang', function (Blueprint $table) {
                if (Schema::hasColumn('mahasiswa_sidang', 'daftar_sidang_skripsi_id')) {
                    $table->dropForeign(['daftar_sidang_skripsi_id']);
                    $table->dropColumn('daftar_sidang_skripsi_id');
                }
            });
        }
    }
};
