<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cctv_cameras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_kapal_id')->constrained('data_kapal')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('vendor', 20)->default('ezviz');
            $table->string('device_serial', 50)->nullable();
            $table->unsignedSmallInteger('channel_no')->nullable();
            $table->text('stream_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['data_kapal_id', 'device_serial', 'channel_no'], 'cctv_device_channel_unique');
            $table->index(['data_kapal_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cctv_cameras');
    }
};
