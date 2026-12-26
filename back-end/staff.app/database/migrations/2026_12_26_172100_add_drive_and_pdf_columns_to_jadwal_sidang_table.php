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
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('jadwal_sidang')) {
            Schema::table('jadwal_sidang', function (Blueprint $table) {
                foreach (['local_path', 'drive_link', 'drive_file_id', 'status'] as $col) {
                    if (Schema::hasColumn('jadwal_sidang', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
