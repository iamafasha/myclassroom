<?php

namespace App\Support;

use App\Models\Classroom;
use App\Models\Course;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public face of a course at /course/{slug}: what it covers, who teaches it and
 * the classes that offer it, with a way in. Shown to guests and to signed-in people
 * who aren't in the course yet.
 */
class PublicCoursePage
{
    public static function response(Course $course): Response
    {
        $course->load([
            'creator',
            'classrooms' => fn ($q) => $q->where('is_public', true)->with('admin'),
            'modules' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
            'modules.moduleContents:id,module_id,label,is_free_preview,sort_order',
        ]);

        $user = auth()->user();

        // Sign up or log in from here, and come straight back to this course.
        if (! $user) {
            session()->put('url.intended', $course->url());
        }

        $offerings = $course->classrooms
            ->sortBy(fn (Classroom $classroom) => [$classroom->isPaid() ? 1 : 0, (float) $classroom->price])
            ->map(fn (Classroom $classroom) => [
                'classroom' => $classroom,
                'isMember' => $user && $classroom->hasMember($user),
                'isUnlocked' => $user && $classroom->hasMember($user) && $classroom->hasUnlocked($user),
            ])
            ->values();

        $lessonCount = $course->modules->sum(fn ($module) => $module->moduleContents->count());
        $previewCount = $course->modules->sum(fn ($module) => $module->moduleContents->where('is_free_preview', true)->count());

        return response()->view('courses.public', [
            'course' => $course,
            'offerings' => $offerings,
            'lessonCount' => $lessonCount,
            'previewCount' => $previewCount,
            'description' => self::description($course, $lessonCount),
            'isPaidAnywhere' => $offerings->contains(fn ($o) => $o['classroom']->isPaid()),
        ]);
    }

    /** The owner's description, or one written from the syllabus when there is none. */
    public static function description(Course $course, ?int $lessonCount = null): string
    {
        if (filled($course->description)) {
            return $course->description;
        }

        $lessonCount ??= $course->lessons()->count();
        $modules = $course->modules->pluck('title')->take(4)->implode(', ');
        $by = $course->creator?->name ? ' by ' . $course->creator->name : '';

        return Str::of($course->title . $by . ': ' . $lessonCount . ' ' . Str::plural('lesson', $lessonCount))
            ->when($modules !== '', fn ($s) => $s->append(' covering ' . $modules))
            ->append('.')
            ->toString();
    }
}
