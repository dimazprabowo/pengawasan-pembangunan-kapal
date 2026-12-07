<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Adendum perpanjangan waktu kontrak — menambah minggu proyek di
        // luar periode pelaksanaan utama. Minggu adendum melanjutkan nomor
        // minggu kontrak (M{total+1}, M{total+2}, ...) dan plan-nya membagi
        // sisa progress (100% - realisasi terkini) per work group.
        Schema::create('kurva_s_adendum', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_kapal_id')->constrained('data_kapal')->cascadeOnDelete();
            $table->unsignedSmallInteger('nomor');
            $table->date('tanggal_mulai')->nullable(); // null = otomatis lanjut dari akhir periode sebelumnya
            $table->unsignedSmallInteger('durasi_hari');
            $table->json('minggu_bulan_map')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['data_kapal_id', 'nomor']);
        });

        // Rencana adendum per bulan per work group — bulan_ke LOKAL dalam
        // adendum (1..jumlah bulan adendum); dibagi rata ke minggu-minggu
        // bulannya seperti kurva_s_rencana utama. Nilai dalam poin persen
        // proyek; total per grup dibatasi sisa bobot grup.
        Schema::create('kurva_s_adendum_rencana', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adendum_id')->constrained('kurva_s_adendum')->cascadeOnDelete();
            $table->foreignId('work_group_id')->constrained('kurva_s_work_groups')->cascadeOnDelete();
            $table->unsignedSmallInteger('bulan_ke');
            $table->decimal('pct_rencana', 8, 3)->default(0);
            $table->string('keterangan')->nullable();
            $table->timestamps();

            $table->unique(['adendum_id', 'work_group_id', 'bulan_ke'], 'kurva_s_adendum_rencana_unique');
        });

        // Override rencana per minggu lokal adendum (pola kurva_s_rencana_mingguan
        // utama — "mingguan menang"): bulan yang punya baris di sini memakai
        // nilai mingguan tersimpan apa adanya, sisanya bagi-rata bulanan.
        Schema::create('kurva_s_adendum_rencana_mingguan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adendum_id')->constrained('kurva_s_adendum')->cascadeOnDelete();
            $table->foreignId('work_group_id')->constrained('kurva_s_work_groups')->cascadeOnDelete();
            $table->unsignedSmallInteger('minggu_ke'); // nomor minggu LOKAL adendum
            $table->decimal('pct_rencana', 8, 3)->default(0);
            $table->timestamps();

            $table->unique(['adendum_id', 'work_group_id', 'minggu_ke'], 'kurva_s_adendum_rencana_mingguan_unique');
        });

        // Lampiran adendum — banyak file gambar/PDF per adendum (dokumen
        // adendum resmi). Setiap dokumen punya judul sendiri (bukan judul
        // adendum — nama adendum otomatis "Adendum {nomor}").
        // Diproses async oleh ProcessKurvaSAdendumFile.
        Schema::create('kurva_s_adendum_file', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adendum_id')->constrained('kurva_s_adendum')->cascadeOnDelete();
            $table->string('judul');
            $table->string('file_path')->nullable();
            $table->string('file_name');
            $table->unsignedBigInteger('file_size')->nullable();
            $table->enum('file_status', ['pending', 'processing', 'completed', 'failed'])->default('pending');
            $table->text('file_error')->nullable();
            $table->timestamp('file_processed_at')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('adendum_id');
            $table->index('file_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kurva_s_adendum_file');
        Schema::dropIfExists('kurva_s_adendum_rencana_mingguan');
        Schema::dropIfExists('kurva_s_adendum_rencana');
        Schema::dropIfExists('kurva_s_adendum');
    }
};
