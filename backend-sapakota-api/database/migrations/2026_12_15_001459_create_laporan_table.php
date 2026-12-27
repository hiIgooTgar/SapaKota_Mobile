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
        Schema::create('laporan', function (Blueprint $table) {
            $table->increments('id_laporan');
            $table->string('client_uuid')->unique();
            $table->string('kode_laporan')->nullable()->unique();
            $table->unsignedInteger('id_user');
            $table->unsignedInteger('id_kategori');
            $table->unsignedInteger('id_laporan_induk')->nullable();
            $table->string('judul');
            $table->text('deskripsi');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('alamat_teks')->nullable();
            $table->enum('status', ['menunggu', 'diverifikasi', 'diproses', 'selesai', 'ditolak'])
                ->default('menunggu');
            $table->enum('prioritas', ['rendah', 'sedang', 'tinggi', 'darurat'])
                ->default('sedang');
            $table->string('ai_label')->nullable();
            $table->decimal('ai_confidence', 4, 3)->nullable();
            $table->boolean('ai_dikoreksi')->default(false);
            $table->string('ai_label_koreksi')->nullable();
            $table->text('alasan_penolakan')->nullable();
            $table->timestamps();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->softDeletes();

            $table->foreign('id_user')
                ->references('id_user')
                ->on('users')
                ->cascadeOnDelete();

            $table->foreign('id_kategori')
                ->references('id_kategori')
                ->on('kategori_laporan')
                ->restrictOnDelete();

            $table->foreign('id_laporan_induk')
                ->references('id_laporan')
                ->on('laporan')
                ->nullOnDelete();

            $table->index(['status', 'id_kategori']);
            $table->index(['latitude', 'longitude']);
            $table->index('id_laporan_induk');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('laporan');
    }
};