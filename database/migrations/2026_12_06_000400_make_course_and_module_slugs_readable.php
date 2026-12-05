<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Course and module URLs move from ids to slugs (/course/physics-101/module/week-1).
     * Module slugs only need to be unique inside their course, and the old generated
     * ones carried a timestamp or random suffix, so they are rebuilt from the titles.
     * Course slugs only lose the timestamp the course browser used to append; slugs
     * an owner typed in are left alone. Nothing linked to slugs before this.
     */
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->text('description')->nullable()->after('slug');
        });

        Schema::table('modules', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->unique(['course_id', 'slug']);
        });

        $taken = DB::table('courses')->pluck('slug')->flip()->all();

        foreach (DB::table('courses')->get(['id', 'title', 'slug']) as $course) {
            if (! preg_match('/-\d{9,}$/', $course->slug)) {
                continue;
            }

            unset($taken[$course->slug]);
            $slug = $this->unique(Str::slug($course->title) ?: 'course', $taken);
            $taken[$slug] = true;

            DB::table('courses')->where('id', $course->id)->update(['slug' => $slug]);
        }

        foreach (DB::table('modules')->orderBy('sort_order')->orderBy('id')->get(['id', 'course_id', 'title'])->groupBy('course_id') as $modules) {
            $taken = [];

            foreach ($modules as $module) {
                $slug = $this->unique(Str::slug($module->title) ?: 'module', $taken);
                $taken[$slug] = true;

                DB::table('modules')->where('id', $module->id)->update(['slug' => $slug]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('modules', function (Blueprint $table) {
            $table->dropUnique(['course_id', 'slug']);
        });

        // Module slugs repeat across courses now; make them globally unique again.
        foreach (DB::table('modules')->get(['id', 'slug']) as $module) {
            DB::table('modules')->where('id', $module->id)->update(['slug' => $module->slug . '-' . $module->id]);
        }

        Schema::table('modules', function (Blueprint $table) {
            $table->unique('slug');
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('description');
        });
    }

    private function unique(string $base, array $taken): string
    {
        $slug = $base;

        for ($i = 2; isset($taken[$slug]); $i++) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }
};
