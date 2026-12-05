<?php

namespace App\Http\Controllers;

use App\Models\Classroom;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LandingController extends Controller
{
    /** The front page: search and browse public classes, the things people join. */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $price = in_array($request->query('price'), ['free', 'paid'], true) ? $request->query('price') : null;

        $classrooms = Classroom::listed()
            ->search($search)
            ->when($price === 'free', fn ($q) => $q->where(fn ($p) => $p->whereNull('price')->orWhere('price', '<=', 0)))
            ->when($price === 'paid', fn ($q) => $q->where('price', '>', 0))
            ->with(['admin', 'courses:id,title,thumbnail_path'])
            ->withCount(['users', 'courses'])
            ->latest('classrooms.updated_at')
            ->paginate(12)
            ->withQueryString();

        // Lesson totals for the page in one query, not one per class.
        $lessonCounts = DB::table('classroom_course')
            ->join('modules', 'modules.course_id', '=', 'classroom_course.course_id')
            ->join('module_contents', 'module_contents.module_id', '=', 'modules.id')
            ->whereIn('classroom_course.classroom_id', $classrooms->pluck('id'))
            ->groupBy('classroom_course.classroom_id')
            ->selectRaw('classroom_course.classroom_id, count(*) as lessons, sum(case when module_contents.is_free_preview then 1 else 0 end) as previews')
            ->get()
            ->keyBy('classroom_id');

        // Counts for the All / Free / Paid tabs, within the current search.
        $searched = fn () => Classroom::listed()->search($search);
        $tabCounts = [
            '' => $searched()->count(),
            'free' => $searched()->where(fn ($p) => $p->whereNull('price')->orWhere('price', '<=', 0))->count(),
            'paid' => $searched()->where('price', '>', 0)->count(),
        ];

        // The hero's figures, across every public class.
        $publicIds = Classroom::listed()->pluck('id');
        $stats = [
            'classes' => $publicIds->count(),
            'courses' => DB::table('classroom_course')->whereIn('classroom_id', $publicIds)->distinct()->count('course_id'),
            'students' => DB::table('classroom_user')->whereIn('classroom_id', $publicIds)->distinct()->count('user_id'),
        ];
        $teachers = \App\Models\User::whereIn('id', Classroom::listed()->select('admin_id'))->get(['id', 'name', 'email']);

        // "Explore top courses": the biggest courses taught in public classes.
        $topCourses = Course::listed()
            ->with(['creator:id,name', 'classrooms' => fn ($q) => $q->where('is_public', true)->select('classrooms.id', 'title', 'slug')])
            ->withCount('lessons')
            ->orderByDesc('lessons_count')
            ->take(5)
            ->get();

        return view('landing', [
            'features' => Classroom::featuresFor($classrooms->getCollection()),
            'topCourses' => $topCourses,
            'classrooms' => $classrooms,
            'lessonCounts' => $lessonCounts,
            'search' => $search,
            'price' => $price,
            'tabCounts' => $tabCounts,
            'stats' => $stats,
            'teachers' => $teachers,
        ]);
    }

    /** Join a public class from a course page, then open the course. */
    public function join(Request $request, Classroom $classroom)
    {
        abort_unless($classroom->is_public, 403, 'This class is not open to join.');

        $user = $request->user();

        if (! $classroom->isAdministeredBy($user)) {
            $classroom->join($user);
        }

        $course = $classroom->courses()->where('slug', (string) $request->input('course'))->first();

        $message = $classroom->hasUnlocked($user)
            ? 'You have joined ' . $classroom->title . '.'
            : 'You have joined ' . $classroom->title . '. Free preview lessons are open now; unlock the rest for ' . $classroom->priceLabel() . '.';

        session()->flash('payment_status', $message);

        // Built directly: after a Livewire page in the same app, redirect() may be Livewire's.
        return new \Illuminate\Http\RedirectResponse($course ? $course->url() : $classroom->url());
    }

    /** Every public page worth indexing: public classes and the courses they teach. */
    public function sitemap()
    {
        $classrooms = Classroom::listed()->latest('updated_at')->get(['id', 'slug', 'updated_at']);
        $courses = Course::listed()->latest('updated_at')->get(['id', 'slug', 'updated_at']);

        return response()
            ->view('sitemap', ['classrooms' => $classrooms, 'courses' => $courses])
            ->header('Content-Type', 'application/xml');
    }
}
