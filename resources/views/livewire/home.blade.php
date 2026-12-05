<?php

use App\Models\Classroom;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\LiveClassContent;
use App\Models\Module;
use App\Models\ModuleContent;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    /** Which module the "Your module" carousel is showing: an index into $this->modules. */
    public int $moduleCursor = 0;

    /** Narrows the whole screen to one class. Null means every class the user is in. */
    #[Url(as: 'class')]
    public ?int $classroomId = null;

    public function mount()
    {
        // A class from someone else's account, or one left behind, must not filter anything.
        if ($this->classroomId && !$this->classrooms->contains('id', $this->classroomId)) {
            $this->classroomId = null;
        }

        // No class in the link: reopen the one they last had open, if they're still in it.
        // Picking "All classes" stores no class, so that choice comes back too.
        if (! $this->classroomId) {
            $lastId = auth()->user()->last_classroom_id;
            if ($lastId && $this->classrooms->contains('id', $lastId)) {
                $this->classroomId = (int) $lastId;
            }
        }

        // When the user belongs to just one class, default to it so its syllabus order applies automatically.
        if (! $this->classroomId && $this->classrooms->count() === 1) {
            $this->classroomId = $this->classrooms->first()->id;
        }

        auth()->user()->rememberClassroom($this->classroomId);

        $this->focusLatestModule();
    }

    public function selectClassroom(?int $classroomId)
    {
        $this->classroomId = $classroomId && $this->classrooms->contains('id', $classroomId) ? $classroomId : null;
        auth()->user()->rememberClassroom($this->classroomId);

        // The old cursor points into a different list of modules now.
        unset($this->courses, $this->courseIds, $this->modules, $this->latestModule, $this->lessonTotals, $this->currentClassroom, $this->upcomingClasses, $this->latestPastClass, $this->nextLesson, $this->resumeCards);
        $this->focusLatestModule();
    }

    /** Point the carousel at the newest module, so it opens where the user left off. */
    private function focusLatestModule(): void
    {
        $this->moduleCursor = 0;

        $latestId = $this->latestModule?->id;

        if ($latestId) {
            $index = $this->modules->search(fn ($module) => $module->id === $latestId);
            $this->moduleCursor = $index === false ? 0 : $index;
        }
    }

    /** Classes the user administers or attends, the ones worth switching between. */
    #[Computed]
    public function classrooms()
    {
        return Classroom::query()
            ->where(fn ($q) => $q->where('admin_id', auth()->id())
                ->orWhereHas('users', fn ($u) => $u->where('users.id', auth()->id())))
            ->orderBy('title')
            ->get();
    }

    /**
     * How far through each class the user is, keyed by classroom id: lessons finished out
     * of every lesson in the class's courses this person can reach. One query for the picker.
     */
    #[Computed]
    public function classroomPercents()
    {
        $classIds = $this->classrooms->pluck('id');
        $visibleCourseIds = Course::visibleTo(auth()->user())->pluck('courses.id');

        if ($classIds->isEmpty() || $visibleCourseIds->isEmpty()) {
            return collect();
        }

        return ModuleContent::query()
            ->join('modules', 'modules.id', '=', 'module_contents.module_id')
            ->join('classroom_course', 'classroom_course.course_id', '=', 'modules.course_id')
            ->leftJoin('module_content_user', $this->myProgressJoin())
            ->whereIn('classroom_course.classroom_id', $classIds)
            ->whereIn('modules.course_id', $visibleCourseIds)
            ->groupBy('classroom_course.classroom_id')
            ->selectRaw('classroom_course.classroom_id, count(*) as total, count(module_content_user.completed_at) as done')
            ->get()
            ->mapWithKeys(fn ($row) => [
                $row->classroom_id => $row->total > 0 ? (int) round($row->done / $row->total * 100) : 0,
            ]);
    }

    #[Computed]
    public function currentClassroom()
    {
        return $this->classroomId ? $this->classrooms->firstWhere('id', $this->classroomId) : null;
    }

    public function previousModule()
    {
        $this->moduleCursor = max(0, $this->moduleCursor - 1);
    }

    public function nextModule()
    {
        $this->moduleCursor = min($this->modules->count() - 1, $this->moduleCursor + 1);
    }

    /** Courses feeding the screen: everything visible, or only what the picked class teaches. */
    #[Computed]
    public function courses()
    {
        return Course::visibleTo(auth()->user())
            ->when($this->classroomId, fn ($q) => $q->whereHas(
                'classrooms',
                fn ($classroom) => $classroom->whereKey($this->classroomId)
            ))
            ->withCount('modules')
            // Inside one class, follow the syllabus order its manager arranged.
            ->orderedForClassroom($this->classroomId)
            ->get();
    }

    #[Computed]
    public function courseIds()
    {
        return $this->courses->pluck('id');
    }

    /** Every module the user can reach, in course then syllabus order — the carousel walks this list. */
    #[Computed]
    public function modules()
    {

        if ($this->courseIds->isEmpty()) {
            return collect();
        }

        // Course order comes from the already-ordered course list rather than being
        // re-derived here, so the carousel and the course cards can never disagree.
        // sortBy is stable, so each course keeps its own syllabus order within.
        $coursePosition = $this->courseIds->flip();


        return Module::with('course')
            ->whereIn('course_id', $this->courseIds)
            ->orderBy('modules.sort_order')
            ->orderBy('modules.id')
            ->get()
            ->sortBy(fn (Module $module) => $coursePosition[$module->course_id] ?? PHP_INT_MAX)
            ->values();
    }

    #[Computed]
    public function currentModule()
    {
        return $this->modules->get($this->moduleCursor) ?? $this->modules->first();
    }

    /** The most recently added module: what "your latest class" points at. */
    #[Computed]
    public function latestModule()
    {
        if ($this->courseIds->isEmpty()) {
            return null;
        }

        return Module::with('course')
            ->whereIn('course_id', $this->courseIds)
            ->latest('created_at')
            ->latest('id')
            ->first();
    }

    /** "This lesson is finished by me", for whereHas/whereDoesntHave. */
    private function finishedByMe(): callable
    {
        return fn ($query) => $query->where('user_id', auth()->id())->whereNotNull('completed_at');
    }

    /**
     * Joins in only the current user's progress rows, so every tally below counts what
     * this person has finished rather than what anybody in the class has.
     */
    private function myProgressJoin(): callable
    {
        return fn ($join) => $join
            ->on('module_content_user.module_content_id', '=', 'module_contents.id')
            ->where('module_content_user.user_id', auth()->id());
    }

    /** Lesson tallies per module, so progress bars never trigger a query per card. */
    #[Computed]
    public function lessonTotals()
    {
        if ($this->courseIds->isEmpty()) {
            return collect();
        }

        return ModuleContent::query()
            ->join('modules', 'modules.id', '=', 'module_contents.module_id')
            ->leftJoin('module_content_user', $this->myProgressJoin())
            ->whereIn('modules.course_id', $this->courseIds)
            ->groupBy('module_contents.module_id')
            ->selectRaw('module_contents.module_id, count(*) as total, count(module_content_user.completed_at) as done')
            ->get()
            ->keyBy('module_id');
    }

    public function moduleProgress(?Module $module): array
    {
        $row = $module ? $this->lessonTotals->get($module->id) : null;

        $total = (int) ($row->total ?? 0);
        $done = (int) ($row->done ?? 0);

        return [
            'total' => $total,
            'done' => $done,
            'percent' => $total > 0 ? (int) round($done / $total * 100) : 0,
        ];
    }

    /** The four tiles under the carousel, for whichever module is on screen. */
    #[Computed]
    public function moduleStats()
    {
        $module = $this->currentModule;

        if (!$module) {
            return ['lessons' => [0, 0], 'exercises' => [0, 0], 'liveClasses' => [0, 0], 'score' => null];
        }

        $progress = $this->moduleProgress($module);

        $exercisePivots = DB::table('content_module_content')
            ->join('module_contents', 'module_contents.id', '=', 'content_module_content.module_content_id')
            ->where('module_contents.module_id', $module->id)
            ->where('content_module_content.is_exercise', true)
            ->whereNull('content_module_content.removed_at')
            ->pluck('content_module_content.id');

        $submitted = $exercisePivots->isEmpty() ? 0 : DB::table('content_exercise_answers')
            ->whereIn('content_module_content_id', $exercisePivots)
            ->where('user_id', auth()->id())
            ->count();

        $liveClasses = $this->liveClassesOfModule($module);

        // This user's freshest quiz result in this module, shown as-is ("3/5").
        $score = ModuleContent::query()
            ->join('module_content_user', 'module_content_user.module_content_id', '=', 'module_contents.id')
            ->where('module_contents.module_id', $module->id)
            ->where('module_content_user.user_id', auth()->id())
            ->whereNotNull('module_content_user.quiz_score')
            ->latest('module_content_user.updated_at')
            ->value('module_content_user.quiz_score');

        return [
            'lessons' => [$progress['done'], $progress['total']],
            'exercises' => [$submitted, $exercisePivots->count()],
            'liveClasses' => [
                $liveClasses->filter(fn ($class) => $class->status() !== 'ended')->count(),
                $liveClasses->count(),
            ],
            'score' => $score,
        ];
    }

    private function liveClassesOfModule(Module $module)
    {
        $ids = DB::table('content_module_content')
            ->join('module_contents', 'module_contents.id', '=', 'content_module_content.module_content_id')
            ->join('contents', 'contents.id', '=', 'content_module_content.content_id')
            ->where('module_contents.module_id', $module->id)
            ->where('contents.contentable_type', LiveClassContent::class)
            ->whereNull('content_module_content.removed_at')
            ->pluck('contents.contentable_id');

        return $ids->isEmpty() ? collect() : LiveClassContent::whereIn('id', $ids)->get();
    }

    /** First unfinished lesson anywhere, following course then syllabus order. */
    #[Computed]
    public function nextLesson()
    {
        return $this->nextLessonIn($this->courseIds);
    }

    /** First unfinished lesson in the given courses, or their first lesson once all are done. */
    private function nextLessonIn($courseIds): ?ModuleContent
    {
        if (collect($courseIds)->isEmpty()) {
            return null;
        }

        return $this->lessonQuery($courseIds)->whereDoesntHave('progress', $this->finishedByMe())->first()
            ?? $this->lessonQuery($courseIds)->first();
    }

    /**
     * "Pick up where you left off" cards. Looking at every class with more than one to
     * choose from, there is one per class (plus one for courses of the user's own that no
     * class teaches), each pointing at that class's next lesson. A class with nothing to
     * study yet gets no card. Otherwise, a single card for the screen as a whole.
     *
     * @return \Illuminate\Support\Collection<int, array{classroom: ?Classroom, label: ?string, lesson: ?ModuleContent}>
     */
    #[Computed]
    public function resumeCards()
    {
        $single = collect([['classroom' => $this->currentClassroom, 'label' => null, 'lesson' => $this->nextLesson]]);

        if ($this->classroomId || $this->classrooms->count() < 2) {
            return $single;
        }

        $courses = $this->courses->loadMissing('classrooms:id');
        $myClassIds = $this->classrooms->pluck('id');

        $cards = $this->classrooms->map(fn (Classroom $classroom) => [
            'classroom' => $classroom,
            'label' => $classroom->title,
            'lesson' => $this->nextLessonIn(
                $courses->filter(fn ($course) => $course->classrooms->contains('id', $classroom->id))->pluck('id')
            ),
        ]);

        $ownCourseIds = $courses
            ->filter(fn ($course) => $course->classrooms->pluck('id')->intersect($myClassIds)->isEmpty())
            ->pluck('id');

        $cards->push(['classroom' => null, 'label' => 'Your own courses', 'lesson' => $this->nextLessonIn($ownCourseIds)]);

        $cards = $cards->filter(fn ($card) => $card['lesson'])->values();

        // Nothing anywhere: fall back to the single card and its empty state.
        return $cards->isEmpty() ? $single : $cards;
    }

    /** The most recent live class that has already ended, for the "latest class" band. */
    #[Computed]
    public function latestPastClass()
    {
        if ($this->courseIds->isEmpty()) {
            return null;
        }

        // Started in the past, newest first; one still running is skipped as not over yet.
        return LiveClassContent::query()
            ->with('content.moduleContents.module.course')
            ->whereHas('content.moduleContents.module', fn ($q) => $q->whereIn('course_id', $this->courseIds))
            ->where('starts_at', '<=', now())
            ->orderByDesc('starts_at')
            ->limit(10)
            ->get()
            ->first(fn ($class) => $class->status() === 'ended');
    }

    private function lessonQuery($courseIds = null)
    {
        return ModuleContent::with(['contents.contentable', 'module.course'])
            ->join('modules', 'modules.id', '=', 'module_contents.module_id')
            ->join('courses', 'courses.id', '=', 'modules.course_id')
            ->whereIn('modules.course_id', $courseIds ?? $this->courseIds)
            ->orderBy('courses.title')
            ->orderBy('modules.sort_order')
            ->orderBy('modules.id')
            ->orderBy('module_contents.sort_order')
            ->orderBy('module_contents.id')
            ->select('module_contents.*');
    }

    /** Live classes running now or still ahead, soonest first. */
    #[Computed]
    public function upcomingClasses()
    {
        if ($this->courseIds->isEmpty()) {
            return collect();
        }

        return LiveClassContent::query()
            ->with('content.moduleContents.module.course')
            ->whereHas('content.moduleContents.module', fn ($q) => $q->whereIn('course_id', $this->courseIds))
            ->where('starts_at', '>=', now()->subDay())
            ->orderBy('starts_at')
            ->get()
            ->filter(fn ($class) => $class->status() !== 'ended')
            ->take(4)
            ->values();
    }

    /** Course cards on the right rail: title, owner and how far through it the user is. */
    #[Computed]
    public function courseProgress()
    {
        if ($this->courseIds->isEmpty()) {
            return collect();
        }

        $totals = ModuleContent::query()
            ->join('modules', 'modules.id', '=', 'module_contents.module_id')
            ->leftJoin('module_content_user', $this->myProgressJoin())
            ->whereIn('modules.course_id', $this->courseIds)
            ->groupBy('modules.course_id')
            ->selectRaw('modules.course_id, count(*) as total, count(module_content_user.completed_at) as done')
            ->get()
            ->keyBy('course_id');

        // A class manager's sign-off, loaded in one query for the whole rail.
        $signedOff = CourseEnrollment::query()
            ->whereIn('course_id', $this->courseIds)
            ->where('user_id', auth()->id())
            ->whereNotNull('completed_at')
            ->pluck('course_id')
            ->flip();

        return $this->courses
            ->map(function ($course) use ($totals, $signedOff) {
                $total = (int) ($totals[$course->id]->total ?? 0);
                $done = (int) ($totals[$course->id]->done ?? 0);

                return [
                    'course' => $course,
                    'total' => $total,
                    'done' => $done,
                    'percent' => $total > 0 ? (int) round($done / $total * 100) : 0,
                    'signedOff' => $signedOff->has($course->id),
                ];
            });
    }

    /** "Video", "Quiz", "Live class"… taken from the first piece of content on the lesson. */
    public function lessonKind(?ModuleContent $lesson): string
    {
        $contentable = $lesson?->contents->first()?->contentable;

        if (!$contentable) {
            return 'Lesson';
        }

        return \Illuminate\Support\Str::headline(
            str_replace('Content', '', class_basename($contentable))
        );
    }
}; ?>

