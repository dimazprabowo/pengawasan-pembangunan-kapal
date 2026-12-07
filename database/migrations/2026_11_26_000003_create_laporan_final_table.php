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
        Schema::create('laporan_final', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proyek_folder_id')->unique()->constrained('proyek_folders')->cascadeOnDelete()
                ->comment('Satu laporan final per folder — mengagregasi seluruh data kapal di dalamnya');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete()
                ->comment('User yang terakhir memicu generate dokumen');

            // Word document generation
            $table->string('doc_path')->nullable();
            $table->string('doc_name')->nullable();
            $table->enum('doc_status', ['pending', 'processing', 'completed', 'failed'])->nullable();
            $table->timestamp('doc_generated_at')->nullable();
            $table->text('doc_error')->nullable();

            // Released PDF (konversi docx → pdf rilis)
            $table->string('pdf_path')->nullable();
            $table->string('pdf_name')->nullable();
            $table->enum('pdf_status', ['pending', 'processing', 'completed', 'failed'])->nullable();
            $table->timestamp('pdf_generated_at')->nullable();
            $table->text('pdf_error')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('laporan_final');
    }
};
