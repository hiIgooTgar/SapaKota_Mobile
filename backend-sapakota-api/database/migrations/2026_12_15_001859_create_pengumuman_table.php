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
        Schema::create('pengumuman', function (Blueprint $table) {
            $table->increments('id_pengumuman');
            $table->unsignedInteger('id_user');
            $table->string('judul');
            $table->string('slug')->nullable()->unique();
            $table->string('ringkasan')->nullable();
            $table->text('isi');
            $table->string('gambar')->nullable();
            $table->enum('status_publikasi', ['draft', 'publish', 'arsip'])->default('draft');
            $table->date('tgl_terbit')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable();

            $table->foreign('id_user')
                ->references('id_user')
                ->on('users')
                ->restrictOnDelete();

            $table->index(['status_publikasi', 'tgl_terbit']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pengumuman');
    }
};