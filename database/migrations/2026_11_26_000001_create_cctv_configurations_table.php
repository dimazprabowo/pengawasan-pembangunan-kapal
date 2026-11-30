<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cctv_configurations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_kapal_id')->unique()->constrained('data_kapal')->cascadeOnDelete();
            $table->text('app_key')->nullable();
            $table->text('app_secret')->nullable();
            $table->boolean('is_active')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cctv_configurations');
    }
};
