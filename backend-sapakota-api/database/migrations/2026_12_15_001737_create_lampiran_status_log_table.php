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
        Schema::create('lampiran_status_log', function (Blueprint $table) {
            $table->increments('id_lampiran');
            $table->unsignedInteger('id_log');
            $table->string('disk')->default('public');
            $table->string('nama_file');
            $table->string('path_file');
            $table->string('mime_type');
            $table->enum('jenis_file', ['foto', 'video', 'dokumen', 'lainnya'])->default('foto');
            $table->unsignedBigInteger('ukuran_file');
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('id_log')
                ->references('id_log')
                ->on('status_log')
                ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lampiran_status_log');
    }
};