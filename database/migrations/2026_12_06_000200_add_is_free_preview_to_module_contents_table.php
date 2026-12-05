<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A lesson anyone in the class may open before paying. */
    public function up(): void
    {
        Schema::table('module_contents', function (Blueprint $table) {
            $table->boolean('is_free_preview')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('module_contents', function (Blueprint $table) {
            $table->dropColumn('is_free_preview');
        });
    }
};
