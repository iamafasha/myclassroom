<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Resume now covers PDFs as well as videos, so the table holds a generic position:
     * seconds into a video (total = its duration), or page + fraction through that page
     * in a PDF (total = its page count).
     */
    public function up(): void
    {
        Schema::rename('video_positions', 'content_positions');

        Schema::table('content_positions', function (Blueprint $table) {
            $table->renameColumn('position_seconds', 'position');
            $table->renameColumn('duration_seconds', 'total');
        });
    }

    public function down(): void
    {
        Schema::table('content_positions', function (Blueprint $table) {
            $table->renameColumn('position', 'position_seconds');
            $table->renameColumn('total', 'duration_seconds');
        });

        Schema::rename('content_positions', 'video_positions');
    }
};
