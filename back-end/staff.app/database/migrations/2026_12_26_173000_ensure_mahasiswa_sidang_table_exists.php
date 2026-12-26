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
        if (!Schema::hasTable('mahasiswa_sidang')) {
            Schema::create('mahasiswa_sidang', function (Blueprint $table) {
                $table->id();
                $table->foreignId('jadwal_sidang_id')
                    ->constrained('jadwal_sidang')
                    ->onDelete('cascade');
                $table->foreignId('pengajuan_judul_id')
                    ->constrained('pengajuan_judul')
                    ->onDelete('cascade');
                $table->string('ketua_sidang')->nullable();
                $table->string('penguji_1')->nullable();
                $table->string('penguji_2')->nullable();
                $table->string('jam', 50)->nullable();
                $table->string('tempat', 255)->nullable();
                $table->string('ruang', 50)->nullable();
                $table->timestamps();

                $table->unique(['jadwal_sidang_id', 'pengajuan_judul_id'], 'mahasiswa_sidang_unique');
            });
            return;
        }

        Schema::table('mahasiswa_sidang', function (Blueprint $table) {
            if (!Schema::hasColumn('mahasiswa_sidang', 'ketua_sidang')) {
                $table->string('ketua_sidang')->nullable()->after('pengajuan_judul_id');
            }
            if (!Schema::hasColumn('mahasiswa_sidang', 'penguji_1')) {
                $table->string('penguji_1')->nullable()->after('ketua_sidang');
            }
            if (!Schema::hasColumn('mahasiswa_sidang', 'penguji_2')) {
                $table->string('penguji_2')->nullable()->after('penguji_1');
            }
            if (!Schema::hasColumn('mahasiswa_sidang', 'jam')) {
                $table->string('jam', 50)->nullable()->after('penguji_2');
            }
            if (!Schema::hasColumn('mahasiswa_sidang', 'tempat')) {
                $table->string('tempat', 255)->nullable()->after('jam');
            }
            if (!Schema::hasColumn('mahasiswa_sidang', 'ruang')) {
                $table->string('ruang', 50)->nullable()->after('tempat');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Tidak menghapus tabel jika sudah ada data.
    }
};
