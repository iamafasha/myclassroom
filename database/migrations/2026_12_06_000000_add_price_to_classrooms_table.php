<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A null price is a free class. Amounts are in the currency's major unit (e.g. 25.00 USD). */
    public function up(): void
    {
        Schema::table('classrooms', function (Blueprint $table) {
            $table->decimal('price', 12, 2)->nullable()->after('is_public');
            $table->string('currency', 3)->nullable()->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('classrooms', function (Blueprint $table) {
            $table->dropColumn(['price', 'currency']);
        });
    }
};
