<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Module extends Model
{
    use Concerns\RemembersOldSlugs;

    protected $guarded = [];

    /** Module slugs are only unique within their course. */
    public function slugScopeId(): int
    {
        return (int) $this->course_id;
    }

    /** A slug from the title, unique within the course: "week-1", then "week-1-2". */
    public static function uniqueSlugFor($courseId, string $title, $ignoreId = null): string
    {
        $base = \Illuminate\Support\Str::slug($title) ?: 'module';
        $slug = $base;

        for ($i = 2; self::where('course_id', $courseId)->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }

    /** This module in the course browser: /course/{course}/module/{module}. */
    public function url(array $query = []): string
    {
        return route('course.module.show', ['courseSlug' => $this->course->slug, 'moduleSlug' => $this->slug] + $query);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function moduleContents()
    {
        return $this->hasMany(ModuleContent::class)->orderBy('sort_order', 'asc')->orderBy('id', 'asc');
    }

    /**
     * When work on this module starts: the earliest date across its contents, so planning a
     * content's start date moves the module with it. Falls back to the module's own date
     * while it has no contents.
     */
    public function startDate()
    {
        return $this->moduleContents
            ->map(fn (ModuleContent $moduleContent) => $moduleContent->studyDate())
            ->filter()
            ->min() ?? $this->created_at;
    }

    /**
     * How far `$user` has got through this module: lessons completed out of the total.
     * Load `moduleContents.progress` (scoped to the user) first to avoid a query per lesson.
     *
     * @return array{completed: int, total: int, percent: int}
     */
    public function progressFor($user): array
    {
        $total = $this->moduleContents->count();
        $completed = $this->moduleContents
            ->filter(fn (ModuleContent $moduleContent) => $moduleContent->isCompletedFor($user))
            ->count();

        return [
            'completed' => $completed,
            'total' => $total,
            'percent' => $total > 0 ? (int) round($completed / $total * 100) : 0,
        ];
    }
}
