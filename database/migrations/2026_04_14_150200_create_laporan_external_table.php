<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laporan_external', function (Blueprint $table) {
            $table->id();
            $table->foreignId('laporan_harian_id')->nullable()->constrained('laporan_harian')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('laporan_mingguan_id')->nullable()->constrained('laporan_mingguan')->cascadeOnDelete();
            $table->foreignId('laporan_bulanan_id')->nullable()->constrained('laporan_bulanan')->cascadeOnDelete();
            $table->string('kategori', 20)->default('lainnya');
            $table->string('judul');
            $table->text('deskripsi')->nullable();
            $table->date('tanggal_terbit')->nullable();
            $table->date('tanggal_kadaluarsa')->nullable();
            $table->string('tempat', 150)->nullable();
            $table->string('nomor_dokumen', 150)->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->enum('file_status', ['pending', 'processing', 'completed', 'failed'])->default('pending');
            $table->text('file_error')->nullable();
            $table->json('rendered_pages')->nullable();
            $table->timestamp('file_processed_at')->nullable();
            $table->timestamps();

            $table->index('laporan_mingguan_id');
            $table->index('laporan_bulanan_id');
            $table->index('kategori');
            $table->index('file_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan_external');
    }
};
