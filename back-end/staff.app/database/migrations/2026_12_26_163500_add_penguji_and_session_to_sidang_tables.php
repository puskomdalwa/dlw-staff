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
        if (Schema::hasTable('jadwal_sidang')) {
            Schema::table('jadwal_sidang', function (Blueprint $table) {
                if (!Schema::hasColumn('jadwal_sidang', 'semester')) {
                    $table->string('semester', 100)->nullable()->after('tgl_sidang');
                }
                if (!Schema::hasColumn('jadwal_sidang', 'tempat')) {
                    $table->string('tempat', 255)->nullable()->after('semester');
                }
                if (!Schema::hasColumn('jadwal_sidang', 'local_path')) {
                    $table->string('local_path')->nullable()->after('tempat');
                }
                if (!Schema::hasColumn('jadwal_sidang', 'drive_link')) {
                    $table->string('drive_link')->nullable()->after('local_path');
                }
                if (!Schema::hasColumn('jadwal_sidang', 'drive_file_id')) {
                    $table->string('drive_file_id')->nullable()->after('drive_link');
                }
                if (!Schema::hasColumn('jadwal_sidang', 'status')) {
                    $table->enum('status', ['pending', 'uploaded', 'failed'])->default('pending')->after('drive_file_id');
                }
            });
        }

        if (Schema::hasTable('mahasiswa_sidang')) {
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
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('mahasiswa_sidang')) {
            Schema::table('mahasiswa_sidang', function (Blueprint $table) {
                foreach (['ketua_sidang', 'penguji_1', 'penguji_2', 'jam', 'tempat', 'ruang'] as $col) {
                    if (Schema::hasColumn('mahasiswa_sidang', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('jadwal_sidang')) {
            Schema::table('jadwal_sidang', function (Blueprint $table) {
                foreach (['semester', 'tempat', 'local_path', 'drive_link', 'drive_file_id', 'status'] as $col) {
                    if (Schema::hasColumn('jadwal_sidang', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
