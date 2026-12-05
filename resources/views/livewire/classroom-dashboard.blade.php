<?php

use App\Models\Classroom;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Module;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    use \Livewire\WithFileUploads;

    #[Url(as: 'class')]
    public ?int $classroomId = null;

    public $selectedCourseId = null;
    public $selectedModuleId = null;
    
    public $showCreateCourseModal = false;
    public $newCourseTitle = '';

    /** Web addresses typed in the create/edit dialogs; empty makes them from the title. */
    public string $newCourseSlug = '';
    public string $editCourseSlug = '';
    public string $newModuleSlug = '';
    public string $editModuleSlug = '';

    /** Thumbnail picked in the New course dialog. */
    public $newCourseThumbnail = null;

    /** Thumbnail picked in the Edit course dialog, and "remove the saved one". */
    public $editCourseThumbnail = null;
    public bool $removeCourseThumbnail = false;

    public $showEditCourseModal = false;
    public $editCourseTitle = '';

    public $showCreateModuleModal = false;
    public $newModuleTitle = '';

    public $showEditModuleModal = false;
    public $editModuleId = null;
    public $editModuleTitle = '';

    public $showContentDateModal = false;
    public $dateContentId = null;
    public $contentStudyDate = '';

    /**
     * Opened at /browse, /course/{slug} or /course/{slug}/module/{slug}. Old links with
     * ids move permanently to the slug address. Someone who isn't in the course (or
     * isn't signed in) gets its public page at the same address, if it is listed.
     */
    public function mount($courseSlug = null, $moduleSlug = null)
    {
        [$courseId, $moduleId] = $this->resolveLink($courseSlug, $moduleSlug);

        $this->selectedCourseId = $courseId;
        $this->selectedModuleId = $moduleId;

        // A class from someone else's account, or one left behind, must not filter anything.
        if ($this->classroomId && ! $this->classrooms->contains('id', $this->classroomId)) {
            $this->classroomId = null;
        }

        // Never land on a course outside the user's classes.
        $course = $this->selectedCourseId
            ? Course::visibleTo(auth()->user())->with('classrooms')->find($this->selectedCourseId)
            : null;

        if ($this->selectedCourseId && ! $course) {
            $this->selectedCourseId = null;
            $this->selectedModuleId = null;
        }

        // A course opened directly takes the class it is taught in, so its siblings fill the list.
        if ($course) {
            $courseClassIds = $course->classrooms->pluck('id')->intersect($this->classrooms->pluck('id'));

            if (! $courseClassIds->contains($this->classroomId)) {
                $this->classroomId = $courseClassIds->first();
            }
        }

        // No class or course in the link: reopen the class they last had open, if still theirs.
        if (! $this->classroomId && ! $course) {
            $lastId = auth()->user()->last_classroom_id;
            if ($lastId && $this->classrooms->contains('id', $lastId)) {
                $this->classroomId = (int) $lastId;
            }
        }

        // Someone in just one class never has to choose it.
        if (! $this->classroomId && ! $course && $this->classrooms->count() === 1) {
            $this->classroomId = $this->classrooms->first()->id;
        }

        // Opening a class here makes it the one to come back to.
        if ($this->classroomId) {
            auth()->user()->rememberClassroom($this->classroomId);
        }

        if (! $this->selectedCourseId && ! $this->needsClassPick) {
            $firstCourse = $this->courses->first();

            if ($firstCourse) {
                $this->selectedCourseId = $firstCourse->id;

                // If a course was automatically selected, try to select its first module
                if (!$this->selectedModuleId) {
                    $firstModule = Module::where('course_id', $this->selectedCourseId)->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->first();
                    if ($firstModule) {
                        $this->selectedModuleId = $firstModule->id;
                    }
                }
            }
        }
    }

    /** Classes the user teaches or attends, the ones worth switching between. */
    #[Computed]
    public function classrooms()
    {
        return Classroom::query()
            ->where(fn ($q) => $q->where('admin_id', auth()->id())
                ->orWhereHas('users', fn ($u) => $u->where('users.id', auth()->id())))
            ->withCount('courses')
            ->orderBy('title')
            ->get();
    }

    #[Computed]
    public function currentClassroom()
    {
        return $this->classroomId ? $this->classrooms->firstWhere('id', $this->classroomId) : null;
    }

    /** Someone in several classes picks one before any course is shown. */
    #[Computed]
    public function needsClassPick(): bool
    {
        return ! $this->classroomId && ! $this->selectedCourseId && $this->classrooms->count() > 1;
    }

    /** Courses the user can see that sit in none of their classes, e.g. ones they created on their own. */
    private function ownCoursesQuery()
    {
        $classroomIds = $this->classrooms->pluck('id');

        return Course::visibleTo(auth()->user())
            ->whereDoesntHave('classrooms', fn ($q) => $q->whereIn('classrooms.id', $classroomIds));
    }

    #[Computed]
    public function firstOwnCourse()
    {
        return $this->ownCoursesQuery()->orderBy('title')->first();
    }

    /** @return array{0: ?int, 1: ?int} the course and module ids the link names */
    private function resolveLink($courseSlug, $moduleSlug): array
    {
        if ($courseSlug === null) {
            return [null, null];
        }

        $course = Course::where('slug', $courseSlug)->first();
        $module = $course && $moduleSlug !== null
            ? Module::where('course_id', $course->id)->where('slug', $moduleSlug)->first()
            : null;

        // A link from before: an id (from before addresses used slugs) or a slug that has
        // since changed. Send it on, for good, to the current address.
        $oldCourse = $course ? null : (ctype_digit((string) $courseSlug) ? Course::find($courseSlug) : null)
            ?? Course::findByOldSlug((string) $courseSlug);
        $owner = $course ?? $oldCourse;
        $oldModule = null;

        if ($moduleSlug !== null && ! $module && $owner) {
            $oldModule = Module::where('course_id', $owner->id)->where('slug', $moduleSlug)->first()
                ?? (ctype_digit((string) $moduleSlug) ? Module::where('course_id', $owner->id)->find($moduleSlug) : null)
                ?? Module::findByOldSlug((string) $moduleSlug, $owner->id);
        }

        if ($oldCourse || $oldModule) {
            // Only for someone who may see the course, so stepping through ids can't
            // uncover the addresses of courses that aren't public.
            abort_unless(
                $owner->isListed() || (auth()->check() && Course::visibleTo(auth()->user())->whereKey($owner->id)->exists()),
                404
            );

            $target = $oldModule ? $oldModule->url() : ($course ?? $oldCourse)->url();
            $query = request()->getQueryString();

            // Built directly: inside a component, redirect() would record a Livewire redirect.
            abort(new \Illuminate\Http\RedirectResponse($target . ($query ? '?' . $query : ''), 301));
        }

        abort_unless($course, 404);

        $user = auth()->user();
        $isIn = $user && Course::visibleTo($user)->whereKey($course->id)->exists();

        if (! $isIn) {
            // Someone outside the course sees what it offers, at the same address.
            if ($moduleSlug === null && $course->isListed()) {
                abort(\App\Support\PublicCoursePage::response($course));
            }

            if (! $user) {
                session()->put('url.intended', request()->fullUrl());
                abort(new \Illuminate\Http\RedirectResponse(route('login')));
            }

            // Signed in but not in it (e.g. not promoted yet): open what they can see instead.
            return [null, null];
        }

        return [$course->id, $module?->id];
    }

    public function selectModule($moduleId)
    {
        $this->selectedModuleId = $moduleId;
    }

    #[Computed]
    public function canManageCourse()
    {
        return (bool) $this->currentCourse?->isManagedBy(auth()->user());
    }

    /** Structural edits (modules, contents, ordering) belong to the course owner. */
    private function authorizeManage()
    {
        abort_unless($this->canManageCourse, 403, 'Only the course owner can change this course.');
    }

    /** New course/module web addresses follow their title until someone types their own. */
    public function updatingNewCourseTitle($value)
    {
        $this->newCourseSlug = $this->followTitle($this->newCourseSlug, $this->newCourseTitle, $value);
    }

    public function updatingNewModuleTitle($value)
    {
        $this->newModuleSlug = $this->followTitle($this->newModuleSlug, $this->newModuleTitle, $value);
    }

    private function followTitle(string $slug, $oldTitle, $newTitle): string
    {
        return $slug === '' || $slug === \App\Support\Slug::normalize($oldTitle)
            ? \App\Support\Slug::normalize($newTitle)
            : $slug;
    }

    public function createCourse()
    {
        $this->newCourseSlug = \App\Support\Slug::normalize($this->newCourseSlug);

        // Still the one made from the title: number it if taken rather than fail.
        if ($this->newCourseSlug === \App\Support\Slug::normalize($this->newCourseTitle)) {
            $this->newCourseSlug = Course::uniqueSlug((string) $this->newCourseTitle);
        }

        $this->validate([
            'newCourseTitle' => 'required|string|max:255',
            'newCourseSlug' => \App\Support\Slug::rules('courses'),
            'newCourseThumbnail' => Course::THUMBNAIL_RULES,
        ], \App\Support\Slug::messages('newCourseSlug') + ['newCourseThumbnail.image' => 'The thumbnail must be an image.', 'newCourseThumbnail.max' => 'The thumbnail must be 4 MB or smaller.']);

        $course = Course::create([
            'title' => $this->newCourseTitle,
            'slug' => $this->newCourseSlug ?: Course::uniqueSlug($this->newCourseTitle),
            'created_by' => auth()->id(),
        ]);

        if ($this->newCourseThumbnail) {
            $course->replaceThumbnail($this->newCourseThumbnail);
        }

        return redirect()->to($course->url());
    }

    public function editCourse()
    {
        $this->authorizeManage();

        $this->resetValidation(['editCourseTitle', 'editCourseSlug']);
        $this->editCourseTitle = $this->currentCourse->title;
        $this->editCourseSlug = $this->currentCourse->slug;
        $this->reset(['editCourseThumbnail', 'removeCourseThumbnail']);
        $this->showEditCourseModal = true;
    }

    public function updateCourse()
    {
        $this->authorizeManage();

        $course = $this->currentCourse;
        $this->editCourseSlug = \App\Support\Slug::normalize($this->editCourseSlug);

        $this->validate([
            'editCourseTitle' => 'required|string|max:255',
            'editCourseSlug' => \App\Support\Slug::rules('courses', $course->id),
            'editCourseThumbnail' => Course::THUMBNAIL_RULES,
        ], \App\Support\Slug::messages('editCourseSlug') + ['editCourseThumbnail.image' => 'The thumbnail must be an image.', 'editCourseThumbnail.max' => 'The thumbnail must be 4 MB or smaller.']);

        $course->update([
            'title' => $this->editCourseTitle,
            'slug' => $this->editCourseSlug ?: Course::uniqueSlug($this->editCourseTitle, $course->id),
        ]);

        if ($this->editCourseThumbnail) {
            $course->replaceThumbnail($this->editCourseThumbnail);
        } elseif ($this->removeCourseThumbnail) {
            $course->removeThumbnail();
        }

        $this->reset('showEditCourseModal', 'editCourseTitle', 'editCourseSlug', 'editCourseThumbnail', 'removeCourseThumbnail');
        unset($this->courses, $this->currentCourse);

        // Move to the new address (the old one would redirect here anyway).
        if ($course->wasChanged('slug')) {
            $module = $this->selectedModuleId ? Module::find($this->selectedModuleId) : null;

            return redirect()->to($module ? $module->url(['class' => $this->classroomId]) : $course->url(['class' => $this->classroomId]));
        }
    }

    public function createModule()
    {
        $this->authorizeManage();

        if (!$this->selectedCourseId) {
            return;
        }

        $this->newModuleSlug = \App\Support\Slug::normalize($this->newModuleSlug);

        if ($this->newModuleSlug === \App\Support\Slug::normalize($this->newModuleTitle)) {
            $this->newModuleSlug = Module::uniqueSlugFor($this->selectedCourseId, (string) $this->newModuleTitle);
        }

        $this->validate([
            'newModuleTitle' => 'required|string|max:255',
            'newModuleSlug' => \App\Support\Slug::rules('modules', null, ['course_id' => $this->selectedCourseId]),
        ], \App\Support\Slug::messages('newModuleSlug'));

        $maxOrder = Module::where('course_id', $this->selectedCourseId)->max('sort_order') ?? 0;

        $module = Module::create([
            'course_id' => $this->selectedCourseId,
            'title' => $this->newModuleTitle,
            'slug' => $this->newModuleSlug ?: Module::uniqueSlugFor($this->selectedCourseId, $this->newModuleTitle),
            'sort_order' => $maxOrder + 1,
        ]);

        return redirect()->to($module->url());
    }

    public function editModule($moduleId)
    {
        $this->authorizeManage();

        $module = Module::where('course_id', $this->selectedCourseId)->find($moduleId);
        if (!$module) {
            return;
        }

        $this->resetValidation(['editModuleTitle', 'editModuleSlug']);
        $this->editModuleId = $module->id;
        $this->editModuleTitle = $module->title;
        $this->editModuleSlug = $module->slug;
        $this->showEditModuleModal = true;
    }

    public function updateModule()
    {
        $this->authorizeManage();

        $module = Module::where('course_id', $this->selectedCourseId)->find($this->editModuleId);
        if (!$module) {
            return;
        }

        $this->editModuleSlug = \App\Support\Slug::normalize($this->editModuleSlug);

        $this->validate([
            'editModuleTitle' => 'required|string|max:255',
            'editModuleSlug' => \App\Support\Slug::rules('modules', $module->id, ['course_id' => $module->course_id]),
        ], \App\Support\Slug::messages('editModuleSlug'));

        $module->update([
            'title' => $this->editModuleTitle,
            'slug' => $this->editModuleSlug ?: Module::uniqueSlugFor($module->course_id, $this->editModuleTitle, $module->id),
        ]);

        $this->reset('showEditModuleModal', 'editModuleId', 'editModuleTitle', 'editModuleSlug');
        unset($this->modules, $this->currentModule);

        // The open module moved address: go there (the old one would redirect anyway).
        if ($module->wasChanged('slug') && (int) $this->selectedModuleId === (int) $module->id) {
            return redirect()->to($module->url(['class' => $this->classroomId]));
        }
    }

    /** Opens the small planner used to say when a content should be started. */
    public function editContentDate($contentId)
    {
        $this->authorizeManage();

        $moduleContent = $this->ownedModuleContent($contentId);
        if (!$moduleContent) {
            return;
        }

        $this->resetValidation('contentStudyDate');
        $this->dateContentId = $moduleContent->id;
        $this->contentStudyDate = $moduleContent->study_at?->format('Y-m-d') ?? '';
        $this->showContentDateModal = true;
    }

    public function updateContentDate()
    {
        $this->authorizeManage();

        $this->validate([
            'contentStudyDate' => 'nullable|date',
        ]);

        $moduleContent = $this->ownedModuleContent($this->dateContentId);
        if (!$moduleContent) {
            return;
        }

        $moduleContent->update(['study_at' => $this->contentStudyDate ?: null]);

        $this->reset('showContentDateModal', 'dateContentId', 'contentStudyDate');
        unset($this->contents);
    }

    public function clearContentDate()
    {
        $this->contentStudyDate = '';
        $this->updateContentDate();
    }

    /** Content rows are only editable through the course they belong to. */
    private function ownedModuleContent($contentId)
    {
        return \App\Models\ModuleContent::whereHas(
            'module',
            fn ($query) => $query->where('course_id', $this->selectedCourseId)
        )->find($contentId);
    }

    /** Completion is per person, so ticking a lesson off only affects the current user. */
    public function toggleComplete($contentId)
    {
        $moduleContent = \App\Models\ModuleContent::find($contentId);

        if ($moduleContent) {
            $moduleContent->toggleCompletedFor(auth()->user());
            unset($this->contents, $this->modules);
        }
    }

    public function deleteContent($contentId)
    {
        $this->authorizeManage();

        $moduleContent = \App\Models\ModuleContent::find($contentId);
        if ($moduleContent) {
            foreach ($moduleContent->contents as $content) {
                $contentable = $content->contentable;
                if ($contentable) {
                    $contentable->delete();
                }
                $content->delete();
            }
            $moduleContent->delete();
        }

        unset($this->contents, $this->modules);
    }

    public function addContent($type = 'note')
    {
        $this->authorizeManage();

        if (!$this->selectedModuleId) {
            return;
        }

        $maxOrder = \App\Models\ModuleContent::where('module_id', $this->selectedModuleId)->max('sort_order') ?? 0;

        $moduleContent = \App\Models\ModuleContent::create([
            'module_id' => $this->selectedModuleId,
            'sort_order' => $maxOrder + 1,
        ]);

        return redirect()->route('content.create', ['moduleContentId' => $moduleContent->id, 'type' => $type]);
    }

    public function deleteModule($moduleId)
    {
        $this->authorizeManage();

        $module = Module::find($moduleId);
        if ($module) {
            foreach ($module->moduleContents as $mc) {
                $this->deleteContent($mc->id);
            }
            $module->delete();
        }
        
        return redirect()->to(Course::findOrFail($this->selectedCourseId)->url());
    }

    public function deleteCourse($courseId)
    {
        $course = Course::managedBy(auth()->user())->find($courseId);
        if ($course) {
            foreach ($course->modules as $mod) {
                $this->deleteModule($mod->id);
            }
            $course->delete();
        }
        
        return redirect()->route('browse');
    }

    public function moveModuleUp($moduleId)
    {
        $this->authorizeManage();

        $modules = Module::where('course_id', $this->selectedCourseId)->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();
        foreach ($modules as $i => $m) {
            $m->update(['sort_order' => $i]);
        }
        $modules = Module::where('course_id', $this->selectedCourseId)->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();
        $index = $modules->search(fn($m) => $m->id == $moduleId);

        if ($index !== false && $index > 0) {
            $current = $modules[$index];
            $previous = $modules[$index - 1];

            $current->update(['sort_order' => $index - 1]);
            $previous->update(['sort_order' => $index]);
        }
    }

    public function moveModuleDown($moduleId)
    {
        $this->authorizeManage();

        $modules = Module::where('course_id', $this->selectedCourseId)->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();
        foreach ($modules as $i => $m) {
            $m->update(['sort_order' => $i]);
        }
        $modules = Module::where('course_id', $this->selectedCourseId)->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();
        $index = $modules->search(fn($m) => $m->id == $moduleId);

        if ($index !== false && $index < count($modules) - 1) {
            $current = $modules[$index];
            $next = $modules[$index + 1];

            $current->update(['sort_order' => $index + 1]);
            $next->update(['sort_order' => $index]);
        }
    }

    public function moveContentUp($contentId)
    {
        $this->authorizeManage();

        if (!$this->selectedModuleId) return;
        $contents = \App\Models\ModuleContent::where('module_id', $this->selectedModuleId)->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();
        foreach ($contents as $i => $c) {
            $c->update(['sort_order' => $i]);
        }
        $contents = \App\Models\ModuleContent::where('module_id', $this->selectedModuleId)->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();
        $index = $contents->search(fn($c) => $c->id == $contentId);

        if ($index !== false && $index > 0) {
            $current = $contents[$index];
            $previous = $contents[$index - 1];

            $current->update(['sort_order' => $index - 1]);
            $previous->update(['sort_order' => $index]);
        }
    }

    public function moveContentDown($contentId)
    {
        $this->authorizeManage();

        if (!$this->selectedModuleId) return;
        $contents = \App\Models\ModuleContent::where('module_id', $this->selectedModuleId)->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();
        foreach ($contents as $i => $c) {
            $c->update(['sort_order' => $i]);
        }
        $contents = \App\Models\ModuleContent::where('module_id', $this->selectedModuleId)->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();
        $index = $contents->search(fn($c) => $c->id == $contentId);

        if ($index !== false && $index < count($contents) - 1) {
            $current = $contents[$index];
            $next = $contents[$index + 1];

            $current->update(['sort_order' => $index + 1]);
            $next->update(['sort_order' => $index]);
        }
    }

    public function moveContentToModule($contentId, $targetModuleId)
    {
        $this->authorizeManage();

        $moduleContent = \App\Models\ModuleContent::find($contentId);
        $targetModule = Module::find($targetModuleId);

        if ($moduleContent && $targetModule && $moduleContent->module_id != $targetModuleId) {
            $maxOrder = \App\Models\ModuleContent::where('module_id', $targetModuleId)->max('sort_order') ?? 0;
            
            $moduleContent->module_id = $targetModuleId;
            $moduleContent->sort_order = $maxOrder + 1;
            $moduleContent->save();
        }
    }

    /** Only the picked class's courses; with no class picked, the ones outside every class. */
    #[Computed]
    public function courses()
    {
        if ($this->needsClassPick) {
            return collect();
        }

        if (! $this->classroomId) {
            return $this->ownCoursesQuery()->with('classrooms')->orderBy('title')->get();
        }

        $courses = Course::visibleTo(auth()->user())
            ->whereHas('classrooms', fn ($q) => $q->whereKey($this->classroomId))
            ->with('classrooms')
            ->orderedForClassroom($this->classroomId)
            ->get();

        // The course a learner was most recently promoted to leads the list, so it opens by default.
        $latestPromotedId = CourseEnrollment::query()
            ->where('classroom_id', $this->classroomId)
            ->where('user_id', auth()->id())
            ->whereNotNull('promoted_at')
            ->whereNull('removed_at')
            ->whereIn('course_id', $courses->pluck('id'))
            ->latest('promoted_at')
            ->latest('id')
            ->value('course_id');

        if (! $latestPromotedId) {
            return $courses;
        }

        return $courses->sortBy(fn (Course $course) => (int) $course->id === (int) $latestPromotedId ? 0 : 1)->values();
    }

    #[Computed]
    public function currentCourse()
    {
        return Course::visibleTo(auth()->user())->with('classrooms')->find($this->selectedCourseId);
    }

    /** Whether the viewer gets every lesson of the open course, or only its free previews. */
    #[Computed]
    public function courseUnlocked(): bool
    {
        return (bool) $this->currentCourse?->isUnlockedFor(auth()->user());
    }

    /** The open course is taught in at least one paid class, so preview badges mean something. */
    #[Computed]
    public function courseIsSold(): bool
    {
        return (bool) $this->currentCourse?->classrooms->contains(fn ($classroom) => $classroom->isPaid());
    }

    #[Computed]
    public function modules()
    {
        if (!$this->selectedCourseId) {
            return collect();
        }
        return Module::where('course_id', $this->selectedCourseId)
            ->with([
                'moduleContents',
                // Only this user's progress, so each module card shows their own completion.
                'moduleContents.progress' => fn ($query) => $query->where('user_id', auth()->id()),
            ])
            ->withCount('moduleContents')
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->get();
    }

    #[Computed]
    public function currentModule()
    {
        return Module::find($this->selectedModuleId);
    }

    #[Computed]
    public function contents()
    {
        if (!$this->selectedModuleId) {
            return collect();
        }
        $module = Module::with([
            'moduleContents.contents.contentable',
            // Only this user's progress, so the list reflects their own completions.
            'moduleContents.progress' => fn ($query) => $query->where('user_id', auth()->id()),
        ])->find($this->selectedModuleId);
        return $module ? $module->moduleContents : collect();
    }
};
?>

