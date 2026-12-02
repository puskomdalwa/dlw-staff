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
        Schema::table('integration_api_keys', function (Blueprint $table) {
            if (!Schema::hasColumn('integration_api_keys', 'tanggal_diberlakukan')) {
                $table->date('tanggal_diberlakukan')->nullable()->after('is_active');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('integration_api_keys', function (Blueprint $table) {
            if (Schema::hasColumn('integration_api_keys', 'tanggal_diberlakukan')) {
                $table->dropColumn('tanggal_diberlakukan');
            }
        });
    }
};
