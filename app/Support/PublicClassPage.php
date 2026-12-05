<?php

namespace App\Support;

use App\Models\Classroom;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public face of a class at /classes/{slug}: who teaches it, what it costs, and
 * every course, module and lesson it covers. For guests and signed-in people who
 * aren't in it yet.
 */
class PublicClassPage
{
    public static function response(Classroom $classroom): Response
    {
        $classroom->load([
            'admin',
            'courses.modules' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
            'courses.modules.moduleContents:id,module_id,label,is_free_preview,sort_order',
        ])->loadCount('users');

        $user = auth()->user();

        // Sign up or log in from here, and come straight back to this class.
        if (! $user) {
            session()->put('url.intended', $classroom->url());
        }

        $lessons = $classroom->courses->flatMap(fn ($course) => $course->modules->flatMap->moduleContents);

        return response()->view('classes.public', [
            'classroom' => $classroom,
            'features' => Classroom::featuresFor([$classroom])[$classroom->id] ?? [],
            'lessonCount' => $lessons->count(),
            'previewCount' => $lessons->where('is_free_preview', true)->count(),
            'description' => self::description($classroom, $lessons->count()),
        ]);
    }

    /** The owner's description, or one written from the courses when there is none. */
    public static function description(Classroom $classroom, ?int $lessonCount = null): string
    {
        if (filled($classroom->description)) {
            return $classroom->description;
        }

        $courses = $classroom->courses->pluck('title');
        $by = $classroom->admin?->name ? ' with ' . $classroom->admin->name : '';
        $lessonCount ??= 0;

        return Str::of($classroom->title . $by . ': ')
            ->append($courses->isEmpty()
                ? 'a new online class.'
                : $courses->count() . ' ' . Str::plural('course', $courses->count()) . ' (' . $courses->take(4)->implode(', ') . ')'
                    . ($lessonCount ? ', ' . $lessonCount . ' ' . Str::plural('lesson', $lessonCount) : '') . '.')
            ->toString();
    }
}