<div class="main-layout has-nav-panel" x-data="{ navOpen: false }" :class="{ 'nav-open': navOpen }">
    <style>
        /* Phone: the module rail is a drawer toggled from a bar above the content,
           so the reading pane gets the full screen until the learner asks for the
           module list. */
        .dash-mobile-bar { display: none; }

        /* Class switcher above the course selector */
        .class-switcher-btn {
            width: 100%;
            display: flex; align-items: center; gap: 8px;
            background: rgb(var(--c-white));
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 8px 10px;
            font-size: 12.5px; font-weight: 600; color: rgb(var(--c-gray-700));
            cursor: pointer; text-align: left;
        }
        .class-switcher-btn:hover { border-color: rgb(var(--c-blue-200)); }
        .class-switcher-value { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        /* Class picker shown to people in several classes before any course */
        .class-pick-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 14px; margin-top: 8px; }
        .class-pick-card {
            display: block;
            text-decoration: none;
            background: rgb(var(--c-white));
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 16px 18px;
            transition: border-color 0.15s, box-shadow 0.15s;
        }
        .class-pick-card:hover { border-color: rgb(var(--c-blue-300)); box-shadow: 0 4px 14px rgba(37, 99, 235, 0.08); }
        .class-pick-role { font-size: 10.5px; font-weight: 700; letter-spacing: 0.5px; text-transform: uppercase; color: rgb(var(--c-blue-600)); }
        .class-pick-title { font-size: 16px; font-weight: 700; color: rgb(var(--c-gray-900)); margin-top: 4px; }
        .class-pick-meta { font-size: 12.5px; color: rgb(var(--c-gray-500)); margin-top: 2px; }
        .dash-backdrop { display: none; }

        @media (max-width: 820px) {
            .dash-mobile-bar {
                display: flex;
                align-items: center;
                gap: 10px;
                margin-bottom: 16px;
                padding-bottom: 12px;
                border-bottom: 1px solid var(--border-color);
            }

            .dash-mobile-bar button {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                background: rgb(var(--s-gray-900));
                color: #fff;
                border: none;
                border-radius: 8px;
                padding: 8px 14px;
                font-size: 13px;
                font-weight: 600;
                cursor: pointer;
                flex-shrink: 0;
            }

            .dash-mobile-bar button svg { transition: transform 0.2s; }
            .dash-mobile-bar button.is-open svg { transform: rotate(180deg); }

            .dash-mobile-current {
                font-size: 13px;
                font-weight: 600;
                color: var(--text-secondary);
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            /* Phone is a consumption surface: authoring controls (edit course,
               add module, add content) are hidden. Course owners manage on a
               larger screen. */
            .dash-manage { display: none !important; }

            .has-nav-panel .panel-list { display: none !important; }

            .has-nav-panel.nav-open .panel-list {
                display: flex !important;
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                z-index: 45;
                max-height: 82vh;
                border-bottom: 2px solid var(--primary-blue);
                box-shadow: 0 14px 34px rgba(16, 24, 40, 0.2);
            }

            .has-nav-panel.nav-open .dash-backdrop {
                display: block;
                position: fixed;
                inset: 0;
                z-index: 44;
                background: rgba(17, 24, 39, 0.35);
            }
        }
    </style>

    <div class="dash-backdrop" @click="navOpen = false"></div>

    <div class="panel-list p-2">

        {{-- Class switcher: only worth showing when there is more than one place to go --}}
        @if($this->classrooms->count() > 1 || ($this->classrooms->isNotEmpty() && $this->firstOwnCourse))
            <div class="class-switcher" x-data="{ open: false }" @click.outside="open = false" style="position: relative; margin-bottom: 10px;">
                <button type="button" @click="open = !open" class="class-switcher-btn">
                    <svg width="15" height="15" fill="none" stroke-width="2" viewBox="0 0 24 24" style="stroke: rgb(var(--c-gray-500)); flex-shrink: 0;">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422A12.083 12.083 0 0112 20.055a12.083 12.083 0 01-6.16-9.477L12 14z" />
                    </svg>
                    <span class="class-switcher-value">
                        @if($this->currentClassroom)
                            {{ $this->currentClassroom->title }}
                        @elseif($this->needsClassPick)
                            Choose a class
                        @else
                            Your own courses
                        @endif
                    </span>
                    <svg width="14" height="14" fill="none" stroke-width="2" viewBox="0 0 24 24" style="stroke: rgb(var(--c-gray-500)); flex-shrink: 0; transition: transform 0.2s;" :style="open ? 'transform: rotate(180deg);' : ''">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <div class="custom-select-dropdown" x-show="open" x-cloak x-transition.opacity.duration.100ms style="display: none;">
                    @foreach($this->classrooms as $classroom)
                        <a href="{{ route('browse', ['class' => $classroom->id]) }}" wire:navigate style="display: block; text-decoration: none;"
                           class="custom-select-option {{ $classroomId === $classroom->id ? 'selected' : '' }}">
                            {{ $classroom->title }}
                            <span style="display: block; margin-top: 2px; font-size: 11px; font-weight: 500; color: rgb(var(--c-gray-500));">
                                {{ $classroom->isAdministeredBy(auth()->user()) ? 'You teach' : 'Attending' }} · {{ $classroom->courses_count }} {{ \Illuminate\Support\Str::plural('course', $classroom->courses_count) }}
                            </span>
                        </a>
                    @endforeach
                    @if($this->firstOwnCourse)
                        <a href="{{ $this->firstOwnCourse->url() }}" wire:navigate style="display: block; text-decoration: none;"
                           class="custom-select-option {{ ! $classroomId && ! $this->needsClassPick ? 'selected' : '' }}">
                            Your own courses
                            <span style="display: block; margin-top: 2px; font-size: 11px; font-weight: 500; color: rgb(var(--c-gray-500));">Not in any class</span>
                        </a>
                    @endif
                </div>
            </div>
        @endif

        @unless($this->needsClassPick)
        <div class="course-selector group" x-data="{ open: false }" @click.outside="open = false" style="position: relative; display: flex; align-items: center; gap: 8px;">
            
            <div @click="open = !open" class="select-styled" style="flex: 1; cursor: pointer; display: flex; justify-content: space-between; align-items: center; gap: 8px; background-image: none; user-select: none;">
                @if($this->currentCourse)
                    <x-course-thumb :course="$this->currentCourse" :width="44" />
                @endif
                <span style="min-width: 0; flex: 1; display: flex; flex-direction: column; gap: 2px;">
                    <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $this->currentCourse ? $this->currentCourse->title : 'Select a course' }}</span>
                    {{-- The class this course is taught in, when it belongs to one. --}}
                    @if($this->currentCourse?->classLabel())
                        <span style="font-size: 11px; font-weight: 500; color: rgb(var(--c-gray-500)); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                            in {{ $this->currentCourse->classLabel() }}
                        </span>
                    @endif
                </span>
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" style="stroke: rgb(var(--c-gray-500)); flex-shrink: 0;" :style="open ? 'transform: rotate(180deg); transition: transform 0.2s;' : 'transition: transform 0.2s;'">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
            </div>
            
          
            <div class="custom-select-dropdown" x-show="open" x-transition:enter="transition ease-out duration-100" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100" x-transition:leave="transition ease-in duration-75" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" style="display: none;">
                @foreach($this->courses as $course)
                    <a href="{{ $course->url(['class' => $classroomId]) }}" wire:navigate style="display: block; text-decoration: none;"
                         class="custom-select-option {{ $selectedCourseId == $course->id ? 'selected' : '' }}">
                        <span style="display: flex; align-items: center; gap: 10px;">
                            <x-course-thumb :course="$course" :width="40" />
                            <span style="min-width: 0;">
                                {{ $course->title }}
                                @if($course->classLabel())
                                    <span style="display: block; margin-top: 2px; font-size: 11px; font-weight: 500; color: rgb(var(--c-gray-500));">
                                        in {{ $course->classLabel() }}
                                    </span>
                                @endif
                            </span>
                        </span>
                    </a>
                @endforeach
                @if($this->courses->isEmpty())
                    <div class="custom-select-option" style="cursor: default; color: rgb(var(--c-gray-500));">No courses available</div>
                @endif
            </div>

            @if($this->currentCourse && $this->canManageCourse)
                <button type="button" wire:click="editCourse" title="Edit Course" class="dash-manage" style="background: rgb(var(--c-gray-100)); border: 1px solid rgb(var(--c-gray-200)); border-radius: 6px; padding: 8px; cursor: pointer; color: rgb(var(--c-gray-600)); display: flex; align-items: center; justify-content: center;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                </button>
            @endif

        </div>
        @endunless

        <div class="module-list" style="padding-bottom: 50px;">
            @foreach($this->modules as $module)
                <a  href="{{ route('course.module.show', ['courseSlug' => $this->currentCourse->slug, 'moduleSlug' => $module->slug, 'class' => $classroomId]) }}" wire:navigate 
                     x-data="{ isOver: false }"
                     @if($this->canManageCourse)
                     @dragover.prevent="isOver = true"
                     @dragenter.prevent="isOver = true"
                     @dragleave.prevent="isOver = false"
                     @drop.prevent="isOver = false; const cId = event.dataTransfer.getData('contentId'); if(cId) { $wire.moveContentToModule(cId, {{ $module->id }}); }"
                     :style="isOver ? 'border: 2px dashed rgb(var(--c-indigo-600)); background-color: rgb(var(--c-indigo-50));' : ''"
                     @endif
                     class="module-card design group {{ $selectedModuleId == $module->id ? 'active' : '' }}" 
                     style="position: relative; cursor: pointer; user-select: none; transition: all 0.2s;">
                    @php $moduleProgress = $module->progressFor(auth()->user()); @endphp
                    <div class="module-header">
                        {{-- Mirrors the first date planned across this module's contents. --}}
                        <div class="module-date">{{ $module->startDate()->format('d F') }}</div>
                        <div class="module-header-end">
                            {{-- Only on the open module, so the list stays clean. --}}
                            @if($this->canManageCourse && $selectedModuleId == $module->id)
                                <div class="module-actions">
                                    <button type="button" @mousedown.stop wire:click.stop.prevent="moveModuleUp({{ $module->id }})" class="module-action" title="Move Module Up">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7" />
                                        </svg>
                                    </button>
                                    <button type="button" @mousedown.stop wire:click.stop.prevent="moveModuleDown({{ $module->id }})" class="module-action" title="Move Module Down">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>
                                    <button type="button" @mousedown.stop wire:click.stop.prevent="editModule({{ $module->id }})" class="module-action" title="Edit Module">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                    </button>
                                    <button type="button" @mousedown.stop wire:click.stop.prevent="deleteModule({{ $module->id }})" wire:confirm="Are you sure you want to delete this module and its contents?" class="module-action danger" title="Delete Module">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </div>
                            @endif
                            @if($moduleProgress['total'] > 0)
                                <div class="module-progress-count {{ $moduleProgress['completed'] === $moduleProgress['total'] ? 'done' : '' }}"
                                     title="{{ $moduleProgress['completed'] }} of {{ $moduleProgress['total'] }} lessons completed">
                                    @if($moduleProgress['completed'] === $moduleProgress['total'])
                                        <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" /></svg>
                                    @endif
                                    {{ $moduleProgress['completed'] }}/{{ $moduleProgress['total'] }}
                                </div>
                            @endif
                            @if($this->canManageCourse)
                                {{-- Content count, shown to the course owner only. --}}
                                <span class="module-count" title="{{ $module->module_contents_count }} content item(s) in this module">
                                    {{ $module->module_contents_count }}
                                </span>
                            @endif
                        </div>
                    </div>
                    <div class="module-body">
                        <div class="module-title" title="{{ $module->title }}">{{ $module->title }}</div>
                    </div>
                    @if($moduleProgress['total'] > 0)
                        <div class="module-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $moduleProgress['percent'] }}">
                            <div class="module-progress-fill {{ $moduleProgress['percent'] === 100 ? 'done' : '' }}" style="width: {{ $moduleProgress['percent'] }}%;"></div>
                        </div>
                    @endif
                </a>
            @endforeach


            @if($selectedCourseId && $this->canManageCourse)
            <div class="mt-4 p-2 w-full flex justify-center no-print dash-manage">
                <button wire:click="$set('showCreateModuleModal', true)" class="w-full bg-blue-100 text-blue-600 border border-blue-200 rounded p-2 hover:bg-blue-200 transition-colors cursor-pointer" style="font-weight: 500; border: 1px dashed rgb(var(--c-blue-500)); background: transparent; color: rgb(var(--c-blue-500)); width: 100%; border-radius: 6px; padding: 8px;">+ Add Module</button>
            </div>
            @endif

        </div>
    </div>

    <div class="panel-content" style="padding:2rem;width:100%">
        <div class="dash-mobile-bar">
            <button type="button" @click="navOpen = !navOpen" :class="{ 'is-open': navOpen }">
                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
                Modules
            </button>
            <span class="dash-mobile-current">{{ $this->currentModule?->title ?? ($this->currentCourse ? 'Pick a module' : 'No course') }}</span>
        </div>
        @if($this->currentCourse)
            <div class="content-header" style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <div class="content-breadcrumb">{{ $this->currentCourse->title }}</div>
                    <h1 class="content-title">{{ $this->currentModule ? $this->currentModule->title : 'No topic selected' }}</h1>
                </div>
                @if($this->currentModule && $this->canManageCourse)
                    <div x-data="{ open: false }" class="no-print dash-manage" style="position: relative; display: inline-block;">
                        <button @click="open = !open" style="background-color: #4F46E5; color: white; border: none; padding: 0.5rem 1rem; border-radius: 0.375rem; font-weight: 500; cursor: pointer; display: flex; align-items: center; gap: 0.5rem; transition: background-color 0.2s;">
                            + Add Content
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" :style="open ? 'transform: rotate(180deg); transition: transform 0.2s;' : 'transition: transform 0.2s;'">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                        <div x-show="open" @click.outside="open = false" x-transition style="display: none; position: absolute; right: 0; margin-top: 0.5rem; width: 12rem; background-color: rgb(var(--c-white)); border-radius: 0.375rem; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05); border: 1px solid rgb(var(--c-gray-200)); z-index: 50;">
                            <button type="button" wire:click="addContent('note')" @click="open = false" style="display: block; width: 100%; text-align: left; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); background: none; border: none; border-bottom: 1px solid rgb(var(--c-gray-100)); cursor: pointer;">Text Note</button>
                            <button type="button" wire:click="addContent('pdf')" @click="open = false" style="display: block; width: 100%; text-align: left; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); background: none; border: none; border-bottom: 1px solid rgb(var(--c-gray-100)); cursor: pointer;">PDF Document</button>
                            <button type="button" wire:click="addContent('image')" @click="open = false" style="display: block; width: 100%; text-align: left; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); background: none; border: none; border-bottom: 1px solid rgb(var(--c-gray-100)); cursor: pointer;">Image Content</button>
                            <button type="button" wire:click="addContent('video')" @click="open = false" style="display: block; width: 100%; text-align: left; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); background: none; border: none; border-bottom: 1px solid rgb(var(--c-gray-100)); cursor: pointer;">Video Content</button>
                            <button type="button" wire:click="addContent('link')" @click="open = false" style="display: block; width: 100%; text-align: left; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); background: none; border: none; border-bottom: 1px solid rgb(var(--c-gray-100)); cursor: pointer;">External Link</button>
                            <button type="button" wire:click="addContent('quiz')" @click="open = false" style="display: block; width: 100%; text-align: left; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); background: none; border: none; border-bottom: 1px solid rgb(var(--c-gray-100)); cursor: pointer;">Interactive Quiz</button>
                            <button type="button" wire:click="addContent('live')" @click="open = false" style="display: block; width: 100%; text-align: left; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); background: none; border: none; border-bottom: 1px solid rgb(var(--c-gray-100)); cursor: pointer;">Live Class</button>
                            <button type="button" wire:click="addContent('session')" @click="open = false" style="display: block; width: 100%; text-align: left; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); background: none; border: none; cursor: pointer;">Mentor Session</button>
                        </div>
                    </div>
                @elseif(!$this->canManageCourse && $this->currentCourse->created_by)
                    <a href="{{ route('sessions.index', ['course' => $this->currentCourse->id]) }}" wire:navigate
                       style="background-color: #4F46E5; color: white; text-decoration: none; padding: 0.5rem 1rem; border-radius: 0.375rem; font-weight: 500; display: flex; align-items: center; gap: 0.5rem;">
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                        Request a session
                    </a>
                @endif
            </div>
        @elseif($this->needsClassPick)
            <div class="content-header">
                <div>
                    <div class="content-breadcrumb">You are in {{ $this->classrooms->count() }} classes</div>
                    <h1 class="content-title">Which class do you want to see?</h1>
                </div>
            </div>

            <div class="class-pick-grid">
                @foreach($this->classrooms as $classroom)
                    <a href="{{ route('browse', ['class' => $classroom->id]) }}" wire:navigate class="class-pick-card">
                        <div class="class-pick-role">{{ $classroom->isAdministeredBy(auth()->user()) ? 'You teach' : 'Attending' }}</div>
                        <div class="class-pick-title">{{ $classroom->title }}</div>
                        <div class="class-pick-meta">{{ $classroom->courses_count }} {{ \Illuminate\Support\Str::plural('course', $classroom->courses_count) }}</div>
                    </a>
                @endforeach
                @if($this->firstOwnCourse)
                    <a href="{{ $this->firstOwnCourse->url() }}" wire:navigate class="class-pick-card">
                        <div class="class-pick-role">Not in any class</div>
                        <div class="class-pick-title">Your own courses</div>
                        <div class="class-pick-meta">Courses you created on your own</div>
                    </a>
                @endif
            </div>
        @else
            <div class="content-header">
                <h1 class="content-title">No course selected</h1>
            </div>
        @endif
    
        <div class="contents-list">
            @foreach($this->contents as $moduleContent)
                <div @if($this->canManageCourse) draggable="true"
                     @dragstart="event.dataTransfer.setData('contentId', '{{ $moduleContent->id }}'); event.dataTransfer.effectAllowed = 'move';" @endif
                     class="content-card group {{ $moduleContent->isCompletedFor(auth()->user()) ? 'completed' : '' }}" 
                     style="width:100%; cursor: {{ $this->canManageCourse ? 'grab' : 'default' }}; display: flex; align-items: center; gap: 10px;">
                    
                    @if($this->canManageCourse)
                    <div style="cursor: grab; color: rgb(var(--c-gray-400)); display: flex; align-items: center; padding-right: 4px;" title="Drag to move to another module">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16" />
                        </svg>
                    </div>
                    @endif

                    {{-- Position of this content within the module; hover shows position and module total. --}}
                    <div title="Content {{ $loop->iteration }} of {{ $loop->count }} in this module"
                         style="flex-shrink: 0; width: 24px; height: 24px; border-radius: 9999px; background: rgb(var(--c-indigo-50)); color: rgb(var(--c-indigo-700)); font-size: 12px; font-weight: 700; display: flex; align-items: center; justify-content: center;">
                        {{ $loop->iteration }}
                    </div>

                    <div class="content-info" style="flex: 1;">
                        <div class="content-name" style="{{ $moduleContent->isCompletedFor(auth()->user()) ? 'text-decoration: line-through; color: rgb(var(--c-gray-500));' : '' }}">
                            {{ $moduleContent->label ?? 'Unnamed Content' }}
                        </div>
                        <div class="content-details" style="margin-top: 4px; display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                            <span class="content-date {{ $moduleContent->study_at ? 'planned' : '' }}"
                                  title="{{ $moduleContent->study_at ? 'Planned start: ' . $moduleContent->study_at->format('l, j F Y') : 'Added ' . $moduleContent->created_at->format('l, j F Y') }}">
                                @if($moduleContent->study_at)
                                    <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                    Start {{ $moduleContent->study_at->format('d F') }}
                                @else
                                    {{ $moduleContent->created_at->format('d F') }}
                                @endif
                            </span>
                            @php
                                $firstContent = $moduleContent->contents->first();
                                $exerciseContents = $moduleContent->contents->filter(fn ($c) => $c->pivot->is_exercise);
                                $liveClass = $moduleContent->contents
                                    ->map(fn ($c) => $c->contentable)
                                    ->first(fn ($c) => $c instanceof \App\Models\LiveClassContent);
                            @endphp
                            @if($firstContent && $firstContent->contentable)
                                <span class="badge badge-medium">{{ str_replace('Content', '', class_basename($firstContent->contentable_type)) }}</span>
                            @else
                                <span class="badge badge-medium">Unknown</span>
                            @endif

                            @if($liveClass)
                                @php $liveStatus = $liveClass->status(); @endphp
                                <span title="{{ $liveClass->starts_at->format('D, j M Y H:i') }}"
                                      style="font-size: 0.75rem; padding: 2px 8px; border-radius: 9999px; font-weight: 600; display: inline-flex; align-items: center; gap: 5px;
                                             @if($liveStatus === 'live') color: rgb(var(--c-red-700)); background: rgb(var(--c-red-100)); border: 1px solid rgb(var(--c-red-300));
                                             @elseif($liveStatus === 'ended') color: rgb(var(--c-gray-600)); background: rgb(var(--c-gray-100)); border: 1px solid rgb(var(--c-gray-200));
                                             @else color: rgb(var(--c-violet-700)); background: rgb(var(--c-violet-100)); border: 1px solid rgb(var(--c-violet-200)); @endif">
                                    @if($liveStatus === 'live')
                                        <span style="width: 7px; height: 7px; border-radius: 9999px; background: #DC2626; display: inline-block;"></span>
                                        Live now
                                    @elseif($liveStatus === 'ended')
                                        Live class ended
                                    @else
                                        🔴 Live {{ $liveClass->starts_at->format('j M, H:i') }}
                                    @endif
                                </span>
                            @endif

                            @if($exerciseContents->isNotEmpty())
                                <span style="font-size: 0.75rem; color: rgb(var(--c-amber-600)); background: rgb(var(--c-amber-100)); border: 1px solid rgb(var(--c-amber-300)); padding: 2px 8px; border-radius: 9999px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;">
                                    📝 Exercise
                                </span>
                            @endif

                            @if($moduleContent->quizScoreFor(auth()->user()))
                                <span style="font-size: 0.75rem; color: rgb(var(--c-amber-800)); background: rgb(var(--c-amber-200)); border: 1px solid rgb(var(--c-amber-500)); padding: 2px 8px; border-radius: 9999px; font-weight: 700; display: inline-flex; align-items: center;">
                                    Score: {{ $moduleContent->quizScoreFor(auth()->user()) }}
                                </span>
                            @endif

                            @foreach($exerciseContents as $exerciseContent)
                                @php
                                    $exerciseAnswer = $exerciseContent->pivot->exerciseAnswerFor(auth()->user());
                                @endphp
                                @if($exerciseAnswer && $exerciseAnswer->score)
                                    <span style="font-size: 0.75rem; color: rgb(var(--c-amber-800)); background: rgb(var(--c-amber-200)); border: 1px solid rgb(var(--c-amber-500)); padding: 2px 8px; border-radius: 9999px; font-weight: 700; display: inline-flex; align-items: center;">
                                        Score: {{ $exerciseAnswer->score }}
                                    </span>
                                @endif
                            @endforeach
                            
                            @if($this->courseIsSold && $moduleContent->is_free_preview)
                                <span style="font-size: 0.75rem; color: rgb(var(--c-emerald-700)); background: rgb(var(--c-emerald-50)); border: 1px solid rgb(var(--c-emerald-200)); padding: 2px 8px; border-radius: 9999px; font-weight: 600;">
                                    Free preview
                                </span>
                            @elseif(! $this->courseUnlocked && ! $moduleContent->is_free_preview)
                                <span title="Unlock the class to open this lesson"
                                      style="font-size: 0.75rem; color: rgb(var(--c-gray-600)); background: rgb(var(--c-gray-100)); border: 1px solid rgb(var(--c-gray-200)); padding: 2px 8px; border-radius: 9999px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                    </svg>
                                    Locked
                                </span>
                            @endif

                            @if($moduleContent->isCompletedFor(auth()->user()))
                                <span style="font-size: 0.75rem; color: rgb(var(--c-emerald-600)); background: rgb(var(--c-emerald-50)); border: 1px solid rgb(var(--c-emerald-200)); padding: 2px 8px; border-radius: 9999px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                    </svg>
                                    Completed
                                </span>
                            @endif
                        </div>
                    </div>
                    <div class="action-area" style="display: flex; gap: 6px; align-items: center;">
                            @if($this->canManageCourse)
                            <div class="opacity-0 group-hover:opacity-100 transition-opacity" style="display: flex; gap: 4px;">
                                <button wire:click.stop="editContentDate({{ $moduleContent->id }})" style="background: rgb(var(--c-indigo-50)); color: rgb(var(--c-indigo-700)); border: none; padding: 8px; border-radius: 0.375rem; cursor: pointer; display: flex; align-items: center; justify-content: center;" title="Set start date">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                </button>
                                <button wire:click.stop="moveContentUp({{ $moduleContent->id }})" style="background: rgb(var(--c-gray-100)); color: rgb(var(--c-gray-600)); border: none; padding: 8px; border-radius: 0.375rem; cursor: pointer; display: flex; align-items: center; justify-content: center;" title="Move Content Up">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7" />
                                    </svg>
                                </button>
                                <button wire:click.stop="moveContentDown({{ $moduleContent->id }})" style="background: rgb(var(--c-gray-100)); color: rgb(var(--c-gray-600)); border: none; padding: 8px; border-radius: 0.375rem; cursor: pointer; display: flex; align-items: center; justify-content: center;" title="Move Content Down">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>
                            </div>
                            <button wire:click.stop="deleteContent({{ $moduleContent->id }})" wire:confirm="Are you sure you want to delete this content?" class="opacity-0 group-hover:opacity-100 transition-opacity" style="background: rgb(var(--c-red-100)); color: rgb(var(--c-red-500)); border: none; padding: 8px; border-radius: 0.375rem; cursor: pointer; display: flex; align-items: center; justify-content: center;" title="Delete Content">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </button>
                            @endif
                            <a href="{{ route('content.show', $moduleContent->id) }}" class="btn-solve" style="text-decoration: none;">
                               {{ ! $this->courseUnlocked && ! $moduleContent->is_free_preview ? 'Unlock' : 'View' }}
                            </a>
                    </div>
                </div>
            @endforeach
            
            @if($this->contents->isEmpty())
                <div style="padding: 1rem; color: rgb(var(--c-gray-500));">
                    No contents available for this module.
                </div>
            @endif
        </div>
        
    </div>

    <!-- Create Course Modal -->
    @if($showCreateCourseModal)
    <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background-color: rgba(0, 0, 0, 0.5); z-index: 50; display: flex; align-items: center; justify-content: center;">
        <div style="background-color: rgb(var(--c-white)); border-radius: 0.5rem; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); padding: 1.5rem; width: 100%; max-width: 28rem;">
            <h2 style="font-size: 1.25rem; font-weight: 600; margin-bottom: 1rem; color: rgb(var(--c-gray-900));">Create New Course</h2>
            
            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-gray-700)); margin-bottom: 0.25rem;">Course Title</label>
                <input type="text" wire:model.live.debounce.400ms="newCourseTitle" placeholder="Enter course title" style="width: 100%; border: 1px solid rgb(var(--c-gray-300)); border-radius: 0.375rem; padding: 0.5rem 0.75rem; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); outline: none;">
                @error('newCourseTitle') <span style="color: rgb(var(--c-red-500)); font-size: 0.75rem; margin-top: 0.25rem; display: block;">{{ $message }}</span> @enderror
                <div style="margin-top: 1rem;"><x-slug-field model="newCourseSlug" id="new-course-slug" :prefix="url('/course') . '/'" /></div>
                <div style="margin-top: 1rem;"><x-thumbnail-field model="newCourseThumbnail" :upload="$newCourseThumbnail" /></div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1.5rem;">
                <button wire:click="$set('showCreateCourseModal', false)" style="padding: 0.5rem 1rem; border: 1px solid rgb(var(--c-gray-300)); border-radius: 0.375rem; background-color: rgb(var(--c-white)); font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-gray-700)); cursor: pointer;">Cancel</button>
                <button wire:click="createCourse" style="padding: 0.5rem 1rem; border: none; border-radius: 0.375rem; background-color: #4F46E5; color: white; font-size: 0.875rem; font-weight: 500; cursor: pointer;">Create Course</button>
            </div>
        </div>
    </div>
    @endif

    <!-- Edit Course Modal -->
    @if($showEditCourseModal)
    <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background-color: rgba(0, 0, 0, 0.5); z-index: 50; display: flex; align-items: center; justify-content: center;">
        <div style="background-color: rgb(var(--c-white)); border-radius: 0.5rem; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); padding: 1.5rem; width: 100%; max-width: 28rem;">
            <h2 style="font-size: 1.25rem; font-weight: 600; margin-bottom: 1rem; color: rgb(var(--c-gray-900));">Edit Course</h2>

            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-gray-700)); margin-bottom: 0.25rem;">Course Title</label>
                <input type="text" wire:model="editCourseTitle" wire:keydown.enter="updateCourse" placeholder="Enter course title" style="width: 100%; border: 1px solid rgb(var(--c-gray-300)); border-radius: 0.375rem; padding: 0.5rem 0.75rem; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); outline: none;">
                @error('editCourseTitle') <span style="color: rgb(var(--c-red-500)); font-size: 0.75rem; margin-top: 0.25rem; display: block;">{{ $message }}</span> @enderror
                <div style="margin-top: 1rem;"><x-slug-field model="editCourseSlug" id="edit-course-slug" :prefix="url('/course') . '/'" editing /></div>
                <div style="margin-top: 1rem;"><x-thumbnail-field model="editCourseThumbnail" :upload="$editCourseThumbnail" :current="$this->currentCourse?->thumbnailUrl()" remove="removeCourseThumbnail" :removing="$removeCourseThumbnail" /></div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1.5rem;">
                <button wire:click="$set('showEditCourseModal', false)" style="padding: 0.5rem 1rem; border: 1px solid rgb(var(--c-gray-300)); border-radius: 0.375rem; background-color: rgb(var(--c-white)); font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-gray-700)); cursor: pointer;">Cancel</button>
                <button wire:click="updateCourse" style="padding: 0.5rem 1rem; border: none; border-radius: 0.375rem; background-color: #4F46E5; color: white; font-size: 0.875rem; font-weight: 500; cursor: pointer;">Save Changes</button>
            </div>
        </div>
    </div>
    @endif

    <!-- Create Module Modal -->
    @if($showCreateModuleModal)
    <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background-color: rgba(0, 0, 0, 0.5); z-index: 50; display: flex; align-items: center; justify-content: center;">
        <div style="background-color: rgb(var(--c-white)); border-radius: 0.5rem; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); padding: 1.5rem; width: 100%; max-width: 28rem;">
            <h2 style="font-size: 1.25rem; font-weight: 600; margin-bottom: 1rem; color: rgb(var(--c-gray-900));">Create New Module</h2>
            
            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-gray-700)); margin-bottom: 0.25rem;">Module Title</label>
                <input type="text" wire:model.live.debounce.400ms="newModuleTitle" placeholder="Enter module title" style="width: 100%; border: 1px solid rgb(var(--c-gray-300)); border-radius: 0.375rem; padding: 0.5rem 0.75rem; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); outline: none;">
                @error('newModuleTitle') <span style="color: rgb(var(--c-red-500)); font-size: 0.75rem; margin-top: 0.25rem; display: block;">{{ $message }}</span> @enderror
                @if($this->currentCourse)
                    <div style="margin-top: 1rem;"><x-slug-field model="newModuleSlug" id="new-module-slug" :prefix="url('/course/' . $this->currentCourse->slug . '/module') . '/'" /></div>
                @endif
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1.5rem;">
                <button wire:click="$set('showCreateModuleModal', false)" style="padding: 0.5rem 1rem; border: 1px solid rgb(var(--c-gray-300)); border-radius: 0.375rem; background-color: rgb(var(--c-white)); font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-gray-700)); cursor: pointer;">Cancel</button>
                <button wire:click="createModule" style="padding: 0.5rem 1rem; border: none; border-radius: 0.375rem; background-color: #4F46E5; color: white; font-size: 0.875rem; font-weight: 500; cursor: pointer;">Create Module</button>
            </div>
        </div>
    </div>
    @endif

    <!-- Edit Module Modal -->
    @if($showEditModuleModal)
    <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background-color: rgba(0, 0, 0, 0.5); z-index: 50; display: flex; align-items: center; justify-content: center;">
        <div style="background-color: rgb(var(--c-white)); border-radius: 0.5rem; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); padding: 1.5rem; width: 100%; max-width: 28rem;">
            <h2 style="font-size: 1.25rem; font-weight: 600; margin-bottom: 1rem; color: rgb(var(--c-gray-900));">Edit Module</h2>

            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-gray-700)); margin-bottom: 0.25rem;">Module Title</label>
                <input type="text" wire:model="editModuleTitle" wire:keydown.enter="updateModule" placeholder="Enter module title" style="width: 100%; border: 1px solid rgb(var(--c-gray-300)); border-radius: 0.375rem; padding: 0.5rem 0.75rem; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); outline: none;">
                @error('editModuleTitle') <span style="color: rgb(var(--c-red-500)); font-size: 0.75rem; margin-top: 0.25rem; display: block;">{{ $message }}</span> @enderror
                @if($this->currentCourse)
                    <div style="margin-top: 1rem;"><x-slug-field model="editModuleSlug" id="edit-module-slug" :prefix="url('/course/' . $this->currentCourse->slug . '/module') . '/'" editing /></div>
                @endif
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1.5rem;">
                <button wire:click="$set('showEditModuleModal', false)" style="padding: 0.5rem 1rem; border: 1px solid rgb(var(--c-gray-300)); border-radius: 0.375rem; background-color: rgb(var(--c-white)); font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-gray-700)); cursor: pointer;">Cancel</button>
                <button wire:click="updateModule" style="padding: 0.5rem 1rem; border: none; border-radius: 0.375rem; background-color: #4F46E5; color: white; font-size: 0.875rem; font-weight: 500; cursor: pointer;">Save Changes</button>
            </div>
        </div>
    </div>
    @endif

    <!-- Content Start Date Modal -->
    @if($showContentDateModal)
    <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background-color: rgba(0, 0, 0, 0.5); z-index: 50; display: flex; align-items: center; justify-content: center;">
        <div style="background-color: rgb(var(--c-white)); border-radius: 0.5rem; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); padding: 1.5rem; width: 100%; max-width: 28rem;">
            <h2 style="font-size: 1.25rem; font-weight: 600; margin-bottom: 0.25rem; color: rgb(var(--c-gray-900));">Start Date</h2>
            <p style="font-size: 0.875rem; color: rgb(var(--c-gray-500)); margin-bottom: 1rem;">When should learners start reading or studying this content?</p>

            <div style="margin-bottom: 1rem;">
                <label style="display: block; font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-gray-700)); margin-bottom: 0.25rem;">Date</label>
                <input type="date" wire:model="contentStudyDate" wire:keydown.enter="updateContentDate" style="width: 100%; border: 1px solid rgb(var(--c-gray-300)); border-radius: 0.375rem; padding: 0.5rem 0.75rem; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); outline: none;">
                @error('contentStudyDate') <span style="color: rgb(var(--c-red-500)); font-size: 0.75rem; margin-top: 0.25rem; display: block;">{{ $message }}</span> @enderror
            </div>

            <div style="display: flex; justify-content: space-between; gap: 0.75rem; margin-top: 1.5rem;">
                <button wire:click="clearContentDate" style="padding: 0.5rem 1rem; border: 1px solid rgb(var(--c-gray-300)); border-radius: 0.375rem; background-color: rgb(var(--c-white)); font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-gray-500)); cursor: pointer;">Clear date</button>
                <div style="display: flex; gap: 0.75rem;">
                    <button wire:click="$set('showContentDateModal', false)" style="padding: 0.5rem 1rem; border: 1px solid rgb(var(--c-gray-300)); border-radius: 0.375rem; background-color: rgb(var(--c-white)); font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-gray-700)); cursor: pointer;">Cancel</button>
                    <button wire:click="updateContentDate" style="padding: 0.5rem 1rem; border: none; border-radius: 0.375rem; background-color: #4F46E5; color: white; font-size: 0.875rem; font-weight: 500; cursor: pointer;">Save Date</button>
                </div>
            </div>
        </div>
    </div>
    @endif
 </div>