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
        Schema::create('kategori_laporan', function (Blueprint $table) {
            $table->increments('id_kategori');
            $table->unsignedInteger('id_instansi');
            $table->string('nama_kategori', 80);
            $table->text('deskripsi')->nullable();
            $table->string('ai_label', 40)->nullable();
            $table->string('ikon', 40)->nullable();

            $table->foreign('id_instansi')
                ->references('id_instansi')
                ->on('instansi')
                ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kategori_laporan');
    }
};
