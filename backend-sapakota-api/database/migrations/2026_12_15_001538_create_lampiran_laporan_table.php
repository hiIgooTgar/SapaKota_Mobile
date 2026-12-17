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
            $table->string('nama_file', 255);
            $table->string('path_file', 500);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('ukuran_file');
            $table->unsignedInteger('urutan')->default(1);
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('id_laporan')
                ->references('id_laporan')
                ->on('laporan')
                ->cascadeOnDelete();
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