<div class="home-wrap">
    <style>
        .home-wrap { display: flex; width: 100%; height: 100%; overflow: hidden; }

        .home-main { flex: 1; min-width: 0; overflow-y: auto; padding: 32px 36px 48px; }

        .home-side {
            width: 360px;
            flex-shrink: 0;
            overflow-y: auto;
            padding: 28px 24px 48px;
            background: rgb(var(--c-gray-50));
            border-left: 1px solid var(--border-color);
        }

        .home-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 24px; }
        .home-greeting { font-size: 26px; font-weight: 500; color: rgb(var(--c-gray-900)); margin: 0 0 4px; }
        .home-greeting strong { font-weight: 800; }
        .home-subgreeting { font-size: 13px; color: var(--text-secondary); margin: 0; }

        /* Class switcher */
        .class-picker { position: relative; flex-shrink: 0; }

        .class-picker-btn {
            display: flex; align-items: center; gap: 8px;
            background: rgb(var(--c-white));
            border: 1px solid rgb(var(--c-gray-300));
            border-radius: 9999px;
            padding: 9px 14px;
            font-size: 13px;
            font-weight: 600;
            color: rgb(var(--c-gray-700));
            cursor: pointer;
            max-width: 260px;
            transition: border-color 0.15s, box-shadow 0.15s;
        }
        .class-picker-btn:hover { border-color: rgb(var(--c-gray-400)); box-shadow: 0 1px 3px rgba(16, 24, 40, 0.08); }
        .class-picker-value { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        .class-picker-menu {
            position: absolute;
            top: calc(100% + 6px);
            right: 0;
            z-index: 40;
            min-width: 250px;
            max-height: 300px;
            overflow-y: auto;
            background: rgb(var(--c-white));
            border: 1px solid rgb(var(--c-gray-300));
            border-radius: 10px;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            padding: 4px;
        }

        .class-picker-option {
            width: 100%;
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            background: transparent;
            border: none;
            border-radius: 7px;
            padding: 10px 12px;
            font-size: 13px;
            font-weight: 600;
            color: rgb(var(--c-gray-900));
            text-align: left;
            cursor: pointer;
        }
        .class-picker-option:hover { background: rgb(var(--c-gray-100)); }
        .class-picker-option.selected { background: rgb(var(--c-blue-50)); color: var(--primary-blue); }

        .class-picker-hint { font-size: 11px; font-weight: 500; color: var(--text-secondary); flex-shrink: 0; }
        .class-picker-option.selected .class-picker-hint { color: rgb(var(--c-blue-400)); }

        .home-card {
            background: rgb(var(--c-white));
            border: 1px solid var(--border-color);
            border-radius: 14px;
            box-shadow: 0 1px 2px rgba(16, 24, 40, 0.04);
        }

        /* Hero: pick up where you left off */
        .resume-stack { display: grid; gap: 12px; margin-bottom: 28px; }
        .resume-card { display: flex; align-items: stretch; overflow: hidden; }
        /* Which class a card belongs to, when there is one card per class. */
        .resume-class {
            display: inline-block; vertical-align: 2px; margin-left: 8px;
            font-size: 11px; font-weight: 700; color: rgb(var(--c-indigo-700));
            background: rgb(var(--c-indigo-50)); border: 1px solid rgb(var(--c-indigo-200)); border-radius: 999px; padding: 1px 8px;
        }

        .resume-art {
            width: 130px;
            flex-shrink: 0;
            background: rgb(var(--c-emerald-50));
            border-right: 1px solid rgb(var(--c-emerald-100));
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .resume-art-badge {
            width: 34px; height: 34px;
            border-radius: 10px;
            background: rgb(var(--c-emerald-500));
            color: #ffffff;
            display: flex; align-items: center; justify-content: center;
        }

        .resume-bars { display: flex; align-items: flex-end; gap: 3px; height: 26px; }
        .resume-bars span { width: 4px; border-radius: 2px; background: rgb(var(--c-emerald-400)); }

        .resume-body { flex: 1; min-width: 0; padding: 20px 24px; display: flex; align-items: center; gap: 20px; }
        .resume-copy { flex: 1; min-width: 0; }
        .resume-title { font-size: 16px; font-weight: 800; color: rgb(var(--c-gray-900)); margin-bottom: 2px; }
        .resume-eyebrow { font-size: 10px; font-weight: 700; letter-spacing: 0.6px; text-transform: uppercase; color: var(--text-secondary); margin-bottom: 6px; }
        .resume-context { font-size: 13.5px; font-weight: 600; color: rgb(var(--c-gray-700)); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        .btn-primary {
            background: #2563EB;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            padding: 10px 18px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
            transition: background-color 0.15s;
        }
        .btn-primary:hover { background: #1D4ED8; }

        /* Latest class band */
        .latest-block { border: 1px solid var(--border-color); border-radius: 14px; overflow: hidden; margin-bottom: 32px; border-bottom: 3px solid rgb(var(--c-amber-500)); }

        .latest-head {
            background: rgb(var(--c-amber-100));
            padding: 12px 20px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            color: rgb(var(--c-amber-800));
        }
        .latest-head span { color: rgb(var(--c-amber-700)); font-weight: 600; }

        .latest-body { background: rgb(var(--c-white)); padding: 18px 20px; display: flex; align-items: center; gap: 18px; }

        .date-chip {
            width: 58px; height: 58px;
            flex-shrink: 0;
            border: 1px solid var(--border-color);
            border-radius: 10px;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            background: rgb(var(--c-white));
        }
        .date-chip-month { font-size: 10px; font-weight: 700; text-transform: uppercase; color: rgb(var(--c-amber-500)); letter-spacing: 0.5px; }
        .date-chip-day { font-size: 20px; font-weight: 800; color: rgb(var(--c-gray-900)); line-height: 1.1; }

        .latest-title { font-size: 17px; font-weight: 700; color: rgb(var(--c-gray-900)); }
        .latest-meta { font-size: 12.5px; color: rgb(var(--c-amber-500)); font-weight: 600; margin-top: 2px; }

        .btn-solid-dark {
            background: #312E81;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            padding: 11px 20px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex; align-items: center; gap: 8px;
            white-space: nowrap;
        }
        .btn-solid-dark:hover { background: #3730A3; }

        /* Upcoming class band: the latest-class band in information blue */
        .upcoming-block { border-bottom-color: rgb(var(--c-blue-600)); }
        .upcoming-block .latest-head { background: rgb(var(--c-blue-100)); color: rgb(var(--c-blue-900)); }
        .upcoming-block .latest-head span { color: rgb(var(--c-blue-700)); }
        .upcoming-block .date-chip-month { color: rgb(var(--c-blue-600)); }
        .upcoming-block .latest-meta { color: rgb(var(--c-blue-600)); }
        .upcoming-details-btn { background: rgb(var(--c-white)); color: var(--primary-blue); border: 1px solid rgb(var(--c-blue-200)); }
        .upcoming-details-btn:hover { background: rgb(var(--c-blue-50)); }

        /* Module carousel */
        .module-tab {
            display: inline-block;
            background: rgb(var(--c-amber-100));
            color: rgb(var(--c-amber-800));
            border: 1px solid var(--border-color);
            border-bottom: none;
            border-radius: 10px 10px 0 0;
            padding: 10px 20px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .module-panel { border: 1px solid var(--border-color); border-radius: 0 14px 14px 14px; overflow: hidden; background: rgb(var(--c-white)); }

        .module-panel-head {
            background: rgb(var(--c-gray-50));
            border-bottom: 1px solid var(--border-color);
            padding: 16px 20px;
            display: flex; align-items: center; gap: 14px;
        }

        .carousel-btn {
            width: 32px; height: 32px;
            flex-shrink: 0;
            border-radius: 9999px;
            border: none;
            background: rgb(var(--s-gray-600));
            color: #ffffff;
            display: flex; align-items: center; justify-content: center;
            cursor: pointer;
            transition: background-color 0.15s;
        }
        .carousel-btn:hover:not(:disabled) { background: rgb(var(--s-gray-900)); }
        .carousel-btn:disabled { background: rgb(var(--c-gray-200)); color: rgb(var(--c-gray-400)); cursor: default; }

        .module-panel-title { flex: 1; min-width: 0; text-align: center; }
        .module-panel-course { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: var(--text-secondary); }
        .module-panel-name { font-size: 17px; font-weight: 700; color: rgb(var(--c-gray-900)); margin-top: 2px; }

        .module-panel-body { background: rgb(var(--c-gray-50)); padding: 24px; }

        .stat-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; max-width: 620px; margin: 0 auto; }

        .stat-tile {
            background: rgb(var(--c-white));
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 16px;
            display: flex; align-items: center; gap: 14px;
        }

        .stat-icon { width: 42px; height: 42px; border-radius: 9999px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; }
        .stat-value { font-size: 19px; font-weight: 700; color: rgb(var(--c-gray-900)); line-height: 1.1; }
        .stat-label { font-size: 12px; color: var(--text-secondary); margin-top: 2px; }

        .module-progress { max-width: 620px; margin: 20px auto 0; }
        .progress-track { height: 8px; border-radius: 4px; background: rgb(var(--c-indigo-100)); overflow: hidden; }
        .progress-value { height: 100%; border-radius: 4px; background: #2563EB; }
        .progress-caption { display: flex; justify-content: space-between; font-size: 12px; color: var(--text-secondary); margin-top: 8px; }

        .module-panel-foot { background: rgb(var(--c-white)); border-top: 1px solid var(--border-color); padding: 14px; text-align: center; }
        .module-panel-foot a { color: var(--primary-blue); font-size: 13px; font-weight: 600; text-decoration: none; }
        .module-panel-foot a:hover { text-decoration: underline; }

        /* Right rail */
        .side-heading { font-size: 17px; font-weight: 700; color: rgb(var(--c-gray-900)); margin: 0 0 2px; }
        .side-sub { font-size: 12.5px; color: var(--text-secondary); margin: 0 0 14px; }


        .pill-live {
            display: inline-flex; align-items: center; gap: 5px;
            font-size: 11px; font-weight: 700;
            padding: 2px 8px; border-radius: 9999px;
            color: rgb(var(--c-red-700)); background: rgb(var(--c-red-100)); border: 1px solid rgb(var(--c-red-300));
        }

        .side-list { display: flex; flex-direction: column; gap: 10px; margin-bottom: 28px; }

        .side-row {
            display: block;
            text-decoration: none;
            background: rgb(var(--c-white));
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 14px 16px;
            transition: border-color 0.15s, box-shadow 0.15s;
        }
        .side-row:hover { border-color: rgb(var(--c-indigo-200)); box-shadow: 0 2px 6px rgba(16, 24, 40, 0.06); }

        .side-row-title { font-size: 13.5px; font-weight: 700; color: rgb(var(--c-gray-900)); }
        .side-row-done {
            display: inline-block; margin-left: 6px; padding: 1px 7px; border-radius: 9999px;
            background: rgb(var(--c-emerald-50)); border: 1px solid rgb(var(--c-emerald-200)); color: rgb(var(--c-emerald-700));
            font-size: 9.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em;
            vertical-align: middle;
        }
        .side-row-meta { font-size: 11.5px; color: var(--text-secondary); margin-top: 3px; }

        .side-empty { font-size: 13px; color: var(--text-secondary); background: rgb(var(--c-white)); border: 1px dashed var(--border-color); border-radius: 12px; padding: 16px; }

        .mini-track { height: 6px; border-radius: 3px; background: rgb(var(--c-indigo-50)); margin-top: 10px; overflow: hidden; }
        .mini-value { height: 100%; border-radius: 3px; background: rgb(var(--c-indigo-500)); }

        @media (max-width: 1180px) {
            .home-wrap { flex-direction: column; overflow-y: auto; }
            .home-main, .home-side { overflow: visible; }
            .home-side { width: auto; border-left: none; border-top: 1px solid var(--border-color); }
        }

        @media (max-width: 720px) {
            .home-main { padding: 24px 20px 40px; }
            .home-header { flex-direction: column; }
            .class-picker-menu { right: auto; left: 0; }
            .resume-body { flex-direction: column; align-items: flex-start; }
            .latest-body { flex-wrap: wrap; }
            .stat-grid { grid-template-columns: minmax(0, 1fr); }
        }
    </style>

    <div class="home-main">
        <div class="home-header">
            <div>
                <h1 class="home-greeting"><strong>Welcome Back</strong> {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }}</h1>
                <p class="home-subgreeting">
                    {{ now()->format('l, j F Y') }}
                    @if($this->currentClassroom) · {{ $this->currentClassroom->title }} @endif
                </p>
            </div>

            {{-- Only worth a picker once there is more than one class to switch between. --}}
            @if($this->classrooms->count() > 1)
                <div class="class-picker" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                    <button type="button" class="class-picker-btn" @click="open = !open">
                        <svg width="16" height="16" fill="none" stroke-width="2" viewBox="0 0 24 24" style="stroke: rgb(var(--c-gray-500));">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422A12.083 12.083 0 0112 20.055a12.083 12.083 0 01-6.16-9.477L12 14z" />
                        </svg>
                        <span class="class-picker-value">{{ $this->currentClassroom?->title ?? 'All classes' }}</span>
                        <svg width="14" height="14" fill="none" stroke-width="2" viewBox="0 0 24 24"
                             :style="open ? 'transform: rotate(180deg);' : ''" style="stroke: rgb(var(--c-gray-500)); transition: transform 0.2s;">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>

                    <div class="class-picker-menu" x-show="open" x-cloak x-transition.opacity.duration.100ms>
                        <button type="button" class="class-picker-option {{ $classroomId === null ? 'selected' : '' }}"
                                wire:click="selectClassroom(null)" @click="open = false">
                            All classes
                            <span class="class-picker-hint">{{ $this->classrooms->count() }} classes</span>
                        </button>

                        @foreach($this->classrooms as $classroom)
                            <button type="button" class="class-picker-option {{ $classroomId === $classroom->id ? 'selected' : '' }}"
                                    wire:click="selectClassroom({{ $classroom->id }})" @click="open = false">
                                {{ $classroom->title }}
                                @if($classroom->isAdministeredBy(auth()->user()))
                                    <span class="class-picker-hint">You teach</span>
                                @else
                                    <span class="class-picker-hint">{{ $this->classroomPercents->get($classroom->id, 0) }}% complete</span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        {{-- Pick up where you left off: one card per class when looking at every class. --}}
        <div class="resume-stack">
        @foreach($this->resumeCards as $resumeCard)
            @php $nextLesson = $resumeCard['lesson']; @endphp
            <div class="home-card resume-card">
                <div class="resume-art">
                    <div class="resume-art-badge">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                        </svg>
                    </div>
                    <div class="resume-bars">
                        @foreach([10, 18, 26, 14, 22, 12, 20] as $height)
                            <span style="height: {{ $height }}px;"></span>
                        @endforeach
                    </div>
                </div>

                <div class="resume-body">
                    <div class="resume-copy">
                        @if($nextLesson)
                            <div class="resume-title">
                                {{ $nextLesson->isCompletedFor(auth()->user()) ? 'Revisit your last lesson' : 'Pick up where you left off' }}
                                @if($resumeCard['label'])
                                    <span class="resume-class">{{ $resumeCard['label'] }}</span>
                                @endif
                            </div>
                            <div class="resume-eyebrow">{{ $this->lessonKind($nextLesson) }} · {{ $nextLesson->module?->course?->title }}</div>
                            <div class="resume-context">"{{ $nextLesson->label ?? 'Untitled lesson' }}"</div>
                        @elseif($this->currentClassroom)
                            <div class="resume-title">No lessons in this class yet</div>
                            <div class="resume-eyebrow">{{ $this->currentClassroom->title }}</div>
                            <div class="resume-context">Switch to another class, or wait for the teacher to publish content.</div>
                        @else
                            <div class="resume-title">Nothing to study yet</div>
                            <div class="resume-eyebrow">Get started</div>
                            <div class="resume-context">Join a class or create a course to fill your dashboard.</div>
                        @endif
                    </div>

                    @if($nextLesson)
                        <a href="{{ route('content.show', $nextLesson->id) }}" wire:navigate class="btn-primary">
                            {{ $nextLesson->isCompletedFor(auth()->user()) ? 'Review' : 'Continue' }}
                            <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </a>
                    @elseif($this->currentClassroom)
                        <button type="button" wire:click="selectClassroom(null)" class="btn-primary">
                            Show all classes
                            <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </button>
                    @else
                        <a href="{{ route('classes.index') }}" wire:navigate class="btn-primary">
                            Browse classes
                            <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </a>
                    @endif
                </div>
            </div>
        @endforeach
        </div>

        {{-- Your latest class: the most recent live class that has ended --}}
        @if($latestClass = $this->latestPastClass)
            @php $latestLesson = $latestClass->moduleContent(); @endphp
            <div class="latest-block">
                <div class="latest-head">
                    Your latest class : <span>{{ $latestClass->course()?->title }}@if($latestLesson?->module) — {{ $latestLesson->module->title }}@endif</span>
                </div>
                <div class="latest-body">
                    <div class="date-chip">
                        <div class="date-chip-month">{{ $latestClass->starts_at->format('M') }}</div>
                        <div class="date-chip-day">{{ $latestClass->starts_at->format('j') }}</div>
                    </div>

                    <div style="flex: 1; min-width: 0;">
                        <div class="latest-title">{{ $latestClass->calendarTitle() }}</div>
                        <div class="latest-meta">
                            {{ $latestClass->starts_at->format('D, j M · H:i') }} – {{ $latestClass->endsAt()->format('H:i') }}
                            · Ended {{ $latestClass->endsAt()->diffForHumans() }}
                        </div>
                    </div>

                    @if($latestLesson)
                        <a href="{{ route('content.show', $latestLesson->id) }}" wire:navigate class="btn-solid-dark">
                            Open
                            <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </a>
                    @endif
                </div>
            </div>
        @endif

        {{-- Upcoming class: the one in progress, or else the next one scheduled --}}
        @if($upcomingClass = $this->upcomingClasses->first())
            @php
                $upcomingLesson = $upcomingClass->moduleContent();
                $upcomingLive = $upcomingClass->status() === 'live';
            @endphp
            <div class="latest-block upcoming-block">
                <div class="latest-head">
                    Upcoming class : <span>{{ $upcomingClass->course()?->title }}@if($upcomingLesson?->module) — {{ $upcomingLesson->module->title }}@endif</span>
                </div>
                <div class="latest-body">
                    <div class="date-chip">
                        <div class="date-chip-month">{{ $upcomingClass->starts_at->format('M') }}</div>
                        <div class="date-chip-day">{{ $upcomingClass->starts_at->format('j') }}</div>
                    </div>

                    <div style="flex: 1; min-width: 0;">
                        <div class="latest-title">
                            {{ $upcomingClass->calendarTitle() }}
                            @if($upcomingLive)
                                <span class="pill-live" style="margin-left: 6px; vertical-align: middle;"><span style="width: 7px; height: 7px; border-radius: 9999px; background: #DC2626;"></span> Live now</span>
                            @endif
                        </div>
                        <div class="latest-meta">
                            {{ $upcomingClass->starts_at->format('D, j M · H:i') }} – {{ $upcomingClass->endsAt()->format('H:i') }}
                            · {{ $upcomingLive ? 'Started ' . $upcomingClass->starts_at->diffForHumans() : 'Starts ' . $upcomingClass->starts_at->diffForHumans() }}
                        </div>
                    </div>

                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        @if($upcomingClass->canJoin())
                            <a href="{{ $upcomingClass->join_link }}" target="_blank" rel="noopener" class="btn-primary">
                                Join
                                <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                </svg>
                            </a>
                        @endif
                        @if($upcomingLesson)
                            <a href="{{ route('content.show', $upcomingLesson->id) }}" wire:navigate class="btn-primary upcoming-details-btn">Details</a>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        {{-- Your module --}}
        @if($this->currentModule)
            @php
                $module = $this->currentModule;
                $stats = $this->moduleStats;
                $progress = $this->moduleProgress($module);
            @endphp
            <div>
                <div class="module-tab">Your module</div>
                <div class="module-panel">
                    <div class="module-panel-head">
                        <button type="button" wire:click="previousModule" class="carousel-btn" @disabled($moduleCursor <= 0) title="Previous module">
                            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                            </svg>
                        </button>

                        <div class="module-panel-title">
                            <div class="module-panel-course">{{ $module->course?->title }}</div>
                            <div class="module-panel-name">{{ $module->title }}</div>
                        </div>

                        <button type="button" wire:click="nextModule" class="carousel-btn" @disabled($moduleCursor >= $this->modules->count() - 1) title="Next module">
                            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                            </svg>
                        </button>
                    </div>

                    <div class="module-panel-body">
                        <div class="stat-grid">
                            <div class="stat-tile">
                                <div class="stat-icon" style="background: rgb(var(--c-blue-100)); color: rgb(var(--c-blue-600));">
                                    <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z" />
                                    </svg>
                                </div>
                                <div>
                                    <div class="stat-value">{{ $stats['lessons'][0] }}/{{ $stats['lessons'][1] }}</div>
                                    <div class="stat-label">Lessons completed</div>
                                </div>
                            </div>

                            <div class="stat-tile">
                                <div class="stat-icon" style="background: rgb(var(--c-amber-100)); color: rgb(var(--c-amber-600));">
                                    <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    </svg>
                                </div>
                                <div>
                                    <div class="stat-value">{{ $stats['exercises'][0] }}/{{ $stats['exercises'][1] }}</div>
                                    <div class="stat-label">Exercises submitted</div>
                                </div>
                            </div>

                            <div class="stat-tile">
                                <div class="stat-icon" style="background: rgb(var(--c-violet-100)); color: rgb(var(--c-violet-600));">
                                    <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                    </svg>
                                </div>
                                <div>
                                    <div class="stat-value">{{ $stats['liveClasses'][0] }}/{{ $stats['liveClasses'][1] }}</div>
                                    <div class="stat-label">Live classes ahead</div>
                                </div>
                            </div>

                            <div class="stat-tile">
                                <div class="stat-icon" style="background: rgb(var(--c-red-100)); color: rgb(var(--c-red-600));">
                                    <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z" />
                                    </svg>
                                </div>
                                <div>
                                    <div class="stat-value">{{ $stats['score'] ?? '—' }}</div>
                                    <div class="stat-label">Latest score</div>
                                </div>
                            </div>
                        </div>

                        <div class="module-progress">
                            <div class="progress-track">
                                <div class="progress-value" style="width: {{ $progress['percent'] }}%;"></div>
                            </div>
                            <div class="progress-caption">
                                <span>{{ $progress['percent'] }}% of this module done</span>
                                <span>Module {{ $moduleCursor + 1 }} of {{ $this->modules->count() }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="module-panel-foot">
                        <a href="{{ $module->url() }}" wire:navigate>
                            Open module →
                        </a>
                    </div>
                </div>
            </div>
        @endif
    </div>

    <aside class="home-side">
        {{-- Later this week --}}
        @if($this->upcomingClasses->count() > 1)
            <h2 class="side-heading">Coming up</h2>
            <p class="side-sub">The rest of your scheduled live classes</p>
            <div class="side-list">
                @foreach($this->upcomingClasses->skip(1) as $class)
                    @php $lessonId = $class->moduleContent()?->id; @endphp
                    <a class="side-row" @if($lessonId) href="{{ route('content.show', $lessonId) }}" wire:navigate @else href="#" onclick="return false;" @endif>
                        <div class="side-row-title">{{ $class->calendarTitle() }}</div>
                        <div class="side-row-meta">{{ $class->starts_at->format('D, j M · H:i') }} · {{ $class->course()?->title }}</div>
                    </a>
                @endforeach
            </div>
        @endif

        {{-- Course progress --}}
        <h2 class="side-heading">Your courses</h2>
        <p class="side-sub">Keep track of how far you have come</p>

        @if($this->courseProgress->isEmpty())
            <div class="side-empty">
                @if($this->currentClassroom)
                    {{ $this->currentClassroom->title }} has no courses yet.
                    <button type="button" wire:click="selectClassroom(null)" style="background: none; border: none; padding: 0; color: var(--primary-blue); font-weight: 600; cursor: pointer;">Show all classes →</button>
                @else
                    You are not in any course yet.
                    <a href="{{ route('classes.index') }}" wire:navigate style="color: var(--primary-blue); font-weight: 600; text-decoration: none;">Discover classes →</a>
                @endif
            </div>
        @else
            <div class="side-list">
                @foreach($this->courseProgress as $row)
                    <a class="side-row" href="{{ $row['course']->url() }}" wire:navigate style="display: flex; gap: 12px; align-items: flex-start;">
                        <x-course-thumb :course="$row['course']" :width="56" style="margin-top: 2px;" />
                        <div style="flex: 1; min-width: 0;">
                        <div class="side-row-title">
                            {{ $row['course']->title }}
                            @if($row['signedOff'])
                                <span class="side-row-done" title="Your class manager marked this course completed">Completed</span>
                            @endif
                        </div>
                        <div class="side-row-meta">
                            {{ $row['course']->modules_count }} {{ \Illuminate\Support\Str::plural('module', $row['course']->modules_count) }}
                            · {{ $row['done'] }}/{{ $row['total'] }} lessons done
                        </div>
                        <div class="mini-track">
                            <div class="mini-value" style="width: {{ $row['percent'] }}%;"></div>
                        </div>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </aside>
</div>
