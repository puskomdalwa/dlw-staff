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
        Schema::create('sk_yudisium_siakad_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_id', 100)->index();
            $table->string('nomor_surat')->nullable()->index();
            $table->unsignedInteger('prodi_id')->nullable()->index();
            $table->unsignedInteger('batch_number')->default(1);
            $table->unsignedInteger('total_batches')->default(1);
            $table->unsignedInteger('total_items')->default(0);
            $table->string('status', 30)->default('pending')->index(); // pending, processing, success, partial, failed
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('not_found_count')->default(0);
            $table->longText('not_found_nims')->nullable();
            $table->longText('items')->nullable();
            $table->text('response_message')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sk_yudisium_siakad_batches');
    }
};
