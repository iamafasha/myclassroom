<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where each person stopped in each video, so playback resumes there on any device.
     * Keyed by the video block (content), so a video shared by two lessons resumes the same.
     */
    public function up(): void
    {
        Schema::create('video_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_id')->constrained()->cascadeOnDelete();
            $table->decimal('position_seconds', 10, 2)->default(0);
            $table->decimal('duration_seconds', 10, 2)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'content_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_positions');
    }
};
