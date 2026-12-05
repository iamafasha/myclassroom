<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use App\Models\Classroom;
use App\Models\Course;

new #[Layout('layouts.app')] class extends Component {

    public Classroom $classroom;

    /** Addresses staged as chips, waiting to be invited. */
    public array $inviteEmails = [];

    public string $inviteInput = '';

    /** Which tab of the class page is showing: the roster and courses, or the class settings. */
    #[\Livewire\Attributes\Url(except: 'overview')]
    public string $tab = 'overview';

    /** Draft class type in the Edit class dialog: true for public. */
    public bool $isPublic = false;

    /** Draft public description in the Edit class dialog. */
    public string $description = '';

    /** Draft web address in the Edit class dialog; empty makes it from the title. */
    public string $slug = '';

    /** Draft price in the Edit class dialog; empty for a free class. */
    public string $price = '';

    public string $currency = '';

    /** The course whose per-person roster is expanded, if any. */
    public ?int $rosterCourseId = null;

    #[Validate('required|string|max:255')]
    public string $title = '';

    /**
     * The class's one address. Its admin manages it here; a member is taken into the
     * class; anyone else sees its public page if it is public.
     */
    public function mount(Classroom $classroom)
    {
        $user = auth()->user();

        // Reached by its id or an old slug: move, for good, to its current address. Only
        // for someone who may see the class, so stepping through ids can't uncover the
        // addresses of private classes.
        $asked = request()->route()?->originalParameter('classroom');
        if ($asked !== null && $asked !== $classroom->slug && request()->route()->getName() === 'classes.show') {
            abort_unless(
                $classroom->is_public || $classroom->isAdministeredBy($user) || ($user && $classroom->hasMember($user)),
                404
            );
            abort(new \Illuminate\Http\RedirectResponse($classroom->url(), 301));
        }

        if (! $classroom->isAdministeredBy($user)) {
            // Responses are built directly: inside a component, redirect() records a Livewire redirect.
            if ($user && $classroom->hasMember($user)) {
                abort(new \Illuminate\Http\RedirectResponse(route('browse', ['class' => $classroom->id])));
            }

            if ($classroom->is_public) {
                abort(\App\Support\PublicClassPage::response($classroom));
            }

            if (! $user) {
                session()->put('url.intended', request()->fullUrl());
                abort(new \Illuminate\Http\RedirectResponse(route('login')));
            }

            // A private class doesn't exist as far as outsiders can tell.
            abort(404);
        }

        $this->classroom = $classroom;
        $this->title = $classroom->title;
        $this->isPublic = (bool) $classroom->is_public;
        $this->fillPriceDraft();

        if (! in_array($this->tab, ['overview', 'settings'], true)) {
            $this->tab = 'overview';
        }
    }

    public function showTab(string $tab): void
    {
        $tab === 'settings' ? $this->startEditingClass() : $this->tab = 'overview';
    }

    public function startEditingClass(): void
    {
        abort_unless($this->classroom->isAdministeredBy(auth()->user()), 403, 'You do not manage this class.');

        $this->title = $this->classroom->title;
        $this->isPublic = (bool) $this->classroom->is_public;
        $this->fillPriceDraft();
        $this->resetValidation(['title', 'isPublic', 'slug', 'description', 'price', 'currency']);
        $this->tab = 'settings';
    }

    public function cancelEditingClass(): void
    {
        $this->title = $this->classroom->title;
        $this->isPublic = (bool) $this->classroom->is_public;
        $this->fillPriceDraft();
        $this->resetValidation(['title', 'isPublic', 'slug', 'description', 'price', 'currency']);
    }

    private function fillPriceDraft(): void
    {
        $this->description = (string) $this->classroom->description;
        $this->slug = (string) $this->classroom->slug;
        $this->price = $this->classroom->isPaid() ? (string) (float) $this->classroom->price : '';
        $this->currency = $this->classroom->currency ?? config('payments.currency');
    }

    /** Save the class name and type together. */
    public function updateClass(): void
    {
        abort_unless($this->classroom->isAdministeredBy(auth()->user()), 403, 'You do not manage this class.');

        $this->slug = \App\Support\Slug::normalize($this->slug);

        $this->validate([
            'title' => 'required|string|max:255',
            'isPublic' => 'boolean',
            'slug' => \App\Support\Slug::rules('classrooms', $this->classroom->id),
            'description' => 'nullable|string|max:2000',
            'price' => 'nullable|numeric|min:0|max:9999999',
            'currency' => ['nullable', \Illuminate\Validation\Rule::in(config('payments.currencies'))],
        ], [
            'price.numeric' => 'Enter the price as a number, or leave it empty for a free class.',
        ] + \App\Support\Slug::messages('slug'));

        $typeChanged = (bool) $this->classroom->is_public !== $this->isPublic;

        $this->classroom->update([
            'title' => trim($this->title),
            'is_public' => $this->isPublic,
            'description' => trim($this->description) ?: null,
            'slug' => $this->slug ?: Classroom::uniqueSlug($this->title, $this->classroom->id),
        ]);
        $slugChanged = $this->classroom->wasChanged('slug');
        $this->classroom->setPrice($this->price, $this->currency);

        $this->title = $this->classroom->title;

        session()->flash('success_visibility', match (true) {
            $typeChanged && $this->isPublic => 'Class saved. It is now public: anyone can find and join it.',
            $typeChanged => 'Class saved. It is now private: only people you invite can join.',
            default => 'Class saved.',
        });

        // Move to the new address (the old one would redirect here anyway).
        if ($slugChanged) {
            $this->redirect($this->classroom->url() . '?tab=settings', navigate: true);
        }
    }

    #[Computed]
    public function attendees()
    {
        return $this->classroom->users()->orderBy('name')->orderBy('email')->get();
    }

    /**
     * Turns whatever is in the box into chips. Accepts one address or a pasted list
     * separated by commas, semicolons, spaces or newlines.
     */
    public function stageEmails(): void
    {
        $this->resetValidation('inviteInput');

        $candidates = preg_split('/[\s,;]+/', $this->inviteInput, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $rejected = [];

        foreach ($candidates as $candidate) {
            $email = strtolower(trim($candidate));

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $rejected[] = $candidate;

                continue;
            }

            if (! in_array($email, $this->inviteEmails, true)) {
                $this->inviteEmails[] = $email;
            }
        }

        $this->inviteInput = implode(' ', $rejected);

        if ($rejected) {
            $this->addError('inviteInput', count($rejected) === 1
                ? '"' . $rejected[0] . '" is not a valid email address.'
                : 'These are not valid email addresses: ' . implode(', ', $rejected) . '.');
        }
    }

    public function removeEmail(string $email): void
    {
        $this->inviteEmails = array_values(array_filter(
            $this->inviteEmails,
            fn ($staged) => $staged !== $email
        ));
    }

    public function sendInvites(): void
    {
        abort_unless($this->classroom->isAdministeredBy(auth()->user()), 403, 'You do not manage this class.');

        // Anything still being typed counts as one more address.
        if (trim($this->inviteInput) !== '') {
            $this->stageEmails();
        }

        if (! $this->inviteEmails) {
            $this->addError('inviteInput', 'Enter at least one email address to invite.');

            return;
        }

        $counts = ['added' => 0, 'invited' => 0, 'already' => 0];

        foreach ($this->inviteEmails as $email) {
            $result = $this->classroom->inviteByEmail($email, auth()->user());
            $counts[$result['status']]++;
        }

        $this->reset('inviteEmails', 'inviteInput');
        unset($this->attendees);

        $parts = [];
        if ($counts['added']) {
            $parts[] = $counts['added'] . ' existing ' . str('member')->plural($counts['added']) . ' added';
        }
        if ($counts['invited']) {
            $parts[] = $counts['invited'] . ' ' . str('invitation')->plural($counts['invited']) . ' sent';
        }
        if ($counts['already']) {
            $parts[] = $counts['already'] . ' already in this class';
        }

        session()->flash('success_attendee', ucfirst(implode(', ', $parts)) . '.');
    }

    #[Computed]
    public function classCourses()
    {
        return $this->classroom->courses()->withCount('modules')->get();
    }

    /**
     * Per-person standing on every course in this class, keyed "courseId-userId" so
     * the roster below renders without a query per row.
     */
    #[Computed]
    public function enrollments()
    {
        return $this->classroom->courseEnrollments()
            ->with('completedBy')
            ->get()
            ->keyBy(fn ($enrollment) => $enrollment->course_id . '-' . $enrollment->user_id);
    }

    public function moveCourseUp($courseId): void
    {
        $this->authorizeManage();

        $this->classroom->moveCourse($courseId, -1);
        unset($this->classCourses);
    }

    public function moveCourseDown($courseId): void
    {
        $this->authorizeManage();

        $this->classroom->moveCourse($courseId, 1);
        unset($this->classCourses);
    }

    /** Show the per-course roster for one course at a time. */
    public function toggleRoster($courseId): void
    {
        $this->rosterCourseId = (int) $this->rosterCourseId === (int) $courseId ? null : (int) $courseId;
    }

    /**
     * Excuse someone from a single course of this class, or put them back. The course
     * disappears from their dashboard; the rest of the class is untouched.
     */
    public function toggleCourseAccess($courseId, $userId): void
    {
        $this->authorizeManage();
        $this->authorizeCoursePair($courseId, $userId);

        $enrollment = $this->classroom->enrollmentFor($courseId, $userId);
        $enrollment->removed_at = $enrollment->isRemoved() ? null : now();
        $enrollment->save();

        unset($this->enrollments);

        session()->flash('success_course', $enrollment->isRemoved()
            ? 'Removed from this course. The rest of the class is unchanged.'
            : 'Access to this course restored.');
    }

    /** Sign a course off as finished for one person, or undo that. */
    public function toggleCourseCompleted($courseId, $userId): void
    {
        $this->authorizeManage();
        $this->authorizeCoursePair($courseId, $userId);

        $enrollment = $this->classroom->enrollmentFor($courseId, $userId);
        $completing = ! $enrollment->isCompleted();

        $enrollment->completed_at = $completing ? now() : null;
        $enrollment->completed_by = $completing ? auth()->id() : null;
        $enrollment->save();

        unset($this->enrollments);

        session()->flash('success_course', $completing
            ? 'Course marked as completed.'
            : 'Completion cleared.');
    }

    /** Promote a student to a subsequent course, whether or not they finished the previous one. */
    public function promoteAttendee($courseId, $userId): void
    {
        $this->authorizeManage();
        $this->authorizeCoursePair($courseId, $userId);

        if (! $this->classroom->canPromoteStudent($courseId, $userId)) {
            session()->flash('error_course', 'Cannot promote: student is already promoted or this course needs no promotion.');
            return;
        }

        $this->classroom->promoteStudent($courseId, $userId, auth()->user());
        unset($this->enrollments);

        session()->flash('success_course', 'Student promoted to course successfully.');
    }

    public function promoteStudent($courseId, $userId): void
    {
        $this->promoteAttendee($courseId, $userId);
    }

    /** Demote / revoke a student's promotion to a course. */
    public function demoteAttendee($courseId, $userId): void
    {
        $this->authorizeManage();
        $this->authorizeCoursePair($courseId, $userId);

        $this->classroom->demoteStudent($courseId, $userId);
        unset($this->enrollments);

        session()->flash('success_course', 'Student promotion revoked.');
    }

    public function demoteStudent($courseId, $userId): void
    {
        $this->demoteAttendee($courseId, $userId);
    }

    private function authorizeManage(): void
    {
        abort_unless($this->classroom->isAdministeredBy(auth()->user()), 403, 'You do not manage this class.');
    }

    /** Guards against a forged id naming a course or person outside this class. */
    private function authorizeCoursePair($courseId, $userId): void
    {
        abort_unless($this->classroom->courses()->whereKey($courseId)->exists(), 404, 'That course is not in this class.');
        abort_unless($this->classroom->hasMember($userId), 404, 'That person is not in this class.');
    }

    public function addAttendee()
    {
        $this->validateOnly('attendee_id');
        // Added by the admin: a seat, so a paid class is unlocked for them.
        $this->classroom->unlockFor($this->attendee_id);
        $this->reset('attendee_id');
        session()->flash('success_attendee', 'Attendee added successfully.');
    }

    public function removeAttendee($userId)
    {
        $this->authorizeManage();

        $this->classroom->users()->detach($userId);
        // Their per-course exclusions and sign-offs go with them, so re-adding
        // later starts clean rather than restoring stale decisions.
        $this->classroom->courseEnrollments()->where('user_id', $userId)->delete();

        unset($this->attendees, $this->enrollments);

        session()->flash('success_attendee', 'Attendee removed successfully.');
    }

    public function removeCourse($courseId)
    {
        $this->authorizeManage();

        $this->classroom->courses()->detach($courseId);
        $this->classroom->courseEnrollments()->where('course_id', $courseId)->delete();
        $this->classroom->resequenceCourses();

        if ((int) $this->rosterCourseId === (int) $courseId) {
            $this->rosterCourseId = null;
        }

        unset($this->classCourses, $this->enrollments);

        session()->flash('success_course', 'Course removed successfully.');
    }

    /** Soft delete the class; attendees and courses stay attached. */
    public function deleteClassroom()
    {
        abort_unless($this->classroom->isAdministeredBy(auth()->user()), 403, 'You do not manage this class.');

        $this->classroom->delete();

        session()->flash('success', 'Class deleted successfully.');

        return $this->redirect(route('classes.index'), navigate: true);
    }
}; ?>

