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
        Schema::create('status_log', function (Blueprint $table) {
            $table->increments('id_log');
            $table->unsignedInteger('id_laporan');
            $table->unsignedInteger('id_pengubah')->nullable();
            $table->enum('sumber_perubahan', ['admin', 'petugas', 'system']);
            $table->string('status_lama')->nullable();
            $table->string('status_baru');
            $table->text('catatan')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('id_laporan')
                ->references('id_laporan')
                ->on('laporan')
                ->cascadeOnDelete();

            $table->foreign('id_pengubah')
                ->references('id_user')
                ->on('users')
                ->nullOnDelete();

            $table->index(['id_laporan', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('status_log');
    }
};