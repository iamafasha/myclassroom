<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When a member got full access to a paid class: by paying, by being invited, or by
     * already being in the class when it started charging. Null on a paid class means
     * they only see the free preview lessons. Ignored on free classes.
     */
    public function up(): void
    {
        Schema::table('classroom_user', function (Blueprint $table) {
            $table->timestamp('unlocked_at')->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('classroom_user', function (Blueprint $table) {
            $table->dropColumn('unlocked_at');
        });
    }
};