<div style="display: flex; flex-direction: column; width: 100%; height: 100%; overflow-y: auto; background-color: rgb(var(--c-gray-50));">
    
    <!-- Header -->
    <div style="background: rgb(var(--c-white)); border-bottom: 1px solid rgb(var(--c-gray-200)); padding: 30px 40px;">
        <a href="{{ route('classes.index') }}" wire:navigate style="color: rgb(var(--c-indigo-600)); text-decoration: none; font-weight: 500; font-size: 13px; display: inline-flex; align-items: center; margin-bottom: 15px;">
            <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="margin-right: 4px;">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
            </svg>
            Back to Classes
        </a>
        <div style="display: flex; justify-content: space-between; align-items: flex-end;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 8px; flex-wrap: wrap;">
                    <h1 style="margin: 0; font-size: 28px; font-weight: 800; color: rgb(var(--c-gray-900));">{{ $classroom->title }}</h1>
                    @if($classroom->is_public)
                        <span class="badge" title="Anyone can find and join this class" style="display: inline-flex; align-items: center; gap: 5px; background-color: rgb(var(--c-emerald-50)); color: rgb(var(--c-emerald-700)); border: 1px solid rgb(var(--c-emerald-200));">
                            <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0zM3.6 9h16.8M3.6 15h16.8M12 3a15 15 0 010 18a15 15 0 010-18z"></path></svg>
                            Public
                        </span>
                    @else
                        <span class="badge" title="Only people you invite can join" style="display: inline-flex; align-items: center; gap: 5px; background-color: rgb(var(--c-gray-100)); color: rgb(var(--c-gray-600)); border: 1px solid rgb(var(--c-gray-200));">
                            <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                            Private
                        </span>
                    @endif
                </div>
                <div style="display: flex; gap: 15px; font-size: 13px; color: rgb(var(--c-gray-500)); align-items: center;">
                    <span style="display: flex; align-items: center; gap: 6px;">
                        <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                        </svg>
                        Admin: <strong>{{ $classroom->admin->name ?? 'None' }}</strong>
                    </span>
                    <span style="display: flex; align-items: center; gap: 6px;">
                        <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                        </svg>
                        Created {{ $classroom->created_at->format('M j, Y') }}
                    </span>
                </div>
            </div>
        </div>

        {{-- Tabs --}}
        <div role="tablist" aria-label="Class sections" style="display: flex; gap: 4px; margin: 22px 0 -31px; overflow-x: auto;">
            @foreach(['overview' => 'Overview', 'settings' => 'Settings'] as $key => $label)
                <button type="button" role="tab" wire:click="showTab('{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        style="padding: 10px 16px; border: none; background: none; cursor: pointer; font-size: 14px; font-family: inherit; white-space: nowrap;
                               font-weight: {{ $tab === $key ? '700' : '500' }};
                               color: {{ $tab === $key ? 'rgb(var(--c-indigo-600))' : 'rgb(var(--c-gray-500))' }};
                               border-bottom: 2px solid {{ $tab === $key ? 'rgb(var(--c-indigo-600))' : 'transparent' }};">
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>


    @if (session('success_visibility'))
        <div style="margin: 20px 40px -20px; background-color: rgb(var(--c-emerald-50)); color: rgb(var(--c-emerald-800)); padding: 12px 15px; border-radius: 8px; font-size: 13px; font-weight: 500; border: 1px solid rgb(var(--c-emerald-200));">
            {{ session('success_visibility') }}
        </div>
    @endif

    @if($tab === 'settings')
    <div style="padding: clamp(16px, 4vw, 40px); max-width: 44rem; width: 100%; display: grid; gap: 24px;">
        <x-class-edit-modal inline title="title" type="isPublic" :is-public="$isPublic" description="description" slug="slug" price="price" currency="currency" save="updateClass" cancel="cancelEditingClass" />

        <section aria-labelledby="danger-zone" style="background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-red-200)); border-radius: 12px; padding: clamp(18px, 3vw, 28px); display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
            <div>
                <h2 id="danger-zone" style="margin: 0 0 4px; font-size: 16px; font-weight: 700; color: rgb(var(--c-red-700));">Delete this class</h2>
                <p style="margin: 0; font-size: 13px; color: rgb(var(--c-gray-500));">Attendees lose access to its courses. The courses themselves are kept.</p>
            </div>
            <button type="button" wire:click="deleteClassroom"
                    wire:confirm="Delete &quot;{{ $classroom->title }}&quot;? Attendees will lose access to its courses."
                    style="display: inline-flex; align-items: center; gap: 6px; background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-red-300)); color: rgb(var(--c-red-600)); font-size: 13px; font-weight: 600; padding: 8px 14px; border-radius: 8px; cursor: pointer;">
                <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                </svg>
                Delete class
            </button>
        </section>
    </div>
    @else
    <div style="padding: clamp(16px, 4vw, 40px); display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: clamp(20px, 4vw, 40px);">
        
        <!-- Attendees Section -->
        <div>
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h2 style="margin: 0; font-size: 18px; font-weight: 700; color: rgb(var(--c-gray-900));">Class Attendees ({{ $this->attendees->count() }})</h2>
            </div>
            
            <div style="background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-200)); border-radius: 12px; padding: 25px; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                @if (session('success_attendee'))
                    <div style="background-color: rgb(var(--c-emerald-50)); color: rgb(var(--c-emerald-800)); padding: 12px 15px; border-radius: 8px; font-size: 13px; font-weight: 500; margin-bottom: 20px; border: 1px solid rgb(var(--c-emerald-200));">
                        {{ session('success_attendee') }}
                    </div>
                @endif
                
                <form wire:submit="sendInvites" style="margin-bottom: 30px;">
                    <label style="display: block; font-size: 13px; font-weight: 600; color: rgb(var(--c-gray-700)); margin-bottom: 6px;">Invite by email</label>

                    {{-- Chips plus a free-text box, so a pasted list of addresses works as well as one at a time. --}}
                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 6px; width: 100%; border: 1px solid rgb(var(--c-gray-300)); border-radius: 8px; padding: 8px; background: rgb(var(--c-white));">
                        @foreach($inviteEmails as $email)
                            <span style="display: inline-flex; align-items: center; gap: 6px; background: rgb(var(--c-indigo-50)); border: 1px solid rgb(var(--c-indigo-200)); color: rgb(var(--c-indigo-800)); border-radius: 9999px; padding: 4px 6px 4px 10px; font-size: 12px; font-weight: 600;">
                                {{ $email }}
                                <button type="button" wire:click="removeEmail('{{ $email }}')" title="Remove {{ $email }}"
                                        style="display: inline-flex; align-items: center; justify-content: center; width: 16px; height: 16px; border: none; border-radius: 9999px; background: rgb(var(--c-indigo-200)); color: rgb(var(--c-indigo-800)); font-size: 11px; line-height: 1; cursor: pointer;">&times;</button>
                            </span>
                        @endforeach

                        <input type="text" wire:model="inviteInput"
                               wire:keydown.enter.prevent="stageEmails"
                               wire:keydown.tab="stageEmails"
                               wire:blur="stageEmails"
                               placeholder="{{ $inviteEmails ? 'Add another…' : 'name@example.com, someone@else.com' }}"
                               style="flex: 1; min-width: 200px; border: none; outline: none; padding: 4px; font-size: 13px; color: rgb(var(--c-gray-900)); background: transparent;">
                    </div>

                    <p style="margin: 6px 0 0; font-size: 11px; color: rgb(var(--c-gray-500));">
                        Press Enter after each address. People without an account are emailed an invitation and join this class as soon as they finish signing up.
                    </p>
                    @error('inviteInput') <span style="color: rgb(var(--c-red-500)); font-size: 11px; display: block; margin-top: 4px;">{{ $message }}</span> @enderror

                    <button type="submit" class="btn-solve" style="background-color: #4F46E5; padding: 10px 20px; margin-top: 12px;">
                        <span wire:loading.remove wire:target="sendInvites">Send invites</span>
                        <span wire:loading wire:target="sendInvites">Sending…</span>
                    </button>
                </form>

                <div style="display: flex; flex-direction: column; gap: 10px; max-height: 400px; overflow-y: auto;">
                    @forelse($this->attendees as $attendee)
                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 15px; background: rgb(var(--c-gray-50)); border: 1px solid rgb(var(--c-gray-100)); border-radius: 8px;">
                            <div style="display: flex; align-items: center; gap: 12px;">
                                <div style="width: 36px; height: 36px; border-radius: 50%; background-color: {{ $attendee->isPendingInvite() ? 'rgb(var(--c-amber-100))' : 'rgb(var(--c-indigo-100))' }}; display: flex; align-items: center; justify-content: center; color: {{ $attendee->isPendingInvite() ? 'rgb(var(--c-amber-700))' : 'rgb(var(--c-indigo-700))' }}; font-weight: 700; font-size: 14px;">
                                    {{ strtoupper(substr($attendee->displayName(), 0, 1)) }}
                                </div>
                                <div>
                                    <p style="margin: 0; font-weight: 600; font-size: 14px; color: rgb(var(--c-gray-800)); display: flex; align-items: center; gap: 8px;">
                                        {{ $attendee->displayName() }}
                                        @if($attendee->isPendingInvite())
                                            <span style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: rgb(var(--c-amber-700)); background: rgb(var(--c-amber-100)); border: 1px solid rgb(var(--c-amber-200)); border-radius: 9999px; padding: 2px 8px;">Invited</span>
                                        @endif
                                    </p>
                                    <p style="margin: 0; font-size: 12px; color: rgb(var(--c-gray-500));">
                                        {{ $attendee->email }}@if($attendee->isPendingInvite()) · hasn't finished signing up @endif
                                    </p>
                                </div>
                            </div>
                            <button wire:click="removeAttendee({{ $attendee->id }})" wire:confirm="Are you sure you want to remove this attendee?" style="background: none; border: none; cursor: pointer; color: rgb(var(--c-red-500)); padding: 5px; opacity: 0.6; transition: opacity 0.2s;" onmouseover="this.style.opacity='1'" onmouseout="this.style.opacity='0.6'">
                                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                </svg>
                            </button>
                        </div>
                    @empty
                        <div style="text-align: center; padding: 30px; color: rgb(var(--c-gray-400)); font-size: 13px;">
                            No attendees added yet.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Courses Section -->
        <div>
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h2 style="margin: 0; font-size: 18px; font-weight: 700; color: rgb(var(--c-gray-900));">Class Courses ({{ $this->classCourses->count() }})</h2>
                <a href="{{ route('classes.courses.add', $classroom) }}" wire:navigate class="btn-solve" style="background-color: rgb(var(--c-emerald-500)); text-decoration: none; padding: 10px 18px; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; border-radius: 8px;">
                    <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    Add Course
                </a>
            </div>

            @if (session('success_course'))
                <div style="background-color: rgb(var(--c-emerald-50)); color: rgb(var(--c-emerald-800)); padding: 12px 15px; border-radius: 8px; font-size: 13px; font-weight: 500; margin-bottom: 15px; border: 1px solid rgb(var(--c-emerald-200));">
                    {{ session('success_course') }}
                </div>
            @endif

            @if (session('error_course'))
                <div style="background-color: rgb(var(--c-red-50)); color: rgb(var(--c-red-800)); padding: 12px 15px; border-radius: 8px; font-size: 13px; font-weight: 500; margin-bottom: 15px; border: 1px solid rgb(var(--c-red-200));">
                    {{ session('error_course') }}
                </div>
            @endif
            
            <div style="background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-200)); border-radius: 12px; padding: 25px; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                @if($this->classCourses->count() > 1)
                    <p style="margin: 0 0 12px; font-size: 12px; color: rgb(var(--c-gray-500));">
                        Courses appear to attendees in this order. Use the arrows to rearrange the syllabus.
                    </p>
                @endif

                <div style="display: flex; flex-direction: column; gap: 10px; max-height: 520px; overflow-y: auto;">
                    @forelse($this->classCourses as $course)
                        @php $rosterOpen = (int) $rosterCourseId === (int) $course->id; @endphp
                        <div wire:key="class-course-{{ $course->id }}" style="background: rgb(var(--c-gray-50)); border: 1px solid {{ $rosterOpen ? 'rgb(var(--c-indigo-200))' : 'rgb(var(--c-gray-100))' }}; border-radius: 8px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 15px;">
                                <div style="display: flex; align-items: center; gap: 12px; min-width: 0;">
                                    {{-- Reorder handles: first course can't go up, last can't go down. --}}
                                    <div style="display: flex; flex-direction: column; gap: 2px;">
                                        <button type="button" wire:click="moveCourseUp({{ $course->id }})" @disabled($loop->first) title="Move up"
                                                style="width: 22px; height: 18px; display: inline-flex; align-items: center; justify-content: center; background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-300)); border-radius: 4px; color: rgb(var(--c-gray-600)); font-size: 10px; line-height: 1; cursor: {{ $loop->first ? 'not-allowed' : 'pointer' }}; opacity: {{ $loop->first ? '0.4' : '1' }};">&uarr;</button>
                                        <button type="button" wire:click="moveCourseDown({{ $course->id }})" @disabled($loop->last) title="Move down"
                                                style="width: 22px; height: 18px; display: inline-flex; align-items: center; justify-content: center; background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-300)); border-radius: 4px; color: rgb(var(--c-gray-600)); font-size: 10px; line-height: 1; cursor: {{ $loop->last ? 'not-allowed' : 'pointer' }}; opacity: {{ $loop->last ? '0.4' : '1' }};">&darr;</button>
                                    </div>
                                    <div style="width: 36px; height: 36px; flex-shrink: 0; border-radius: 8px; background-color: rgb(var(--c-emerald-100)); display: flex; align-items: center; justify-content: center; color: rgb(var(--c-emerald-600));">
                                        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.232.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                                        </svg>
                                    </div>
                                    <div style="min-width: 0;">
                                        <p style="margin: 0; font-weight: 600; font-size: 14px; color: rgb(var(--c-gray-800));">{{ $course->title }}</p>
                                        <p style="margin: 0; font-size: 12px; color: rgb(var(--c-gray-500));">{{ $course->modules_count }} {{ str('Module')->plural($course->modules_count) }}</p>
                                    </div>
                                </div>
                                <div style="display: flex; align-items: center; gap: 10px; flex-shrink: 0;">
                                    <button type="button" wire:click="toggleRoster({{ $course->id }})"
                                            title="Manage who takes this course"
                                            style="display: inline-flex; align-items: center; gap: 5px; background: {{ $rosterOpen ? 'rgb(var(--c-indigo-50))' : 'rgb(var(--c-white))' }}; border: 1px solid {{ $rosterOpen ? 'rgb(var(--c-indigo-200))' : 'rgb(var(--c-gray-300))' }}; color: {{ $rosterOpen ? 'rgb(var(--c-indigo-800))' : 'rgb(var(--c-gray-600))' }}; font-size: 12px; font-weight: 600; padding: 6px 10px; border-radius: 6px; cursor: pointer;">
                                        <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                                        </svg>
                                        Learners
                                    </button>
                                    <a href="{{ $course->url() }}" style="color: rgb(var(--c-indigo-600)); font-size: 12px; font-weight: 600; text-decoration: none;">View</a>
                                    <button wire:click="removeCourse({{ $course->id }})" wire:confirm="Remove this course from the class? Everyone's completion marks for it here are cleared too." style="background: none; border: none; cursor: pointer; color: rgb(var(--c-red-500)); padding: 5px; opacity: 0.6; transition: opacity 0.2s;" onmouseover="this.style.opacity='1'" onmouseout="this.style.opacity='0.6'">
                                        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            {{-- Per-person standing on this one course: progression, promotions, completions --}}
                            @if($rosterOpen)
                                <div style="border-top: 1px solid rgb(var(--c-gray-200)); padding: 12px 15px; background: rgb(var(--c-white)); border-radius: 0 0 8px 8px;">
                                    @php
                                        $isFirst = $this->classroom->isFirstCourse($course->id);
                                        $prevCourse = $this->classroom->previousCourseFor($course->id);
                                        $nextCourse = $this->classroom->nextCourseFor($course->id);
                                    @endphp
                                    @forelse($this->attendees as $attendee)
                                        @php
                                            $enrollment = $this->enrollments->get($course->id . '-' . $attendee->id);
                                            $isRemoved = (bool) $enrollment?->isRemoved();
                                            $isCompleted = (bool) $enrollment?->isCompleted();
                                            $isPromoted = (bool) $enrollment?->isPromoted();
                                            $canPromote = $this->classroom->canPromoteStudent($course->id, $attendee->id);
                                            $prevFinished = ! $prevCourse || $this->classroom->isCourseFinishedFor($prevCourse, $attendee);
                                            $canPromoteToNext = $nextCourse && $this->classroom->canPromoteStudent($nextCourse->id, $attendee->id);
                                        @endphp
                                        <div wire:key="roster-{{ $course->id }}-{{ $attendee->id }}" style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; padding: 10px 0; {{ $loop->last ? '' : 'border-bottom: 1px solid rgb(var(--c-gray-100));' }}">
                                            <div style="min-width: 0; opacity: {{ $isRemoved ? '0.55' : '1' }};">
                                                <p style="margin: 0; font-size: 13px; font-weight: 600; color: rgb(var(--c-gray-800)); display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                                    {{ $attendee->displayName() }}
                                                    @if($isFirst)
                                                        <span style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: rgb(var(--c-blue-700)); background: rgb(var(--c-blue-50)); border: 1px solid rgb(var(--c-blue-200)); border-radius: 9999px; padding: 2px 8px;">First Course</span>
                                                    @elseif($isPromoted)
                                                        <span style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: rgb(var(--c-violet-700)); background: rgb(var(--c-violet-50)); border: 1px solid rgb(var(--c-violet-200)); border-radius: 9999px; padding: 2px 8px;">Promoted</span>
                                                    @else
                                                        <span style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: rgb(var(--c-gray-500)); background: rgb(var(--c-gray-100)); border: 1px solid rgb(var(--c-gray-200)); border-radius: 9999px; padding: 2px 8px;">Locked</span>
                                                    @endif
                                                    @if($isCompleted)
                                                        <span style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: rgb(var(--c-emerald-700)); background: rgb(var(--c-emerald-50)); border: 1px solid rgb(var(--c-emerald-200)); border-radius: 9999px; padding: 2px 8px;">Completed</span>
                                                    @endif
                                                    @if($isRemoved)
                                                        <span style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: rgb(var(--c-red-700)); background: rgb(var(--c-red-50)); border: 1px solid rgb(var(--c-red-200)); border-radius: 9999px; padding: 2px 8px;">Removed</span>
                                                    @endif
                                                </p>
                                                <p style="margin: 3px 0 0; font-size: 11px; color: rgb(var(--c-gray-500));">
                                                    @if($isCompleted)
                                                        Signed off {{ $enrollment->completed_at->format('M j, Y') }}@if($enrollment->completedBy) by {{ $enrollment->completedBy->displayName() }}@endif
                                                    @elseif($isRemoved)
                                                        No longer takes this course
                                                    @elseif(! $isFirst && ! $isPromoted)
                                                        @if(! $prevFinished)
                                                            Has not finished "{{ $prevCourse->title }}" yet · Can still be promoted
                                                        @else
                                                            Finished previous course · Ready for promotion
                                                        @endif
                                                    @elseif($isPromoted && $enrollment?->promoted_at)
                                                        Promoted {{ $enrollment->promoted_at->format('M j, Y') }}@if($enrollment->promotedBy) by {{ $enrollment->promotedBy->displayName() }}@endif
                                                    @else
                                                        {{ $attendee->email }}
                                                    @endif
                                                </p>
                                            </div>
                                            <div style="display: flex; align-items: center; gap: 6px; flex-shrink: 0; flex-wrap: wrap;">
                                                {{-- Promotion controls --}}
                                                @if(! $isFirst)
                                                    @if($isPromoted)
                                                        <button type="button" wire:click="demoteAttendee({{ $course->id }}, {{ $attendee->id }})"
                                                                title="Revoke promotion to this course"
                                                                style="display: inline-flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 600; padding: 5px 10px; border-radius: 6px; cursor: pointer; background: rgb(var(--c-violet-50)); border: 1px solid rgb(var(--c-violet-200)); color: rgb(var(--c-violet-700));">
                                                            Demote
                                                        </button>
                                                    @else
                                                        <button type="button" wire:click="promoteAttendee({{ $course->id }}, {{ $attendee->id }})"
                                                                @disabled(! $canPromote)
                                                                @if($canPromote && ! $prevFinished) wire:confirm="{{ $attendee->displayName() }} has not finished &quot;{{ $prevCourse->title }}&quot; yet. Promote them to &quot;{{ $course->title }}&quot; anyway?" @endif
                                                                title="{{ $prevFinished ? 'Promote to this course' : 'Promote even though the previous course is not finished' }}"
                                                                style="display: inline-flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 600; padding: 5px 10px; border-radius: 6px; cursor: {{ $canPromote ? 'pointer' : 'not-allowed' }}; background: {{ $canPromote ? '#2563EB' : 'rgb(var(--c-gray-100))' }}; border: 1px solid {{ $canPromote ? 'rgb(var(--c-blue-700))' : 'rgb(var(--c-gray-300))' }}; color: {{ $canPromote ? 'white' : 'rgb(var(--c-gray-400))' }}; opacity: {{ $canPromote ? '1' : '0.6' }};">
                                                            Promote
                                                        </button>
                                                    @endif
                                                @endif

                                                {{-- Quick promote to next course shortcut --}}
                                                @if($canPromoteToNext)
                                                    <button type="button" wire:click="promoteAttendee({{ $nextCourse->id }}, {{ $attendee->id }})"
                                                            @unless($this->classroom->isCourseFinishedFor($course, $attendee)) wire:confirm="{{ $attendee->displayName() }} has not finished &quot;{{ $course->title }}&quot; yet. Promote them to &quot;{{ $nextCourse->title }}&quot; anyway?" @endunless
                                                            title="Promote to {{ $nextCourse->title }}"
                                                            style="display: inline-flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 600; padding: 5px 10px; border-radius: 6px; cursor: pointer; background: #4F46E5; border: 1px solid rgb(var(--c-indigo-700)); color: white;">
                                                        Promote to Next &rarr;
                                                    </button>
                                                @endif

                                                <button type="button" wire:click="toggleCourseCompleted({{ $course->id }}, {{ $attendee->id }})"
                                                        title="{{ $isCompleted ? 'Clear completion' : 'Mark this course completed for ' . $attendee->displayName() }}"
                                                        style="display: inline-flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 600; padding: 5px 10px; border-radius: 6px; cursor: pointer;
                                                               background: {{ $isCompleted ? 'rgb(var(--c-emerald-50))' : 'rgb(var(--c-white))' }};
                                                               border: 1px solid {{ $isCompleted ? 'rgb(var(--c-emerald-200))' : 'rgb(var(--c-gray-300))' }};
                                                               color: {{ $isCompleted ? 'rgb(var(--c-emerald-700))' : 'rgb(var(--c-gray-600))' }};">
                                                    <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path>
                                                    </svg>
                                                    {{ $isCompleted ? 'Completed' : 'Mark done' }}
                                                </button>
                                                <button type="button" wire:click="toggleCourseAccess({{ $course->id }}, {{ $attendee->id }})"
                                                        @if(! $isRemoved) wire:confirm="Remove {{ $attendee->displayName() }} from &quot;{{ $course->title }}&quot;? They stay in the class and keep its other courses." @endif
                                                        title="{{ $isRemoved ? 'Give this course back' : 'Remove from this course only' }}"
                                                        style="display: inline-flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 600; padding: 5px 10px; border-radius: 6px; cursor: pointer;
                                                               background: {{ $isRemoved ? 'rgb(var(--c-indigo-50))' : 'rgb(var(--c-white))' }};
                                                               border: 1px solid {{ $isRemoved ? 'rgb(var(--c-indigo-200))' : 'rgb(var(--c-red-200))' }};
                                                               color: {{ $isRemoved ? 'rgb(var(--c-indigo-800))' : 'rgb(var(--c-red-600))' }};">
                                                    {{ $isRemoved ? 'Restore' : 'Remove' }}
                                                </button>
                                            </div>
                                        </div>
                                    @empty
                                        <div style="text-align: center; padding: 15px; color: rgb(var(--c-gray-400)); font-size: 12px;">
                                            No attendees in this class yet.
                                        </div>
                                    @endforelse
                                </div>
                            @endif
                        </div>
                    @empty
                        <div style="text-align: center; padding: 30px; color: rgb(var(--c-gray-400)); font-size: 13px;">
                            No courses added yet. <a href="{{ route('classes.courses.add', $classroom) }}" wire:navigate style="color: rgb(var(--c-emerald-500)); font-weight: 600;">Add one now →</a>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

    </div>
    @endif
</div>
