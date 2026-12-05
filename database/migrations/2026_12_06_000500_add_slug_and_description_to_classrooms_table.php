<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** Classes get a readable address (/classes/open-physics) and a description for their public page. */
    public function up(): void
    {
        Schema::table('classrooms', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique()->after('title');
            $table->text('description')->nullable()->after('slug');
        });

        $taken = [];

        foreach (DB::table('classrooms')->orderBy('id')->get(['id', 'title']) as $classroom) {
            $base = Str::slug($classroom->title) ?: 'class';
            $slug = $base;

            for ($i = 2; isset($taken[$slug]) || ctype_digit($slug); $i++) {
                $slug = $base . '-' . $i;
            }

            $taken[$slug] = true;
            DB::table('classrooms')->where('id', $classroom->id)->update(['slug' => $slug]);
        }
    }

    public function down(): void
    {
        Schema::table('classrooms', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'description']);
        });
    }
};
