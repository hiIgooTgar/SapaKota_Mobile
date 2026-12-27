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
        Schema::create('notifikasi', function (Blueprint $table) {
            $table->increments('id_notifikasi');
            $table->unsignedInteger('id_user');
            $table->unsignedInteger('id_laporan')->nullable();
            $table->enum('tipe', ['status', 'penugasan', 'pengumuman', 'sistem'])->default('sistem');
            $table->string('judul');
            $table->text('isi');
            $table->json('data')->nullable();
            $table->boolean('sudah_dibaca')->default(false);
            $table->timestamp('dibaca_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('id_user')
                ->references('id_user')
                ->on('users')
                ->cascadeOnDelete();

            $table->foreign('id_laporan')
                ->references('id_laporan')
                ->on('laporan')
                ->nullOnDelete();

            $table->index(['id_user', 'sudah_dibaca']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifikasi');
    }
};