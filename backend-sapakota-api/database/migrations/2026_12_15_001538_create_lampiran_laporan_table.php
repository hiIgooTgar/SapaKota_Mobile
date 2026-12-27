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
        Schema::create('lampiran_laporan', function (Blueprint $table) {
            $table->increments('id_lampiran');
            $table->unsignedInteger('id_laporan');
            $table->string('disk')->default('public');
            $table->string('nama_file');
            $table->string('path_file');
            $table->string('thumbnail')->nullable();
            $table->string('mime_type');
            $table->enum('jenis_file', ['foto', 'video', 'dokumen', 'lainnya'])->default('foto');
            $table->unsignedBigInteger('ukuran_file');
            $table->unsignedInteger('durasi_detik')->nullable();
            $table->unsignedInteger('urutan')->default(1);
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('id_laporan')
                ->references('id_laporan')
                ->on('laporan')
                ->cascadeOnDelete();

            $table->index(['id_laporan', 'urutan']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lampiran_laporan');
    }
};