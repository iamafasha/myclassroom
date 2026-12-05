<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Module extends Model
{
    protected $guarded = [];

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
