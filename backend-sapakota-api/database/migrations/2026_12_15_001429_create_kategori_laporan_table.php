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
            $table->string('nama_kategori');
            $table->string('slug')->nullable()->unique();
            $table->text('deskripsi')->nullable();
            $table->string('ai_label')->nullable();
            $table->string('ikon')->nullable();
            $table->enum('prioritas_default', ['rendah', 'sedang', 'tinggi', 'darurat'])->default('sedang');
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamps();

            $table->foreign('id_instansi')
                ->references('id_instansi')
                ->on('instansi')
                ->restrictOnDelete();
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