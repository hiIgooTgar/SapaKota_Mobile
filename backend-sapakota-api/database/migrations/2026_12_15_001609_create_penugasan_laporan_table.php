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
        Schema::create('penugasan_laporan', function (Blueprint $table) {
            $table->increments('id_penugasan');
            $table->unsignedInteger('id_laporan');
            $table->unsignedInteger('id_instansi');
            $table->unsignedInteger('id_petugas');
            $table->unsignedInteger('id_admin');
            $table->text('catatan_penugasan')->nullable();
            $table->text('alasan_penolakan')->nullable();
            $table->enum('status_penugasan', ['ditugaskan', 'diterima', 'ditolak', 'selesai', 'dibatalkan'])
                ->default('ditugaskan');
            $table->timestamp('ditugaskan_at')->nullable();
            $table->timestamp('diterima_at')->nullable();
            $table->timestamp('selesai_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->foreign('id_laporan')
                ->references('id_laporan')
                ->on('laporan')
                ->cascadeOnDelete();

            $table->foreign('id_instansi')
                ->references('id_instansi')
                ->on('instansi')
                ->restrictOnDelete();

            $table->foreign('id_petugas')
                ->references('id_user')
                ->on('users')
                ->restrictOnDelete();

            $table->foreign('id_admin')
                ->references('id_user')
                ->on('users')
                ->restrictOnDelete();

            $table->index(['id_petugas', 'status_penugasan']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('penugasan_laporan');
    }
};