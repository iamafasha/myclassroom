<?php 
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.app')] class extends Component
{
    use WithFileUploads;

    public $moduleContent;

    public $scoringPivotId = null;

    public array $scoreInputs = [];

    /** Exercise submission state, keyed by content_module_content pivot id. */
    public array $submissionLinks = [];

    public array $submissionFiles = [];

    /** The block whose form is open inline on this page, if any. */
    public $editingContentId = null;

    /** The block just removed, kept restorable until the undo notice goes away. */
    public $removedContentId = null;

    /** A new block being filled in on the page: its type, and the block it goes after ('end' for last). */
    public $addingType = null;

    public $addingAfter = null;

    /**
     * The one PDF block in this lesson to reopen where this reader left off, as
     * ['content_id' => …, 'position' => page + fraction], or null. Only one, the most
     * recently read, since every PDF scrolls the same pane. Skipped when they had barely
     * started or had reached the end, so it opens at the top instead.
     */
    #[\Livewire\Attributes\Computed]
    public function pdfResumePoint(): ?array
    {
        $pdfBlocks = $this->moduleContent->contents
            ->filter(fn ($content) => $content->contentable instanceof \App\Models\PdfNotesContent)
            ->keyBy('id');

        if ($pdfBlocks->isEmpty()) {
            return null;
        }

        $saved = \App\Models\ContentPosition::where('user_id', auth()->id())
            ->whereIn('content_id', $pdfBlocks->keys())
            ->latest('updated_at')
            ->first();

        if (! $saved) {
            return null;
        }

        $pdf = $pdfBlocks[$saved->content_id]->contentable;
        $firstPage = $pdf->start_position ? (int) $pdf->start_position : 1;
        $lastPage = $pdf->end_position ? (int) $pdf->end_position : ($saved->total ? (int) $saved->total : null);

        $barelyStarted = $saved->position < $firstPage + 0.15;
        $atTheEnd = $lastPage && $saved->position >= $lastPage + 0.85;

        return $barelyStarted || $atTheEnd ? null : ['content_id' => $saved->content_id, 'position' => $saved->position];
    }

    public function mount($moduleContent)
    {
        $this->moduleContent = \App\Models\ModuleContent::findOrFail($moduleContent);

        $course = $this->moduleContent->module?->course;
        abort_unless(
            $course && \App\Models\Course::visibleTo(auth()->user())->whereKey($course->id)->exists(),
            403,
            'This content belongs to a course you do not have access to.'
        );

        // Removals nobody undid in time are finished off on the next visit.
        $this->moduleContent->purgeRemovedBlocks(60);

        foreach ($this->moduleContent->contents as $content) {
            if (!$content->pivot->is_exercise) {
                continue;
            }

            $answer = $content->pivot->exerciseAnswerFor(auth()->user());
            $this->submissionLinks[$content->pivot->id] = $answer->submission_link ?? '';
        }
    }

    public function submitExercise($pivotId)
    {
        $this->authorizeUnlocked();

        $pivot = \App\Models\ContentModuleContent::where('module_content_id', $this->moduleContent->id)
            ->whereKey($pivotId)
            ->whereNull('removed_at')
            ->firstOrFail();

        $this->validate([
            "submissionLinks.$pivotId" => 'nullable|url',
            "submissionFiles.$pivotId" => 'nullable|file|max:51200',
        ], [
            "submissionLinks.$pivotId.url" => 'Please enter a valid URL.',
            "submissionFiles.$pivotId.max" => 'The file must be 50MB or smaller.',
        ]);

        $link = trim((string) ($this->submissionLinks[$pivotId] ?? ''));
        $file = $this->submissionFiles[$pivotId] ?? null;

        if ($link === '' && !$file) {
            $this->addError("submission.$pivotId", 'Please provide an answer link or upload a file before submitting.');
            return;
        }

        $answer = \App\Models\ContentExerciseAnswer::firstOrNew([
            'user_id' => auth()->id(),
            'content_module_content_id' => $pivot->id,
        ]);

        if ($link !== '') {
            $answer->submission_link = $link;
        }

        if ($file) {
            $answer->submission_file_path = $file->store('exercise_submissions', 'public');
        }

        $answer->save();

        $this->moduleContent->markCompletedFor(auth()->user());

        unset($this->submissionFiles[$pivotId]);
        $this->moduleContent->load('contents');
    }

    public function openScoring($pivotId)
    {
        $this->authorizeManage();

        $this->scoringPivotId = $pivotId;
        $this->scoreInputs = [];

        foreach ($this->scoringRows as $row) {
            $parts = explode('/', $row['answer']->score ?? '');
            $this->scoreInputs[$row['user']->id] = [
                'obtained' => $parts[0] ?? '',
                'total' => $parts[1] ?? '',
            ];
        }
    }

    public function closeScoring()
    {
        $this->scoringPivotId = null;
        $this->scoreInputs = [];
    }

    public function saveScores()
    {
        $this->authorizeManage();

        $pivot = $this->scoringPivot;

        if (!$pivot) {
            return;
        }

        foreach ($this->scoreInputs as $userId => $input) {
            $obtained = trim((string) ($input['obtained'] ?? ''));
            $total = trim((string) ($input['total'] ?? ''));

            $answer = \App\Models\ContentExerciseAnswer::where('user_id', $userId)
                ->where('content_module_content_id', $pivot->id)
                ->first();

            if ($obtained === '') {
                if ($answer && $answer->score !== null) {
                    $answer->score = null;
                    $answer->save();
                }
                continue;
            }

            $answer ??= new \App\Models\ContentExerciseAnswer([
                'user_id' => $userId,
                'content_module_content_id' => $pivot->id,
            ]);

            $answer->score = $total === '' ? $obtained : $obtained . '/' . $total;
            $answer->save();
        }

        $this->closeScoring();
    }

    public function getScoringPivotProperty()
    {
        // Public properties can be set from the browser, so re-check ownership here.
        return $this->scoringPivotId && $this->canManage
            ? \App\Models\ContentModuleContent::find($this->scoringPivotId)
            : null;
    }

    public function getScoringRowsProperty()
    {
        $pivot = $this->scoringPivot;

        if (!$pivot) {
            return collect();
        }

        $answers = $pivot->exerciseAnswers()->get()->keyBy('user_id');

        return $this->participants($answers->keys())->map(fn ($user) => [
            'user' => $user,
            'answer' => $answers->get($user->id),
        ])->values();
    }

    private function participants($extraUserIds)
    {
        $course = $this->moduleContent->module?->course;

        $classroomUserIds = $course
            ? \App\Models\User::whereHas('classrooms', fn ($q) => $q->whereHas(
                'courses',
                fn ($q2) => $q2->where('courses.id', $course->id)
            ))->pluck('id')
            : collect();

        $ids = $classroomUserIds->merge($extraUserIds)->push(auth()->id())->filter()->unique();

        // No classroom links yet: fall back to every user so submissions are still scoreable.
        if ($classroomUserIds->isEmpty()) {
            return \App\Models\User::orderBy('name')->get();
        }

        return \App\Models\User::whereIn('id', $ids)->orderBy('name')->get();
    }

    #[\Livewire\Attributes\Computed]
    public function canManage()
    {
        return (bool) $this->moduleContent?->module?->course?->isManagedBy(auth()->user());
    }

    /**
     * The next lesson in the course: the following content in this module,
     * or the first content of the next module once this module runs out.
     */
    #[\Livewire\Attributes\Computed]
    public function nextModuleContent()
    {
        $module = $this->moduleContent?->module;

        if (! $module) {
            return null;
        }

        $next = \App\Models\ModuleContent::where('module_id', $module->id)
            ->where(function ($query) {
                $query->where('sort_order', '>', $this->moduleContent->sort_order)
                    ->orWhere(function ($tie) {
                        $tie->where('sort_order', $this->moduleContent->sort_order)
                            ->where('id', '>', $this->moduleContent->id);
                    });
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();

        if ($next) {
            return $next;
        }

        $nextModule = \App\Models\Module::where('course_id', $module->course_id)
            ->where(function ($query) use ($module) {
                $query->where('sort_order', '>', $module->sort_order)
                    ->orWhere(function ($tie) use ($module) {
                        $tie->where('sort_order', $module->sort_order)
                            ->where('id', '>', $module->id);
                    });
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();

        return $nextModule?->moduleContents()->first();
    }

    /** Editing contents, ordering them and reading everyone's submissions is the owner's job. */
    private function authorizeManage()
    {
        abort_unless($this->canManage, 403, 'Only the course owner can manage this content.');
    }

    /**
     * Removes this lesson and everything inside it. Pivot rows — and with them any exercise
     * answers — go with the module content through the schema's cascades.
     */
    /** Ticks the lesson done (or undoes it) in place, so a playing video or open PDF carries on. */
    public function toggleComplete()
    {
        $this->authorizeUnlocked();

        $this->moduleContent->toggleCompletedFor(auth()->user());
    }

    /** Behind the paywall for the reader: the page shows how to unlock it instead of the blocks. */
    #[\Livewire\Attributes\Computed]
    public function isLocked(): bool
    {
        return $this->moduleContent->isLockedFor(auth()->user());
    }

    /** The paid classes the reader can buy this lesson's course through. */
    #[\Livewire\Attributes\Computed]
    public function unlockClassrooms()
    {
        return $this->moduleContent->module->course->classroomsToUnlockFor(auth()->user());
    }

    private function authorizeUnlocked(): void
    {
        abort_if($this->isLocked, 403, 'This lesson is locked.');
    }

    /** Owner only: let people in a paid class open this lesson before paying. */
    public function toggleFreePreview(): void
    {
        $this->authorizeManage();

        $this->moduleContent->is_free_preview = ! $this->moduleContent->is_free_preview;
        $this->moduleContent->save();
    }

    public function deleteModuleContent()
    {
        $this->authorizeManage();

        $module = $this->moduleContent->module;

        foreach ($this->moduleContent->contents as $content) {
            $content->contentable?->delete();
            $content->delete();
        }

        $this->moduleContent->delete();

        return $module
            ? redirect()->to($module->url())
            : redirect()->route('dashboard');
    }

    /**
     * Removes a single block from this content, leaving the content and its other blocks
     * in place. The block is only hidden at first so the owner can undo; it is purged when
     * the undo notice closes, when another block is removed, or on the next visit.
     */
    public function deleteContentItem($contentId)
    {
        $this->authorizeManage();

        $pivot = \App\Models\ContentModuleContent::where('module_content_id', $this->moduleContent->id)
            ->where('content_id', $contentId)
            ->whereNull('removed_at')
            ->first();

        if (! $pivot) {
            return;
        }

        $this->moduleContent->purgeRemovedBlocks();

        $pivot->removed_at = now();
        $pivot->save();

        $this->removedContentId = (int) $contentId;
        if ((int) $this->editingContentId === (int) $contentId) {
            $this->editingContentId = null;
        }

        $this->moduleContent->load('contents');
    }

    public function undoDeleteContentItem()
    {
        $this->authorizeManage();

        if ($this->removedContentId) {
            \App\Models\ContentModuleContent::where('module_content_id', $this->moduleContent->id)
                ->where('content_id', $this->removedContentId)
                ->whereNotNull('removed_at')
                ->update(['removed_at' => null]);
        }

        $this->removedContentId = null;
        $this->moduleContent->load('contents');
    }

    /** The undo notice closed: the removal is final. A notice for an older removal is ignored. */
    public function purgeRemovedItems($contentId = null)
    {
        $this->authorizeManage();

        if ($contentId !== null && (int) $contentId !== (int) $this->removedContentId) {
            return;
        }

        $this->moduleContent->purgeRemovedBlocks();
        $this->removedContentId = null;
    }

    /** Drag-and-drop reordering sends the whole new order at once. */
    public function reorderContentItems($contentIds)
    {
        $this->authorizeManage();

        $this->moduleContent->reorderBlocks((array) $contentIds);
        $this->moduleContent->load('contents');
    }

    /**
     * Adds a block from a pasted link or text: the type is picked from what was pasted.
     * `$afterContentId` places it after that block; null adds it at the end.
     */
    public function addFromPaste($text, $afterContentId = null)
    {
        $this->authorizeManage();

        $text = trim((string) $text);

        if ($text === '') {
            return;
        }

        if (preg_match('~^https?://\S+$~i', $text)) {
            // Returned rather than thrown, so the inserter that sent it shows the message.
            if (strlen($text) > 255 || filter_var($text, FILTER_VALIDATE_URL) === false) {
                return strlen($text) > 255 ? 'That link is too long to save.' : 'That link doesn\'t look valid.';
            }

            $contentable = \App\Support\QuickBlock::fromUrl($text);
            $label = $contentable->name ?? null;
        } else {
            $contentable = \App\Support\QuickBlock::fromText($text);
            $label = null;
        }

        $content = \App\Support\QuickBlock::attach($this->moduleContent, $contentable, $afterContentId, $label);
        $this->moduleContent->refresh()->load('contents');
        $this->dispatch('block-added', contentId: $content->id);

        return null;
    }

    /** Adds a block from a file the owner just uploaded (dropped or picked). */
    public function addFromFile($fileId, $afterContentId = null)
    {
        $this->authorizeManage();

        $file = \App\Models\File::ownedBy(auth()->user())->findOrFail($fileId);

        $contentable = \App\Support\QuickBlock::fromFile($file);
        $content = \App\Support\QuickBlock::attach($this->moduleContent, $contentable, $afterContentId, \App\Support\QuickBlock::labelForFile($file));
        $this->moduleContent->refresh()->load('contents');
        $this->dispatch('block-added', contentId: $content->id);
    }

    /** Title and start date save straight from the page, on phones as well as desktop. */
    public function saveDetails($label, $studyAt)
    {
        $this->authorizeManage();

        $validated = \Illuminate\Support\Facades\Validator::make(
            ['label' => trim((string) $label), 'studyAt' => $studyAt ?: null],
            ['label' => 'required|string|max:255', 'studyAt' => 'nullable|date'],
            ['label.required' => 'The title can\'t be empty.']
        )->validate();

        $this->moduleContent->label = $validated['label'];
        $this->moduleContent->study_at = $validated['studyAt'];
        $this->moduleContent->save();

        return true;
    }

    public function editContentItem($contentId)
    {
        $this->authorizeManage();

        $this->editingContentId = $this->moduleContent->contents->contains('id', $contentId) ? (int) $contentId : null;
        $this->addingType = null;
        $this->addingAfter = null;
    }

    /** Opens the form for a new block of `$type` where it will appear, after `$afterContentId` or at the end. */
    public function startAdding($type, $afterContentId = null)
    {
        $this->authorizeManage();

        if (! in_array($type, ['note', 'pdf', 'video', 'image', 'link', 'quiz', 'live', 'session'], true)) {
            return;
        }

        $this->addingType = $type;
        $this->addingAfter = $afterContentId ? (int) $afterContentId : 'end';
        $this->editingContentId = null;
    }

    #[\Livewire\Attributes\On('content-editor-closed')]
    public function closeEditor()
    {
        $this->editingContentId = null;
        $this->addingType = null;
        $this->addingAfter = null;
        $this->moduleContent->refresh()->load('contents');
    }

    public function moveContentItemUp($contentId)
    {
        $this->authorizeManage();

        $this->reorderContentItem($contentId, -1);
    }

    public function moveContentItemDown($contentId)
    {
        $this->authorizeManage();

        $this->reorderContentItem($contentId, 1);
    }

    private function reorderContentItem($contentId, $direction)
    {
        $items = $this->moduleContent->contents()->get();
        foreach ($items as $i => $item) {
            $this->moduleContent->contents()->updateExistingPivot($item->id, ['sort_order' => $i]);
        }

        $items = $this->moduleContent->contents()->get();
        $index = $items->search(fn ($c) => $c->id == $contentId);
        $targetIndex = $index === false ? null : $index + $direction;

        if ($index !== false && $targetIndex !== null && $targetIndex >= 0 && $targetIndex < $items->count()) {
            $current = $items[$index];
            $target = $items[$targetIndex];

            $this->moduleContent->contents()->updateExistingPivot($current->id, ['sort_order' => $targetIndex]);
            $this->moduleContent->contents()->updateExistingPivot($target->id, ['sort_order' => $index]);
        }

        $this->moduleContent->load('contents');
    }
}
?>

<div class="panel-list content-read" style="width: 100%; padding: 40px; overflow-y: auto;">
    <style>
        /* An image must not overflow its column; declared before the mobile
           block below so the full-bleed overrides there win the cascade. */
        .content-read .cs-image img {
            display: block;
            max-width: 100%;
            height: auto;
            margin: 0 auto;
            border-radius: 8px;
        }

        .content-read .cs-block + .cs-block { margin-top: 30px; padding-top: 30px; border-top: 1px solid rgb(var(--c-gray-200)); }
        /* The "+" inserter takes the place of the divider between blocks. */
        .content-read .cs-block:has(> .bi-between) + .cs-block { margin-top: 0; }
        .content-read .cs-block > .bi-between { margin: 18px 0 -12px; }
        .content-read .cs-block--dragging { opacity: .4; }
        .content-read .cs-drag-handle {
            width: 24px; height: 28px; display: inline-flex; align-items: center; justify-content: center;
            border: 0; border-radius: 6px; background: transparent; color: rgb(var(--c-gray-400)); cursor: grab; padding: 0;
        }
        .content-read .cs-drag-handle:hover, .content-read .cs-drag-handle:focus-visible { background: rgb(var(--c-gray-100)); color: rgb(var(--c-gray-700)); }
        .content-read .cs-drag-handle:active { cursor: grabbing; }
        .content-read .cs-editable { cursor: text; border-radius: 6px; margin: -6px; padding: 6px; transition: background .15s ease; }
        .content-read .cs-editable:hover { background: rgb(var(--c-gray-50)); box-shadow: inset 0 0 0 1px rgb(var(--c-gray-200)); }
        /* A class, not an inline style: x-show clears an inline display when it shows the row. */
        .content-read .cs-title-row { display: flex; align-items: flex-start; gap: 8px; }
        .content-read .cs-title-edit {
            margin-top: 6px; width: 30px; height: 30px; flex-shrink: 0; border-radius: 6px; border: 1px solid transparent;
            background: transparent; color: rgb(var(--c-gray-400)); cursor: pointer; display: inline-flex; align-items: center; justify-content: center;
        }
        .content-read .cs-title-edit:hover { border-color: rgb(var(--c-gray-200)); background: rgb(var(--c-gray-50)); color: rgb(var(--c-indigo-600)); }
        .content-read .cs-details { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px; margin-top: 4px; }
        .content-read .cs-details-field { display: flex; flex-direction: column; gap: 4px; flex: 1; min-width: 180px; font-size: 12px; font-weight: 600; color: rgb(var(--c-gray-700)); }
        .content-read .cs-details-field em { font-style: normal; font-weight: 400; color: rgb(var(--c-gray-500)); }
        .content-read .cs-details-field input { font: inherit; font-size: 16px; font-weight: 500; padding: 8px 10px; border: 1px solid rgb(var(--c-gray-300)); border-radius: 6px; outline: none; }
        .content-read .cs-details-field input:focus { border-color: rgb(var(--c-indigo-500)); box-shadow: 0 0 0 3px rgba(99, 102, 241, .15); }
        .cs-undo {
            position: fixed; left: 50%; bottom: 24px; transform: translateX(-50%); z-index: 60;
            display: flex; align-items: center; gap: 14px;
            background: rgb(var(--s-gray-900)); color: #F9FAFB; padding: 10px 14px 10px 18px; border-radius: 10px;
            box-shadow: 0 10px 25px -5px rgba(0,0,0,.3); font-size: 14px;
        }
        .cs-undo button { background: transparent; border: 0; color: #A5B4FC; font: inherit; font-weight: 700; cursor: pointer; padding: 2px 4px; }

        /* "Mark as Completed" and "Next" float as a compact pair in the bottom-right
           corner of the reading pane while the lesson scrolls, on phone and desktop
           alike. The bar itself is transparent and lets clicks through, so only the
           two buttons sit over the content.
           Browsers measure a sticky offset from inside the scroller's padding, and
           the reading pane has 40px bottom padding at every size: bottom: -24px
           leaves the pair 16px off the pane's bottom edge (above the phone nav). */
        .content-read .cs-footer {
            position: sticky;
            bottom: -24px;
            z-index: 20;
            margin-top: 24px !important;
            padding: 0 !important;
            border-top: 0 !important;
            gap: 8px !important;
            pointer-events: none;
        }
        .content-read .cs-footer > * {
            pointer-events: auto;
            transition: opacity 0.2s ease, transform 0.2s ease;
        }
        .content-read .cs-footer.is-tucked > * {
            opacity: 0;
            transform: translateY(12px);
            pointer-events: none;
        }
        .content-read .cs-footer .cs-complete button,
        .content-read .cs-footer > a {
            padding: 8px 14px !important;
            font-size: 14px;
            border-radius: 999px !important;
            white-space: nowrap;
            box-shadow: 0 6px 16px -6px rgba(17, 24, 39, 0.35);
        }
        .content-read .cs-footer .cs-complete button svg,
        .content-read .cs-footer > a svg { width: 16px; height: 16px; }
        .content-read .cs-footer > a { background-color: rgb(var(--c-white)) !important; }
        .content-read .cs-footer > span { display: none; }
        /* Keep the undo toast clear of the floating buttons. */
        .cs-undo { bottom: 80px; }

        /* Reading view: tighten the owner controls and the completion footer so
           they stay usable on a phone instead of eating half the screen. */
        @media (max-width: 820px) {
            .content-read { padding: 18px 16px 40px !important; }

            /* Owner management chrome is desktop-only on the reading view: the
               header action buttons and the per-block bar (type label plus
               reorder and edit controls) are hidden on a phone so a reader just
               sees the content. Structural edits stay on desktop. */
            .content-read .cs-header-actions,
            .content-read .cs-item-bar { display: none !important; }

            /* Floating buttons on a portrait phone: one row, the "Next" label
               truncated rather than wrapping, the unmark hint dropped. */
            .content-read .cs-footer { flex-wrap: nowrap !important; }
            .content-read .cs-footer > a { min-width: 0; flex-shrink: 1; }
            .content-read .cs-footer .cs-complete { flex-shrink: 0; }
            .content-read .cs-footer .cs-unmark-hint { display: none; }
            .content-read .cs-footer .cs-next-label { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .content-read .cs-footer > a svg { flex-shrink: 0; }
            /* The buttons sit above the bottom nav here, so lift the undo toast past both. */
            .cs-undo { bottom: calc(120px + env(safe-area-inset-bottom)); }

            /* The lesson card goes flat on a phone: media below breaks out to the
               screen edges, and a card outline left behind it reads as an empty
               box with sides that stop short. Dropping the border also makes the
               -32px bleed offset exact (it was 1px off with the border). The 16px
               padding stays, so text blocks keep their side margins. */
            .content-read .content-card {
                border: 0;
                border-radius: 0;
                background: transparent;
                box-shadow: none;
            }

            /* Media blocks (PDF, video, image) run edge-to-edge on a phone.
               The reading view's 16px side padding plus the content card's own
               16px is cancelled out, so the full screen width goes to the
               content instead of to gutters. Keep this offset in step with
               those two paddings if either ever changes. */
            .content-read .cs-bleed {
                margin-left: -32px;
                margin-right: -32px;
                width: auto;
                max-width: none;
            }
            /* Edge-to-edge means no side chrome: rounded corners and side
               borders only read as damage once the block touches the screen. */
            .content-read .cs-bleed,
            .content-read .cs-bleed .video-player,
            .content-read .cs-bleed img {
                border-radius: 0;
                border-left: 0;
                border-right: 0;
            }
            /* A player that goes fullscreen must not keep the bleed offset, or it
               sits 32px off-screen. Kept as separate rules: an unrecognised
               prefixed pseudo-class would invalidate a combined selector list. */
            .content-read .cs-bleed:fullscreen { margin: 0; }
            .content-read .cs-bleed:-webkit-full-screen { margin: 0; }

            /* Images fill the bleed width and scale by their own aspect ratio. */
            .content-read .cs-bleed img {
                display: block;
                width: 100%;
                max-width: none;
                height: auto;
            }
        }
    </style>
    {{-- Loaded up front for owners too, since a PDF they drop in arrives in a Livewire update,
         where a script tag in the new markup would never run. --}}
    @if($this->canManage || $moduleContent->contents->contains(fn ($content) => $content->contentable instanceof \App\Models\PdfNotesContent))
        <x-pdf-viewer-engine />
        <script>
        /*
         * PDF resume: reopen at the reader's last spot (cfg.resumeAt, page + fraction) and
         * save where they are as they read (cfg.saveUrl). Saving waits for the reader's own
         * scrolling, so opening the lesson and leaving can't wipe a saved spot.
         */
        window.trackReadingPosition = function (uid, viewer, cfg) {
            const pane = viewer.scrollParent || window;
            let restoring = false;

            if (cfg.resumeAt && viewer.scrollToPosition(cfg.resumeAt)) {
                restoring = true;
                requestAnimationFrame(function () { requestAnimationFrame(function () { restoring = false; }); });

                const note = document.getElementById('pdf-resume-' + uid);
                if (note) {
                    note.querySelector('[data-role="resume-page"]').textContent = Math.floor(cfg.resumeAt);
                    note.hidden = false;
                    const hide = function () { note.hidden = true; };
                    const timer = setTimeout(hide, 6000);
                    note.querySelector('[data-role="resume-restart"]').addEventListener('click', function () {
                        clearTimeout(timer);
                        hide();
                        document.getElementById('pdf-block-' + uid).scrollIntoView({ block: 'start' });
                    });
                }
            }

            if (!cfg.saveUrl) return;

            const token = document.querySelector('meta[name="csrf-token"]')?.content;
            const block = document.getElementById('pdf-block-' + uid);
            let hasScrolled = false, lastSaved = null, saveTimer = null;

            const save = function () {
                if (!hasScrolled || !block.isConnected) return;
                const position = viewer.getPosition();
                if (position === null || (lastSaved !== null && Math.abs(position - lastSaved) < 0.02)) return;
                lastSaved = position;
                fetch(cfg.saveUrl, {
                    method: 'POST',
                    keepalive: true,
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ position: Math.round(position * 100) / 100, total: viewer.pageCount() }),
                }).catch(function () {});
            };

            const onScroll = function () {
                if (restoring) return;
                hasScrolled = true;
                clearTimeout(saveTimer);
                saveTimer = setTimeout(save, 1500);
            };
            const onHide = function () { if (document.visibilityState === 'hidden') save(); };
            const onLeave = function () {
                save();
                // wire:navigate swaps the page without unloading it: stop once the block is gone.
                if (!block.isConnected) {
                    pane.removeEventListener('scroll', onScroll);
                    document.removeEventListener('visibilitychange', onHide);
                    document.removeEventListener('livewire:navigating', onLeave);
                    window.removeEventListener('pagehide', onLeave);
                }
            };

            pane.addEventListener('scroll', onScroll, { passive: true });
            document.addEventListener('visibilitychange', onHide);
            document.addEventListener('livewire:navigating', onLeave);
            window.addEventListener('pagehide', onLeave);
        };

        window.mountPdfBlock = function (uid, cfg) {
            const toolbarEl = document.getElementById('pdf-toolbar-' + uid);
            const toggleEl = document.getElementById('pdf-toolbar-toggle-' + uid);
            const wrapperEl = document.getElementById('pdf-wrapper-' + uid);

            const viewer = window.createPdfViewer({
                wrapper: wrapperEl,
                sizer: document.getElementById('pdf-sizer-' + uid),
                container: document.getElementById('pdf-container-' + uid),
                toolbar: toolbarEl,
                levelEl: document.getElementById('zoom-level-' + uid),
                pageNoEl: document.getElementById('pdf-pageno-' + uid)
            });

            pdfjsLib.getDocument(cfg.url).promise.then(function(pdf) {
                return viewer.setDocument(pdf, {
                    startPage: cfg.startPage,
                    endPage: cfg.endPage,
                    startPercent: cfg.startPercent,
                    endPercent: cfg.endPercent
                });
            }).then(function() {
                trackReadingPosition(uid, viewer, cfg);
            }).catch(function(err) {
                viewer.message('<p class="pdfv-status">Failed to load PDF.<\/p>');
                console.error(err);
            });

            document.getElementById('zoom-in-' + uid).addEventListener('click', function() {
                viewer.zoomBy(1.25);
            });

            document.getElementById('zoom-out-' + uid).addEventListener('click', function() {
                viewer.zoomBy(1 / 1.25);
            });

            document.getElementById('zoom-fit-' + uid).addEventListener('click', function() {
                viewer.fitWidth();
            });

            // On narrow screens the toolbar stays out of the way behind this toggle
            // until it's actually needed, so the page gets the full screen width.
            function openToolbar() {
                toolbarEl.classList.add('pdfv-open');
                toggleEl.classList.add('pdfv-hidden');
            }
            function closeToolbar() {
                toolbarEl.classList.remove('pdfv-open');
                toggleEl.classList.remove('pdfv-hidden');
            }
            toggleEl.addEventListener('click', openToolbar);
            document.getElementById('pdf-toolbar-close-' + uid).addEventListener('click', closeToolbar);
            // Tapping the page itself dismisses an open toolbar.
            wrapperEl.addEventListener('click', function() {
                if (toolbarEl.classList.contains('pdfv-open')) closeToolbar();
            });
        };
        </script>
    @endif

    <div class="content-header" style="display: flex; justify-content: space-between; align-items: flex-start;">
        <div>
            @php
                $module = $moduleContent->module;
                $course = $module ? $module->course : null;
                $backUrl = ($course && $module) ? $module->url() : route('dashboard');
            @endphp
            <a href="{{ $backUrl }}" wire:navigate style="color: rgb(var(--c-indigo-600)); text-decoration: none; font-weight: 500; display: inline-block; margin-bottom: 15px;">&larr; Back to Dashboard</a>
            @if($module?->title)
                <div class="content-module-title" style="font-size: 0.8125rem; font-weight: 600; color: rgb(var(--c-gray-500)); text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 4px;">{{ $module->title }}</div>
            @endif
            <div x-data="{ editingDetails: false }">
            <div x-show="!editingDetails" class="cs-title-row">
                <h1 class="content-title" style="{{ $moduleContent->isCompletedFor(auth()->user()) ? 'text-decoration: line-through; color: rgb(var(--c-gray-500));' : '' }}">{{ $moduleContent->label ?? 'Content' }}</h1>
                @if($this->canManage)
                    <button type="button" class="cs-title-edit" x-on:click="editingDetails = true" title="Edit title and start date" aria-label="Edit title and start date">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536M9 13l6.232-6.232a2.5 2.5 0 113.536 3.536L12.536 16.536 9 17l.464-3.536z" />
                        </svg>
                    </button>
                @endif
            </div>
            @if($this->canManage)
                {{-- Only matters in a paid class: everyone else already sees every lesson. --}}
                <button type="button" wire:click="toggleFreePreview" wire:loading.attr="disabled" wire:target="toggleFreePreview"
                        aria-pressed="{{ $moduleContent->is_free_preview ? 'true' : 'false' }}"
                        title="In a paid class, people can open free preview lessons before paying."
                        style="margin-top: 8px; display: inline-flex; align-items: center; gap: 6px; font-size: 0.8125rem; font-weight: 600; border-radius: 9999px; padding: 3px 10px; cursor: pointer;
                               border: 1px solid {{ $moduleContent->is_free_preview ? 'rgb(var(--c-emerald-200))' : 'rgb(var(--c-gray-300))' }};
                               background: {{ $moduleContent->is_free_preview ? 'rgb(var(--c-emerald-50))' : 'rgb(var(--c-white))' }};
                               color: {{ $moduleContent->is_free_preview ? 'rgb(var(--c-emerald-600))' : 'rgb(var(--c-gray-600))' }};">
                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        @if($moduleContent->is_free_preview)
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 017.9-1M6 11h12a2 2 0 012 2v6a2 2 0 01-2 2H6a2 2 0 01-2-2v-6a2 2 0 012-2z" />
                        @else
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                        @endif
                    </svg>
                    {{ $moduleContent->is_free_preview ? 'Free preview' : 'Paid lesson' }}
                </button>
            @endif
            @if($moduleContent->study_at)
                <div x-show="!editingDetails">
                <div style="margin-top: 8px; font-size: 0.8125rem; color: rgb(var(--c-indigo-700)); background: rgb(var(--c-indigo-50)); border: 1px solid rgb(var(--c-indigo-200)); border-radius: 9999px; padding: 3px 10px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;"
                     title="Planned start date">
                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    Start {{ $moduleContent->study_at->format('D, j M Y') }}
                </div>
                </div>
            @endif

            @if($this->canManage)
                {{-- Saves as each field changes; Done just closes. Works on phones too, where the rest of the owner toolbar is hidden. --}}
                <div x-show="editingDetails" x-cloak class="cs-details"
                     x-data="{
                        label: @js($moduleContent->label ?? ''),
                        studyAt: @js($moduleContent->study_at?->format('Y-m-d') ?? ''),
                        status: '',
                        save() {
                            this.status = 'saving';
                            return $wire.saveDetails(this.label, this.studyAt).then(ok => {
                                this.status = ok ? 'saved' : 'error';
                                return ok;
                            });
                        },
                        done() {
                            this.save().then(ok => { if (ok) { editingDetails = false; this.status = ''; } });
                        },
                     }">
                    <label class="cs-details-field">
                        <span>Title</span>
                        <input type="text" x-model="label" x-on:change="save()" x-on:keydown.enter.prevent="done()" maxlength="255">
                    </label>
                    <label class="cs-details-field" style="max-width: 200px;">
                        <span>Start date <em>(optional)</em></span>
                        <input type="date" x-model="studyAt" x-on:change="save()">
                    </label>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <button type="button" x-on:click="done()" style="background: #4F46E5; color: #fff; border: 0; padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer;">Done</button>
                        <span style="font-size: 12px;"
                              :style="status === 'error' ? 'color: rgb(var(--c-red-700))' : 'color: rgb(var(--c-emerald-700))'"
                              x-text="{ saving: 'Saving…', saved: 'Saved', error: 'Not saved' }[status] || ''"></span>
                    </div>
                    @error('label') <span style="color: rgb(var(--c-red-700)); font-size: 12px; flex-basis: 100%;">{{ $message }}</span> @enderror
                    @error('studyAt') <span style="color: rgb(var(--c-red-700)); font-size: 12px; flex-basis: 100%;">{{ $message }}</span> @enderror
                </div>
            @endif
            </div>
        </div>

        @if($this->canManage)
        <div class="cs-header-actions" style="display: flex; align-items: center; gap: 0.5rem;">
        <button wire:click="deleteModuleContent"
                wire:confirm="Delete &quot;{{ $moduleContent->label ?? 'this content' }}&quot; and everything inside it? This cannot be undone."
                style="background-color: rgb(var(--c-red-100)); color: rgb(var(--c-red-700)); border: 1px solid rgb(var(--c-red-200)); padding: 0.5rem 1rem; border-radius: 0.375rem; font-weight: 500; cursor: pointer; display: flex; align-items: center; gap: 0.5rem;"
                title="Delete this content">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
            </svg>
            Delete Content
        </button>
        <div x-data="{ open: false }" style="position: relative; display: inline-block;">
            <button @click="open = !open" style="background-color: #4F46E5; color: white; border: none; padding: 0.5rem 1rem; border-radius: 0.375rem; font-weight: 500; cursor: pointer; display: flex; align-items: center; gap: 0.5rem; transition: background-color 0.2s;">
                + Add Content
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" :style="open ? 'transform: rotate(180deg); transition: transform 0.2s;' : 'transition: transform 0.2s;'">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
            </button>
            <div x-show="open" @click.outside="open = false" x-transition style="display: none; position: absolute; right: 0; margin-top: 0.5rem; width: 12rem; background-color: rgb(var(--c-white)); border-radius: 0.375rem; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05); border: 1px solid rgb(var(--c-gray-200)); z-index: 50;">
                <button type="button" x-on:click="open = false" wire:click="startAdding('note')" style="display: block; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); text-decoration: none; border-bottom: 1px solid rgb(var(--c-gray-100)); width: 100%; text-align: left; background: rgb(var(--c-white)); border-left: 0; border-right: 0; border-top: 0; cursor: pointer;">Text Note</button>
                <button type="button" x-on:click="open = false" wire:click="startAdding('pdf')" style="display: block; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); text-decoration: none; border-bottom: 1px solid rgb(var(--c-gray-100)); width: 100%; text-align: left; background: rgb(var(--c-white)); border-left: 0; border-right: 0; border-top: 0; cursor: pointer;">PDF Document</button>
                <button type="button" x-on:click="open = false" wire:click="startAdding('image')" style="display: block; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); text-decoration: none; border-bottom: 1px solid rgb(var(--c-gray-100)); width: 100%; text-align: left; background: rgb(var(--c-white)); border-left: 0; border-right: 0; border-top: 0; cursor: pointer;">Image Content</button>
                <button type="button" x-on:click="open = false" wire:click="startAdding('video')" style="display: block; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); text-decoration: none; border-bottom: 1px solid rgb(var(--c-gray-100)); width: 100%; text-align: left; background: rgb(var(--c-white)); border-left: 0; border-right: 0; border-top: 0; cursor: pointer;">Video Content</button>
                <button type="button" x-on:click="open = false" wire:click="startAdding('link')" style="display: block; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); text-decoration: none; border-bottom: 1px solid rgb(var(--c-gray-100)); width: 100%; text-align: left; background: rgb(var(--c-white)); border-left: 0; border-right: 0; border-top: 0; cursor: pointer;">External Link</button>
                <button type="button" x-on:click="open = false" wire:click="startAdding('quiz')" style="display: block; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); text-decoration: none; border-bottom: 1px solid rgb(var(--c-gray-100)); width: 100%; text-align: left; background: rgb(var(--c-white)); border-left: 0; border-right: 0; border-top: 0; cursor: pointer;">Interactive Quiz</button>
                <button type="button" x-on:click="open = false" wire:click="startAdding('live')" style="display: block; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); text-decoration: none; border-bottom: 1px solid rgb(var(--c-gray-100)); width: 100%; text-align: left; background: rgb(var(--c-white)); border-left: 0; border-right: 0; border-top: 0; cursor: pointer;">Live Class</button>
                <button type="button" x-on:click="open = false" wire:click="startAdding('session')" style="display: block; padding: 0.75rem 1rem; font-size: 0.875rem; color: rgb(var(--c-gray-700)); text-decoration: none; width: 100%; text-align: left; background: rgb(var(--c-white)); border-left: 0; border-right: 0; border-top: 0; cursor: pointer; border-bottom: 0;">Mentor Session</button>
            </div>
        </div>
        </div>
        @endif
    </div>

    @if(session('payment_status'))
        <div role="status" style="margin-top: 16px; padding: 12px 16px; border-radius: 8px; background: rgb(var(--c-emerald-50)); border: 1px solid rgb(var(--c-emerald-200)); color: rgb(var(--c-emerald-700)); font-size: 14px;">{{ session('payment_status') }}</div>
    @endif
    @if(session('payment_error'))
        <div role="alert" style="margin-top: 16px; padding: 12px 16px; border-radius: 8px; background: rgb(var(--c-red-50)); border: 1px solid rgb(var(--c-red-200)); color: rgb(var(--c-red-700)); font-size: 14px;">{{ session('payment_error') }}</div>
    @endif

    @if($this->isLocked)
        <x-paywall :classrooms="$this->unlockClassrooms" :back="'/' . request()->path()" />
    @else
    <div class="content-card" style="margin-top: 20px;  display: block;">
        @php
            if (!function_exists('timeToSeconds')) {
                function timeToSeconds($time) {
                    if (!$time) return null;
                    $parts = explode(':', $time);
                    if (count($parts) == 2) {
                        return ($parts[0] * 60) + $parts[1];
                    }
                    if (count($parts) == 3) {
                        return ($parts[0] * 3600) + ($parts[1] * 60) + $parts[2];
                    }
                    return null;
                }
            }

            if (!function_exists('getYoutubeId')) {
                function getYoutubeId($url) {
                    if (preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/', $url, $matches)) {
                        return $matches[1];
                    }
                    return null;
                }
            }

            $contentTypeLabels = [
                'NoteContent' => 'Text Note',
                'PdfNotesContent' => 'PDF Document',
                'VideoContent' => 'Video',
                'LinkContent' => 'External Link',
                'QuizContent' => 'Quiz',
                'ImageContent' => 'Image',
                'LiveClassContent' => 'Live Class',
                'SessionContent' => 'Mentor Session',
            ];
        @endphp

        <div class="cs-blocks"
             @if($this->canManage)
             x-data="{
                dragging: null,
                before: [],
                order() {
                    return [...this.$el.querySelectorAll(':scope > [data-block-id]')].map(el => Number(el.dataset.blockId));
                },
                start(event) {
                    this.dragging = event.target.closest('[data-block-id]');
                    this.before = this.order();
                    event.dataTransfer.effectAllowed = 'move';
                    event.dataTransfer.setData('application/x-block', this.dragging.dataset.blockId);
                    event.dataTransfer.setDragImage(this.dragging, 24, 24);
                    requestAnimationFrame(() => this.dragging && this.dragging.classList.add('cs-block--dragging'));
                },
                over(event) {
                    if (!this.dragging) return;
                    event.preventDefault();
                    const target = event.target.closest('[data-block-id]');
                    if (!target || target === this.dragging || target.parentElement !== this.$el) return;
                    const rect = target.getBoundingClientRect();
                    const below = event.clientY > rect.top + rect.height / 2;
                    this.$el.insertBefore(this.dragging, below ? target.nextElementSibling : target);
                },
                end() {
                    if (!this.dragging) return;
                    this.dragging.classList.remove('cs-block--dragging');
                    this.dragging = null;
                    const order = this.order();
                    if (order.join() !== this.before.join()) $wire.reorderContentItems(order);
                },
             }"
             x-on:dragover="over($event)"
             x-on:drop="if (dragging) $event.preventDefault()"
             x-on:dragend="end()"
             @endif
        >
        @forelse($moduleContent->contents as $index => $singleContent)
            @php
                $contentable = $singleContent->contentable;
                $type = $contentable ? class_basename($contentable) : 'Unknown';
                // Keyed by block, not position, so ids stay put when blocks are reordered.
                $uid = $moduleContent->id . '-' . $singleContent->id;
                $isEditingBlock = $this->canManage && (int) $editingContentId === (int) $singleContent->id;
            @endphp

            <div class="cs-block {{ $loop->first ? 'cs-block--first' : '' }}" data-block-id="{{ $singleContent->id }}" wire:key="block-{{ $singleContent->id }}">

            <div class="cs-item-bar" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                <span style="display: inline-flex; align-items: center; gap: 8px;">
                    @if($this->canManage)
                        {{-- Drag to reorder; with the keyboard, focus it and use the arrow keys. --}}
                        <button type="button" class="cs-drag-handle" draggable="true"
                                x-on:dragstart="start($event)"
                                x-on:keydown.arrow-up.prevent="$wire.moveContentItemUp({{ $singleContent->id }})"
                                x-on:keydown.arrow-down.prevent="$wire.moveContentItemDown({{ $singleContent->id }})"
                                title="Drag to reorder (or focus and use the arrow keys)" aria-label="Reorder this block">
                            <svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <circle cx="7" cy="5" r="1.5"/><circle cx="13" cy="5" r="1.5"/>
                                <circle cx="7" cy="10" r="1.5"/><circle cx="13" cy="10" r="1.5"/>
                                <circle cx="7" cy="15" r="1.5"/><circle cx="13" cy="15" r="1.5"/>
                            </svg>
                        </button>
                    @endif
                    <span style="font-size: 0.75rem; font-weight: 700; color: rgb(var(--c-gray-500)); text-transform: uppercase; letter-spacing: 0.05em;">{{ $contentTypeLabels[$type] ?? 'Content' }}</span>
                </span>
                @if($this->canManage && ! $isEditingBlock)
                <div style="display: flex; align-items: center; gap: 6px;">
                    <button type="button" wire:click="editContentItem({{ $singleContent->id }})" style="padding: 6px 12px; background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-300)); border-radius: 6px; font-size: 0.8rem; font-weight: 600; color: rgb(var(--c-indigo-600)); cursor: pointer;">Edit</button>
                    <button type="button" wire:click="deleteContentItem({{ $singleContent->id }})"
                            title="Delete this block (you can undo)"
                            style="padding: 6px 12px; background: rgb(var(--c-red-100)); border: 1px solid rgb(var(--c-red-200)); border-radius: 6px; font-size: 0.8rem; font-weight: 600; color: rgb(var(--c-red-700)); cursor: pointer;">Delete</button>
                </div>
                @endif
            </div>

            @if($isEditingBlock)
                <livewire:create-content-form :moduleContentId="$moduleContent->id" :contentId="$singleContent->id" :inline="true" :key="'edit-block-' . $singleContent->id" />
            @else
            @if($type === 'NoteContent')
                <div style="line-height: 1.6; color: rgb(var(--c-gray-700));"
                     @if($this->canManage) class="cs-editable" wire:click="editContentItem({{ $singleContent->id }})" title="Click to edit" @endif>
                    {!! nl2br(e($contentable->content)) !!}
                </div>
            @elseif($type === 'PdfNotesContent')

                @php
                    $pdfUrl = $contentable->file_url;
                    $startPage = $contentable->start_position ? (int)$contentable->start_position : 1;
                    $endPage = $contentable->end_position ? (int)$contentable->end_position : 'null';
                    $startPercent = $contentable->start_percentage ?? 0;
                    $endPercent = $contentable->end_percentage ?? 100;
                @endphp

                <x-pdf-viewer-engine />

                @once
                    <style>
                        .pdfv-block { position: relative; }
                        .pdfv-toolbar {
                            display: flex; justify-content: center; align-items: center; gap: 8px;
                            flex-wrap: wrap; margin-bottom: 12px; padding: 8px 10px;
                            background: rgb(var(--c-gray-100)); border: 1px solid rgb(var(--c-gray-200)); border-radius: 8px;
                            position: sticky; top: 0; z-index: 5;
                        }
                        .pdfv-btn {
                            padding: 6px 12px; background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-300));
                            border-radius: 6px; cursor: pointer; font-weight: 500; color: rgb(var(--c-gray-700));
                            font-size: 0.85rem; line-height: 1.2; min-width: 38px;
                            -webkit-tap-highlight-color: transparent;
                        }
                        .pdfv-btn:hover { background: rgb(var(--c-gray-50)); }
                        .pdfv-btn:active { background: rgb(var(--c-gray-100)); }
                        .pdfv-level {
                            font-weight: 700; color: rgb(var(--c-gray-900)); min-width: 58px; text-align: center;
                            font-size: 0.85rem; font-variant-numeric: tabular-nums;
                        }
                        .pdfv-pageno {
                            font-size: 0.8rem; font-weight: 600; color: rgb(var(--c-gray-900)); background: rgb(var(--c-white));
                            border: 1px solid rgb(var(--c-gray-300)); border-radius: 999px; padding: 5px 12px;
                            font-variant-numeric: tabular-nums; white-space: nowrap;
                        }
                        .pdfv-hint { font-size: 0.75rem; color: rgb(var(--c-gray-500)); margin-left: 4px; }
                        .pdfv-close {
                            display: none; margin-left: auto; width: 26px; height: 26px;
                            align-items: center; justify-content: center; padding: 0;
                            background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-300)); border-radius: 999px;
                            cursor: pointer; color: rgb(var(--c-gray-500)); font-size: 0.8rem; line-height: 1;
                            -webkit-tap-highlight-color: transparent;
                        }
                        .pdfv-toggle {
                            display: none; align-items: center; gap: 6px; position: absolute;
                            top: 8px; right: 8px; z-index: 9; padding: 6px 10px; border: none;
                            background: rgba(17,24,39,0.72); color: #fff; border-radius: 999px;
                            font-size: 0.75rem; font-weight: 600; cursor: pointer;
                            -webkit-tap-highlight-color: transparent;
                        }
                        /* Resume notice: fixed so it is on screen after the jump to the saved page. */
                        .pdfv-resume {
                            position: fixed; left: 50%; bottom: 80px; transform: translateX(-50%); z-index: 55;
                            display: flex; align-items: center; gap: 12px;
                            background: rgb(var(--s-gray-900)); color: #F9FAFB; padding: 8px 10px 8px 16px; border-radius: 999px;
                            box-shadow: 0 10px 25px -5px rgba(0,0,0,.3); font-size: 13.5px; white-space: nowrap;
                        }
                        .pdfv-resume[hidden] { display: none; }
                        .pdfv-resume button {
                            background: rgba(255,255,255,0.14); color: #fff; border: 0; border-radius: 999px;
                            padding: 4px 12px; font: inherit; font-weight: 600; cursor: pointer;
                        }
                        .pdfv-resume button:hover { background: rgba(255,255,255,0.24); }
                        @media (max-width: 820px) {
                            .pdfv-resume { bottom: calc(120px + env(safe-area-inset-bottom)); }
                        }
                        .pdfv-wrapper {
                            width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch;
                            background: rgb(var(--c-gray-100)); border-radius: 8px; border: 1px solid rgb(var(--c-gray-200));
                            touch-action: pan-x pan-y;
                        }
                        .pdfv-sizer { width: max-content; margin: 0 auto; }
                        .pdfv-pages {
                            display: flex; flex-direction: column; align-items: center;
                            gap: 16px; padding: 16px;
                        }
                        .pdfv-status { color: rgb(var(--c-gray-500)); font-weight: 500; padding: 24px 8px; }
                        /* Matches the reading view's mobile breakpoint, where .cs-bleed
                           takes the block edge-to-edge. The toolbar then stays out of the
                           way until it's asked for instead of permanently eating height. */
                        @media (max-width: 820px) {
                            .pdfv-toolbar {
                                display: none; position: absolute; top: 8px; left: 8px; right: 8px;
                                margin: 0; box-shadow: 0 8px 20px -6px rgba(0,0,0,0.35); z-index: 10;
                            }
                            .pdfv-toolbar.pdfv-open { display: flex; }
                            .pdfv-hint { display: none; }
                            .pdfv-close { display: inline-flex; }
                            .pdfv-toggle { display: inline-flex; }
                            .pdfv-toggle.pdfv-hidden { display: none; }
                            .pdfv-wrapper { border-radius: 0; border-left: none; border-right: none; }
                            /* No side gutter: pages run to the screen edges. The viewer fits
                               pages to the width left after this padding, so 0 means full width. */
                            .pdfv-pages { padding: 0; gap: 6px; }
                            .pdfv-sizer { min-width: 100%; }
                        }
                    </style>
                @endonce

                {{-- Livewire leaves the drawn pages alone on updates; Alpine starts the viewer,
                     including for a PDF block that arrives in an update (a dropped file). --}}
                <div class="pdfv-block cs-bleed" id="pdf-block-{{ $uid }}" wire:ignore
                     x-data x-init="window.mountPdfBlock(@js($uid), @js(['url' => $pdfUrl, 'startPage' => $startPage, 'endPage' => $endPage === 'null' ? null : $endPage, 'startPercent' => (int) $startPercent, 'endPercent' => (int) $endPercent, 'resumeAt' => (int) ($this->pdfResumePoint['content_id'] ?? 0) === (int) $singleContent->id ? $this->pdfResumePoint['position'] : null, 'saveUrl' => route('content.position', $singleContent->id)]))">
                    {{-- Shown when the PDF reopens at the page this reader stopped on. --}}
                    <div class="pdfv-resume" id="pdf-resume-{{ $uid }}" role="status" hidden>
                        <span>Picked up at page <strong data-role="resume-page"></strong></span>
                        <button type="button" data-role="resume-restart">Back to start</button>
                    </div>
                    <div class="pdfv-toolbar" id="pdf-toolbar-{{ $uid }}">
                        <button type="button" class="pdfv-btn" id="zoom-out-{{ $uid }}" aria-label="Zoom out">&minus;</button>
                        <span class="pdfv-level" id="zoom-level-{{ $uid }}">100%</span>
                        <button type="button" class="pdfv-btn" id="zoom-in-{{ $uid }}" aria-label="Zoom in">+</button>
                        <button type="button" class="pdfv-btn" id="zoom-fit-{{ $uid }}">Fit width</button>
                        <span class="pdfv-pageno" id="pdf-pageno-{{ $uid }}">Page &ndash;</span>
                        <span class="pdfv-hint">Pinch to zoom &middot; double&#8209;tap to toggle</span>
                        <button type="button" class="pdfv-close" id="pdf-toolbar-close-{{ $uid }}" aria-label="Hide zoom controls">&times;</button>
                    </div>

                    <button type="button" class="pdfv-toggle" id="pdf-toolbar-toggle-{{ $uid }}" aria-label="Show zoom controls">
                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0zM11 8v6M8 11h6" />
                        </svg>
                        Zoom
                    </button>

                    <div class="pdfv-wrapper" id="pdf-wrapper-{{ $uid }}">
                        <div class="pdfv-sizer" id="pdf-sizer-{{ $uid }}">
                            <div class="pdfv-pages" id="pdf-container-{{ $uid }}">
                                <p class="pdfv-status" id="pdf-loading-{{ $uid }}">Loading PDF pages...</p>
                            </div>
                        </div>
                    </div>
                </div>


            @elseif($type === 'VideoContent')

                @php
                    $videoUrl = $contentable->file_url;
                    $startSeconds = timeToSeconds($contentable->start_time);
                    $endSeconds = timeToSeconds($contentable->end_time);
                    $youtubeId = getYoutubeId($videoUrl);

                    // Resume where this viewer stopped, unless that's within the first few
                    // seconds or they'd practically finished (then it starts over).
                    $resumeAt = null;
                    $savedPosition = \App\Models\ContentPosition::rowFor(auth()->user(), $singleContent);
                    if ($savedPosition) {
                        $clipStart = $startSeconds ?? 0;
                        $clipEnd = $endSeconds ?? $savedPosition->total;
                        $at = $savedPosition->position;
                        $nearlyDone = $clipEnd && ($at >= $clipEnd - 10 || $at >= $clipStart + 0.95 * ($clipEnd - $clipStart));
                        if ($at > $clipStart + 5 && ! $nearlyDone) {
                            $resumeAt = round($at, 2);
                        }
                    }
                @endphp

                @once
                    <style>

                        .video-player { position: relative; width: 100%; max-height: 70vh; margin: 0 auto; background: #000; border-radius: 8px; overflow: hidden; border: 1px solid rgb(var(--c-gray-200)); box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1); display: flex; align-items: center; justify-content: center; outline: none; }
                        .video-player video { display: block; width: 100%; max-height: 70vh; object-fit: contain; background: #000; }

                        /* YouTube: a 16:9 box kept inside the viewport, the iframe filling it under our controls. */
                        /* No width here: the base rule gives 100%, and repeating it at this specificity would
                           override the phone full-bleed width on .cs-bleed and leave the player off-centre. */
                        .video-player.is-youtube { aspect-ratio: 16 / 9; max-width: calc(70vh * 16 / 9); }
                        .video-player-yt, .video-player-yt iframe { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; }
                        .video-player-shield { position: absolute; inset: 0; pointer-events: none; }
                        .video-player-shield.is-active { pointer-events: auto; }
                        .video-player.is-youtube:fullscreen, .video-player.is-youtube:-webkit-full-screen { max-width: none; aspect-ratio: auto; }

                        /* Fullscreen: fill the screen, drop the page chrome, let the video use the full height. */
                        .video-player:fullscreen, .video-player:-webkit-full-screen { max-height: none; width: 100vw; height: 100vh; border: none; border-radius: 0; }
                        .video-player:fullscreen video, .video-player:-webkit-full-screen video { max-height: 100vh; height: 100vh; }
                        .video-player:fullscreen .video-player-controls, .video-player:-webkit-full-screen .video-player-controls { padding: 18px 28px; }

                        .video-player-resume {
                            position: absolute; top: 10px; left: 10px; z-index: 6;
                            display: flex; align-items: center; gap: 10px;
                            background: rgba(17, 24, 39, 0.8); color: #F9FAFB;
                            padding: 6px 8px 6px 12px; border-radius: 999px; font-size: 12.5px;
                        }
                        .video-player-resume[hidden] { display: none; }
                        .video-player-resume button {
                            background: rgba(255, 255, 255, 0.14); color: #ffffff; border: 0;
                            border-radius: 999px; padding: 3px 10px; font: inherit; font-weight: 600; cursor: pointer;
                        }
                        .video-player-resume button:hover { background: rgba(255, 255, 255, 0.24); }
                        .video-player-controls { position: absolute; bottom: 0; left: 0; right: 0; background: linear-gradient(to top, rgba(0,0,0,0.85), rgba(0,0,0,0)); padding: 24px 14px 10px; display: flex; flex-direction: column; gap: 6px; transition: opacity 0.2s ease; }
                        .video-player.is-idle .video-player-controls { opacity: 0; pointer-events: none; }
                        .video-player.is-idle { cursor: none; }
                        .video-player-row { display: flex; align-items: center; gap: 12px; }
                        .video-player-controls button { background: none; border: none; color: #ffffff; cursor: pointer; padding: 0; display: flex; align-items: center; justify-content: center; border-radius: 4px; }
                        .video-player-controls button:hover { color: #C7D2FE; }
                        .video-player-controls button:focus-visible { outline: 2px solid rgb(var(--c-indigo-200)); outline-offset: 2px; }
                        .video-player-seek { width: 100%; cursor: pointer; accent-color: rgb(var(--c-indigo-600)); height: 4px; }
                        .video-player-time { color: #ffffff; font-size: 13px; font-family: monospace; white-space: nowrap; }
                        .video-player-spacer { flex: 1; }
                        .video-player-speed { color: #ffffff; font-size: 13px; font-weight: 700; min-width: 34px; }
                        .video-player-volume-wrap { display: flex; align-items: center; gap: 6px; }
                        .video-player-volume { width: 0; opacity: 0; height: 4px; accent-color: rgb(var(--c-indigo-600)); cursor: pointer; transition: width 0.2s ease, opacity 0.2s ease; }
                        .video-player-volume-wrap:hover .video-player-volume,
                        .video-player-volume-wrap:focus-within .video-player-volume { width: 70px; opacity: 1; }
                        @media (max-width: 640px) {
                            .video-player-volume-wrap:hover .video-player-volume { width: 0; opacity: 0; }
                        }
                        @media (max-width: 820px) {
                            /* Full-bleed on a phone: drop the desktop width cap and the
                               shadow, and let the frame use the whole screen width. The
                               70vh height cap goes too — width is the scarce axis here. */
                            .video-player { max-height: none; box-shadow: none; }
                            .video-player.is-youtube { max-width: none; }
                            .video-player video { max-height: none; }
                        }
                    </style>
                @endonce

                    <div class="video-player cs-bleed{{ $youtubeId ? ' is-youtube' : '' }}" id="video-container-{{ $uid }}" tabindex="0" wire:ignore>
                        {{-- Shown when playback picks up where this viewer stopped last time. --}}
                        <div class="video-player-resume" data-role="resume" hidden>
                            <span>Resuming at <strong data-role="resume-time"></strong></span>
                            <button type="button" data-role="resume-restart">Start over</button>
                        </div>
                        @if($youtubeId)
                            {{-- Streams straight from YouTube: nothing is copied to this server. --}}
                            <div class="video-player-yt"><div id="yt-player-{{ $uid }}"></div></div>
                            {{-- Catches clicks once playing, so they drive these controls rather than YouTube's own UI. --}}
                            <div class="video-player-shield" data-role="shield"></div>
                        @else
                            <video id="course-video-{{ $uid }}" playsinline preload="metadata">
                                <source src="{{ $videoUrl }}">
                                Your browser does not support the video tag.
                            </video>
                        @endif

                        <!-- Custom Controls -->
                        <div class="video-player-controls" id="video-controls-{{ $uid }}">
                            <input type="range" class="video-player-seek" data-role="seek" value="0" min="0" max="100" step="0.1" aria-label="Seek">

                            <div class="video-player-row">
                                <button type="button" data-role="play" title="Play/pause (space)" aria-label="Play">
                                    <svg data-role="icon-play" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                    <svg data-role="icon-pause" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" viewBox="0 0 24 24" style="display:none;"><path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/></svg>
                                </button>

                                <div class="video-player-volume-wrap">
                                    <button type="button" data-role="mute" title="Mute (m)" aria-label="Mute">
                                        <svg data-role="icon-volume" xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 24 24"><path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3A4.5 4.5 0 0014 7.97v8.06A4.47 4.47 0 0016.5 12zM14 3.23v2.06c2.89.86 5 3.54 5 6.71s-2.11 5.85-5 6.71v2.06c4.01-.91 7-4.49 7-8.77s-2.99-7.86-7-8.77z"/></svg>
                                        <svg data-role="icon-muted" xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 24 24" style="display:none;"><path d="M16.5 12A4.5 4.5 0 0014 7.97v2.21l2.45 2.45c.03-.2.05-.41.05-.63zm2.5 0c0 .94-.2 1.82-.54 2.64l1.51 1.51A8.8 8.8 0 0021 12c0-4.28-2.99-7.86-7-8.77v2.06c2.89.86 5 3.54 5 6.71zM4.27 3L3 4.27 7.73 9H3v6h4l5 5v-6.73l4.25 4.25c-.67.52-1.42.93-2.25 1.18v2.06a8.99 8.99 0 003.69-1.81L19.73 21 21 19.73l-9-9L4.27 3zM12 4L9.91 6.09 12 8.18V4z"/></svg>
                                    </button>
                                    <input type="range" class="video-player-volume" data-role="volume" min="0" max="1" step="0.05" value="1" aria-label="Volume">
                                </div>

                                <button type="button" data-role="back" title="Back 10 seconds (←)" aria-label="Back 10 seconds">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 24 24"><path d="M12.5 8V5l-4 4 4 4v-3c2.76 0 5 2.24 5 5s-2.24 5-5 5-5-2.24-5-5h-2c0 3.87 3.13 7 7 7s7-3.13 7-7-3.13-7-7-7z"/><text x="11" y="20" font-size="8" font-weight="bold" fill="currentColor" text-anchor="middle">10</text></svg>
                                </button>

                                <span class="video-player-time" data-role="time">00:00 / 00:00</span>

                                <button type="button" data-role="forward" title="Forward 10 seconds (→)" aria-label="Forward 10 seconds">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 24 24"><path d="M11.5 8V5l4 4-4 4v-3c-2.76 0-5 2.24-5 5s2.24 5 5 5 5-2.24 5-5h2c0 3.87-3.13 7-7 7s-7-3.13-7-7 3.13-7 7-7z"/><text x="13" y="20" font-size="8" font-weight="bold" fill="currentColor" text-anchor="middle">10</text></svg>
                                </button>

                                <span class="video-player-spacer"></span>

                                <button type="button" data-role="speed" class="video-player-speed" title="Playback speed" aria-label="Playback speed">1x</button>

                                <button type="button" data-role="pip" title="Picture in picture" aria-label="Picture in picture" style="display:none;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="21" height="21" fill="currentColor" viewBox="0 0 24 24"><path d="M19 11h-8v6h8v-6zm4 8V4.98C23 3.88 22.1 3 21 3H3c-1.1 0-2 .88-2 1.98V19c0 1.1.9 2 2 2h18c1.1 0 2-.9 2-2zm-2 .02H3V4.97h18v14.05z"/></svg>
                                </button>

                                <button type="button" data-role="fullscreen" title="Fullscreen (f)" aria-label="Fullscreen">
                                    <svg data-role="icon-expand" xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 24 24"><path d="M7 14H5v5h5v-2H7v-3zm-2-4h2V7h3V5H5v5zm12 7h-3v2h5v-5h-2v3zM14 5v2h3v3h2V5h-5z"/></svg>
                                    <svg data-role="icon-collapse" xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 24 24" style="display:none;"><path d="M5 16h3v3h2v-5H5v2zm3-8H5v2h5V5H8v3zm6 11h2v-3h3v-2h-5v5zm2-11V5h-2v5h5V8h-3z"/></svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    @once
                        <script>
                            /*
                             * One set of controls for every video. The player talks to a small "media"
                             * adapter, so an uploaded file (<video>) and a YouTube link (iframe API)
                             * share the same seek bar, clip window, speed, volume and fullscreen.
                             */
                            window.coursePlayerVideoMedia = window.coursePlayerVideoMedia || function(video) {
                                return {
                                    clickTarget: video,
                                    play: () => video.play(),
                                    pause: () => video.pause(),
                                    isPaused: () => video.paused,
                                    getTime: () => video.currentTime,
                                    setTime: t => { video.currentTime = t; },
                                    getDuration: () => video.duration,
                                    isMuted: () => video.muted,
                                    setMuted: m => { video.muted = m; },
                                    getVolume: () => video.volume,
                                    setVolume: v => { video.volume = v; },
                                    getRate: () => video.playbackRate,
                                    setRate: r => { video.playbackRate = r; },
                                    pip: document.pictureInPictureEnabled && !video.disablePictureInPicture
                                        ? () => document.pictureInPictureElement
                                            ? document.exitPictureInPicture()
                                            : video.requestPictureInPicture().catch(() => {})
                                        : null,
                                    // iOS Safari only goes fullscreen through its own player.
                                    nativeFullscreen: video.webkitEnterFullscreen ? () => video.webkitEnterFullscreen() : null,
                                    on(event, fn) {
                                        if (event === 'ready') {
                                            if (video.readyState >= 1) fn(); else video.addEventListener('loadedmetadata', fn);
                                        } else {
                                            video.addEventListener(event === 'time' ? 'timeupdate' : event, fn);
                                        }
                                    },
                                };
                            };

                            window.coursePlayerYoutubeMedia = window.coursePlayerYoutubeMedia || function(elementId, videoId, startSec, endSec, shield) {
                                const handlers = { ready: [], play: [], pause: [], ended: [], time: [] };
                                const emit = name => handlers[name].forEach(fn => fn());
                                let player = null, ready = false, paused = true, muted = false, volume = 1, rate = 1, ticker = null;

                                function create() {
                                    player = new YT.Player(elementId, {
                                        videoId: videoId,
                                        playerVars: {
                                            'controls': 0,
                                            'disablekb': 1,
                                            'fs': 0,
                                            'rel': 0,
                                            'modestbranding': 1,
                                            'iv_load_policy': 3,
                                            'playsinline': 1,
                                            'enablejsapi': 1,
                                            'start': startSec || undefined,
                                            'end': endSec || undefined,
                                        },
                                        events: {
                                            onReady: function() {
                                                ready = true;
                                                muted = player.isMuted();
                                                volume = player.getVolume() / 100;
                                                emit('ready');
                                            },
                                            onStateChange: function(event) {
                                                if (event.data === YT.PlayerState.PLAYING) {
                                                    paused = false;
                                                    // First playback may start from YouTube's own play button (mobile
                                                    // needs a tap on the frame); from then on the shield takes clicks.
                                                    shield.classList.add('is-active');
                                                    emit('play');
                                                    if (!ticker) ticker = setInterval(() => emit('time'), 250);
                                                } else if (event.data === YT.PlayerState.PAUSED || event.data === YT.PlayerState.ENDED) {
                                                    paused = true;
                                                    clearInterval(ticker);
                                                    ticker = null;
                                                    emit('time');
                                                    emit(event.data === YT.PlayerState.ENDED ? 'ended' : 'pause');
                                                }
                                            },
                                        },
                                    });
                                }

                                if (window.YT && window.YT.Player) {
                                    create();
                                } else {
                                    window.ytInitQueue = window.ytInitQueue || [];
                                    window.ytInitQueue.push(create);
                                    window.onYouTubeIframeAPIReady = function() {
                                        window.ytInitQueue.forEach(fn => fn());
                                        window.ytInitQueue = [];
                                    };
                                    if (!window.ytApiTagInserted) {
                                        window.ytApiTagInserted = true;
                                        const tag = document.createElement('script');
                                        tag.src = 'https://www.youtube.com/iframe_api';
                                        document.head.appendChild(tag);
                                    }
                                }

                                // Mute, volume and speed are tracked here: YouTube reports them back lazily.
                                return {
                                    clickTarget: shield,
                                    play: () => ready && player.playVideo(),
                                    pause: () => ready && player.pauseVideo(),
                                    isPaused: () => paused,
                                    getTime: () => ready ? player.getCurrentTime() : 0,
                                    setTime: t => { if (ready) player.seekTo(t, true); },
                                    getDuration: () => ready ? player.getDuration() : 0,
                                    isMuted: () => muted,
                                    setMuted: m => { if (!ready) return; muted = m; m ? player.mute() : player.unMute(); },
                                    getVolume: () => volume,
                                    setVolume: v => { if (!ready) return; volume = v; player.setVolume(Math.round(v * 100)); },
                                    getRate: () => rate,
                                    setRate: r => { if (!ready) return; rate = r; player.setPlaybackRate(r); },
                                    pip: null,
                                    nativeFullscreen: null,
                                    on(event, fn) {
                                        if (event === 'ready' && ready) fn(); else handlers[event].push(fn);
                                    },
                                };
                            };

                            /*
                             * options.resumeAt: where this viewer stopped last time (seconds), or null.
                             * options.resumeHandled: the media already starts there (YouTube's start param).
                             * options.saveUrl: where to POST the position as they watch.
                             */
                            window.initCoursePlayer = window.initCoursePlayer || function(container, media, startSec, endSec, options) {
                                options = options || {};
                                const el = role => container.querySelector('[data-role="' + role + '"]');
                                const seekBar = el('seek');
                                const timeDisplay = el('time');
                                const iconPlay = el('icon-play');
                                const iconPause = el('icon-pause');
                                const iconVolume = el('icon-volume');
                                const iconMuted = el('icon-muted');
                                const iconExpand = el('icon-expand');
                                const iconCollapse = el('icon-collapse');
                                const volumeSlider = el('volume');
                                const speedBtn = el('speed');
                                const pipBtn = el('pip');

                                const SPEEDS = [0.5, 0.75, 1, 1.25, 1.5, 1.75, 2];
                                let idleTimer = null;
                                let ready = false;

                                function formatTime(seconds) {
                                    if (isNaN(seconds)) return "00:00";
                                    const m = Math.floor(seconds / 60);
                                    const s = Math.floor(seconds % 60);
                                    return (m < 10 ? "0" + m : m) + ":" + (s < 10 ? "0" + s : s);
                                }

                                function showPlaying(playing) {
                                    iconPlay.style.display = playing ? 'none' : 'block';
                                    iconPause.style.display = playing ? 'block' : 'none';
                                    el('play').setAttribute('aria-label', playing ? 'Pause' : 'Play');
                                    if (!playing) wake(false);
                                }

                                function updateDisplay() {
                                    if (!ready) return;
                                    const currentRel = Math.max(0, media.getTime() - startSec);
                                    const durationRel = Math.max(0, endSec - startSec);

                                    seekBar.max = durationRel;
                                    seekBar.value = currentRel;
                                    timeDisplay.textContent = formatTime(currentRel) + " / " + formatTime(durationRel);
                                }

                                function togglePlay() {
                                    if (media.isPaused()) {
                                        if (endSec !== null && media.getTime() >= endSec) media.setTime(startSec);
                                        media.play();
                                    } else {
                                        media.pause();
                                    }
                                }

                                function skip(seconds) {
                                    const target = media.getTime() + seconds;
                                    media.setTime(Math.min(Math.max(target, startSec ?? 0), endSec ?? media.getDuration()));
                                    updateDisplay();
                                }

                                media.on('play', () => showPlaying(true));
                                media.on('pause', () => showPlaying(false));
                                media.on('ended', () => showPlaying(false));

                                el('play').addEventListener('click', togglePlay);
                                media.clickTarget.addEventListener('click', togglePlay);
                                media.clickTarget.addEventListener('dblclick', toggleFullscreen);
                                el('back').addEventListener('click', () => skip(-10));
                                el('forward').addEventListener('click', () => skip(10));

                                // Keep playback inside the clip window.
                                media.on('time', function() {
                                    const now = media.getTime();
                                    if (startSec !== null && now < startSec) {
                                        media.setTime(startSec);
                                    }
                                    if (endSec !== null && now >= endSec && !media.isPaused()) {
                                        media.pause();
                                        media.setTime(endSec);
                                    }
                                    updateDisplay();
                                });

                                seekBar.addEventListener('input', function() {
                                    media.setTime((startSec ?? 0) + parseFloat(seekBar.value));
                                    updateDisplay();
                                });

                                // Volume
                                function showMuted() {
                                    const muted = media.isMuted() || media.getVolume() === 0;
                                    iconVolume.style.display = muted ? 'none' : 'block';
                                    iconMuted.style.display = muted ? 'block' : 'none';
                                    el('mute').setAttribute('aria-label', muted ? 'Unmute' : 'Mute');
                                }
                                el('mute').addEventListener('click', function() {
                                    media.setMuted(!media.isMuted());
                                    if (!media.isMuted() && media.getVolume() === 0) media.setVolume(1);
                                    volumeSlider.value = media.isMuted() ? 0 : media.getVolume();
                                    showMuted();
                                });
                                volumeSlider.addEventListener('input', function() {
                                    media.setVolume(parseFloat(volumeSlider.value));
                                    media.setMuted(media.getVolume() === 0);
                                    showMuted();
                                });

                                // Playback speed
                                speedBtn.addEventListener('click', function() {
                                    const next = SPEEDS[(SPEEDS.indexOf(media.getRate()) + 1) % SPEEDS.length];
                                    media.setRate(next);
                                    speedBtn.textContent = next + 'x';
                                });

                                // Picture in picture, where the browser supports it
                                if (media.pip) {
                                    pipBtn.style.display = 'flex';
                                    pipBtn.addEventListener('click', media.pip);
                                }

                                // Fullscreen
                                function fullscreenElement() {
                                    return document.fullscreenElement || document.webkitFullscreenElement || null;
                                }
                                function toggleFullscreen() {
                                    if (fullscreenElement()) {
                                        (document.exitFullscreen || document.webkitExitFullscreen).call(document);
                                    } else if (container.requestFullscreen) {
                                        container.requestFullscreen().catch(() => {});
                                    } else if (container.webkitRequestFullscreen) {
                                        container.webkitRequestFullscreen();
                                    } else if (media.nativeFullscreen) {
                                        media.nativeFullscreen();
                                    }
                                }
                                function showFullscreen() {
                                    const isFull = fullscreenElement() === container;
                                    iconExpand.style.display = isFull ? 'none' : 'block';
                                    iconCollapse.style.display = isFull ? 'block' : 'none';
                                    el('fullscreen').setAttribute('aria-label', isFull ? 'Exit fullscreen' : 'Fullscreen');
                                }
                                el('fullscreen').addEventListener('click', toggleFullscreen);
                                document.addEventListener('fullscreenchange', showFullscreen);
                                document.addEventListener('webkitfullscreenchange', showFullscreen);

                                // Hide the controls while playing and untouched, so the video is unobstructed.
                                function wake(scheduleHide) {
                                    container.classList.remove('is-idle');
                                    clearTimeout(idleTimer);
                                    if (scheduleHide !== false && !media.isPaused()) {
                                        idleTimer = setTimeout(() => container.classList.add('is-idle'), 2500);
                                    }
                                }
                                container.addEventListener('mousemove', () => wake(true));
                                container.addEventListener('mouseleave', () => { if (!media.isPaused()) container.classList.add('is-idle') });
                                container.addEventListener('touchstart', () => wake(true), { passive: true });

                                // Keyboard shortcuts once the player has focus.
                                container.addEventListener('keydown', function(event) {
                                    const key = event.key.toLowerCase();
                                    if ([' ', 'k', 'f', 'm', 'arrowleft', 'arrowright'].includes(key)) event.preventDefault();

                                    if (key === ' ' || key === 'k') togglePlay();
                                    else if (key === 'f') toggleFullscreen();
                                    else if (key === 'm') el('mute').click();
                                    else if (key === 'arrowleft') skip(-10);
                                    else if (key === 'arrowright') skip(10);
                                    wake(true);
                                });

                                // Resume: say where playback picks up, with a way back to the start.
                                const resumeNote = el('resume');
                                if (resumeNote && options.resumeAt) {
                                    el('resume-time').textContent = formatTime(Math.max(0, options.resumeAt - (startSec ?? 0)));
                                    resumeNote.hidden = false;
                                    let hideTimer = null;
                                    media.on('play', () => {
                                        clearTimeout(hideTimer);
                                        hideTimer = setTimeout(() => { resumeNote.hidden = true; }, 5000);
                                    });
                                    el('resume-restart').addEventListener('click', function(event) {
                                        event.stopPropagation();
                                        resumeNote.hidden = true;
                                        media.setTime(startSec ?? 0);
                                        updateDisplay();
                                    });
                                }

                                // Save the position as they watch: every 10s while playing, and on
                                // pause, seek, end, tab switch and leaving the page. Nothing is saved
                                // until playback has started, so opening a lesson and leaving can't
                                // wipe a saved position with 0.
                                if (options.saveUrl) {
                                    let hasPlayed = false, lastSaved = null, lastSaveAt = 0;
                                    const token = document.querySelector('meta[name="csrf-token"]')?.content;

                                    const save = function() {
                                        if (!hasPlayed || !ready) return;
                                        const position = media.getTime();
                                        if (!isFinite(position) || (lastSaved !== null && Math.abs(position - lastSaved) < 1)) return;
                                        lastSaved = position;
                                        lastSaveAt = Date.now();
                                        const duration = media.getDuration();
                                        fetch(options.saveUrl, {
                                            method: 'POST',
                                            keepalive: true,
                                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                                            body: JSON.stringify({ position: position, total: isFinite(duration) && duration > 0 ? duration : null }),
                                        }).catch(() => {});
                                    };

                                    media.on('play', () => { hasPlayed = true; });
                                    media.on('time', () => { if (!media.isPaused() && Date.now() - lastSaveAt > 10000) save(); });
                                    media.on('pause', save);
                                    media.on('ended', save);
                                    seekBar.addEventListener('change', save);

                                    const onHide = () => { if (document.visibilityState === 'hidden') save(); };
                                    const onLeave = function() {
                                        save();
                                        // wire:navigate swaps the page without unloading it: stop
                                        // listening once this player is gone.
                                        if (!container.isConnected) {
                                            document.removeEventListener('visibilitychange', onHide);
                                            document.removeEventListener('livewire:navigating', onLeave);
                                            window.removeEventListener('pagehide', onLeave);
                                        }
                                    };
                                    document.addEventListener('visibilitychange', onHide);
                                    document.addEventListener('livewire:navigating', onLeave);
                                    window.addEventListener('pagehide', onLeave);
                                }

                                // Registered last: a <video> that already has metadata fires this at once.
                                media.on('ready', function() {
                                    const duration = media.getDuration();
                                    if (startSec === null) startSec = 0;
                                    if (endSec === null || (duration && endSec > duration)) endSec = duration;
                                    ready = true;

                                    if (options.resumeAt && !options.resumeHandled) media.setTime(options.resumeAt);
                                    else if (!options.resumeAt && startSec > 0) media.setTime(startSec);
                                    showMuted();
                                    updateDisplay();
                                });

                                showMuted();
                                showFullscreen();
                            };
                        </script>
                    @endonce

                    <script>
                        (function() {
                            const container = document.getElementById('video-container-{{ $uid }}');
                            if (!container || container.dataset.playerReady) return;
                            container.dataset.playerReady = '1';

                            // The content can be clipped to a section of the source video.
                            let startSec = {{ $startSeconds ?? 'null' }};
                            let endSec = {{ $endSeconds ?? 'null' }};

                            // Where this viewer stopped last time, if it's worth resuming.
                            const resumeAt = {{ $resumeAt ?? 'null' }};

                            @if($youtubeId)
                                // YouTube starts at the resume point itself: seeking an unstarted
                                // YouTube player would make it start playing on its own.
                                const media = window.coursePlayerYoutubeMedia('yt-player-{{ $uid }}', @js($youtubeId), resumeAt ? Math.floor(resumeAt) : startSec, endSec, container.querySelector('[data-role="shield"]'));
                            @else
                                const media = window.coursePlayerVideoMedia(document.getElementById('course-video-{{ $uid }}'));
                            @endif

                            window.initCoursePlayer(container, media, startSec, endSec, {
                                resumeAt: resumeAt,
                                resumeHandled: {{ $youtubeId ? 'true' : 'false' }},
                                saveUrl: @js(route('content.position', $singleContent->id)),
                            });
                        })();
                    </script>
            @elseif($type === 'LinkContent')
                <div style="padding: 30px; background: rgb(var(--c-gray-50)); border-radius: 8px; border: 1px solid rgb(var(--c-gray-200)); text-align: center;">
                    <div style="margin-bottom: 20px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="none" viewBox="0 0 24 24" style="stroke: rgb(var(--c-indigo-600)); margin: 0 auto 12px; display: block;">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                        </svg>
                        <h3 style="font-size: 1.25rem; font-weight: 600; color: rgb(var(--c-gray-900)); margin-bottom: 8px;">External Resource Link</h3>
                        @if($contentable->description)
                            <p style="color: rgb(var(--c-gray-600)); font-size: 0.95rem; max-width: 600px; margin: 0 auto 20px; line-height: 1.5;">{{ $contentable->description }}</p>
                        @endif
                    </div>

                    <a href="{{ $contentable->url }}" target="_blank" rel="noopener noreferrer" style="display: inline-flex; align-items: center; gap: 8px; background-color: #4F46E5; color: white; padding: 12px 24px; border-radius: 8px; font-weight: 600; text-decoration: none; box-shadow: 0 4px 6px -1px rgba(79, 70, 229, 0.2); transition: background-color 0.2s;">
                        Visit Resource
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                        </svg>
                    </a>
                </div>
            @elseif($type === 'QuizContent')
                <div style="padding: 24px; background: rgb(var(--c-gray-50)); border-radius: 12px; border: 1px solid rgb(var(--c-gray-200));">
                    @if($contentable->description)
                        <div style="margin-bottom: 24px; color: rgb(var(--c-gray-600)); font-size: 0.95rem; line-height: 1.5; background: rgb(var(--c-indigo-50)); border: 1px solid rgb(var(--c-indigo-200)); padding: 14px 18px; border-radius: 8px;">
                            💡 {{ $contentable->description }}
                        </div>
                    @endif

                    @if($moduleContent->quizScoreFor(auth()->user()))
                        <div style="margin-bottom: 24px; padding: 16px 20px; background: rgb(var(--c-emerald-50)); border: 1px solid rgb(var(--c-emerald-200)); border-radius: 8px; display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <h4 style="margin: 0; color: rgb(var(--c-emerald-800)); font-size: 1rem; font-weight: 700;">Quiz Completed!</h4>
                                <p style="margin: 4px 0 0 0; color: rgb(var(--c-emerald-700)); font-size: 0.875rem;">Your score has been calculated and saved.</p>
                            </div>
                            <div style="font-size: 1.25rem; font-weight: 800; color: rgb(var(--c-emerald-600)); background: rgb(var(--c-white)); padding: 8px 18px; border-radius: 8px; border: 1px solid rgb(var(--c-emerald-200));">
                                Score: {{ $moduleContent->quizScoreFor(auth()->user()) }}
                            </div>
                        </div>
                    @endif

                    <form action="{{ route('content.submit-quiz', $moduleContent->id) }}" method="POST">
                        @csrf
                        @php
                            $questions = $contentable->questions ?? [];
                        @endphp

                        @foreach($questions as $qIndex => $q)
                            <div style="margin-bottom: 24px; padding: 20px; background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-200)); border-radius: 8px; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                                <div style="display: flex; gap: 8px; align-items: flex-start; margin-bottom: 12px;">
                                    <span style="background: #4F46E5; color: white; border-radius: 9999px; width: 24px; height: 24px; display: inline-flex; align-items: center; justify-content: center; font-size: 0.75rem; font-weight: 700; flex-shrink: 0; margin-top: 2px;">
                                        {{ $qIndex + 1 }}
                                    </span>
                                    <h4 style="margin: 0; font-size: 1rem; font-weight: 600; color: rgb(var(--c-gray-900)); line-height: 1.4;">
                                        {{ $q['question'] }}
                                    </h4>
                                </div>

                                @php
                                    $isMultipleChoice = count($q['correct_answers'] ?? []) > 1;
                                @endphp

                                <p style="margin: 0 0 12px 32px; font-size: 0.75rem; color: rgb(var(--c-gray-500)); font-style: italic;">
                                    @if($isMultipleChoice)
                                        (Select all correct answers - multiple selection supported)
                                    @else
                                        (Select the correct answer)
                                    @endif
                                </p>

                                <div style="margin-left: 32px; display: flex; flex-direction: column; gap: 10px;">
                                    @foreach($q['options'] as $oIndex => $option)
                                        <label style="display: flex; align-items: center; gap: 10px; padding: 10px 14px; background: rgb(var(--c-gray-50)); border: 1px solid rgb(var(--c-gray-200)); border-radius: 6px; cursor: pointer; transition: all 0.2s; user-select: none;">
                                            <input type="checkbox" name="answers[{{ $qIndex }}][]" value="{{ $oIndex }}" style="width: 16px; height: 16px; accent-color: rgb(var(--c-indigo-600)); cursor: pointer;">
                                            <span style="font-size: 0.9rem; color: rgb(var(--c-gray-700)); font-weight: 500;">
                                                <strong style="color: rgb(var(--c-gray-500)); margin-right: 4px;">{{ chr(65 + $oIndex) }}.</strong> {{ $option }}
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach

                        <div style="display: flex; justify-content: flex-end; margin-top: 20px;">
                            <button type="submit" style="background-color: #4F46E5; color: white; border: none; padding: 12px 28px; border-radius: 8px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; box-shadow: 0 4px 6px -1px rgba(79, 70, 229, 0.2);">
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                </svg>
                                {{ $moduleContent->isCompletedFor(auth()->user()) ? 'Resubmit Quiz' : 'Submit Quiz Answers' }}
                            </button>
                        </div>
                    </form>
                </div>
            @elseif($type === 'LiveClassContent')
                @php
                    $status = $contentable->status();
                    $palette = match ($status) {
                        'live' => ['bg' => 'rgb(var(--c-red-50))', 'border' => 'rgb(var(--c-red-200))', 'accent' => 'rgb(var(--c-red-600))', 'label' => 'Live now'],
                        'ended' => ['bg' => 'rgb(var(--c-gray-50))', 'border' => 'rgb(var(--c-gray-200))', 'accent' => 'rgb(var(--c-gray-500))', 'label' => 'Ended'],
                        default => ['bg' => 'rgb(var(--c-violet-50))', 'border' => 'rgb(var(--c-violet-200))', 'accent' => 'rgb(var(--c-violet-700))', 'label' => 'Upcoming'],
                    };
                @endphp

                <div style="padding: 24px; background: {{ $palette['bg'] }}; border: 1px solid {{ $palette['border'] }}; border-radius: 12px;">
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;">
                        <div>
                            <span style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: {{ $palette['accent'] }};">
                                @if($status === 'live')
                                    <span style="width: 8px; height: 8px; border-radius: 9999px; background: {{ $palette['accent'] }}; display: inline-block;"></span>
                                @endif
                                {{ $palette['label'] }}
                            </span>
                            <h3 style="margin: 8px 0 0; font-size: 1.25rem; font-weight: 700; color: rgb(var(--c-gray-900));">
                                {{ $contentable->title ?? 'Live Class' }}
                            </h3>
                            <div style="margin-top: 10px; display: flex; flex-direction: column; gap: 4px; font-size: 0.9rem; color: rgb(var(--c-gray-700));">
                                <span style="display: flex; align-items: center; gap: 8px;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                    {{ $contentable->starts_at->format('l, j F Y') }}
                                </span>
                                <span style="display: flex; align-items: center; gap: 8px;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    {{ $contentable->starts_at->format('H:i') }} – {{ $contentable->endsAt()->format('H:i') }}
                                    <span style="color: rgb(var(--c-gray-500));">({{ $contentable->duration_minutes ?: 60 }} min)</span>
                                </span>
                                @if($status === 'upcoming')
                                    <span style="color: rgb(var(--c-gray-500)); font-size: 0.85rem;">Starts {{ $contentable->starts_at->diffForHumans() }}</span>
                                @endif
                            </div>
                        </div>

                        <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 6px;">
                            @if($contentable->canJoin() && $status !== 'ended')
                                <a href="{{ $contentable->join_link }}" target="_blank" rel="noopener noreferrer"
                                   style="display: inline-flex; align-items: center; gap: 8px; background: {{ $palette['accent'] }}; color: white; padding: 12px 24px; border-radius: 8px; font-weight: 600; text-decoration: none;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                    </svg>
                                    {{ $status === 'live' ? 'Join now' : 'Join class' }}
                                </a>
                            @elseif($contentable->canJoin())
                                <a href="{{ $contentable->join_link }}" target="_blank" rel="noopener noreferrer" style="font-size: 0.85rem; color: rgb(var(--c-indigo-600)); text-decoration: underline;">
                                    Open class link
                                </a>
                            @elseif(!$contentable->is_join_enabled)
                                <span style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.85rem; color: rgb(var(--c-gray-500)); background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-200)); padding: 8px 14px; border-radius: 8px;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                    </svg>
                                    Joining is closed
                                </span>
                            @else
                                <span style="font-size: 0.85rem; color: rgb(var(--c-gray-500)); font-style: italic; max-width: 220px; text-align: right;">
                                    No link yet — your instructor will share it.
                                </span>
                            @endif

                            @if($status !== 'ended')
                                <div x-data="{ open: false }" @click.outside="open = false" style="position: relative;">
                                    <button type="button" @click="open = !open"
                                            style="display: inline-flex; align-items: center; gap: 6px; background: rgb(var(--c-white)); color: rgb(var(--c-gray-700)); border: 1px solid rgb(var(--c-gray-300)); padding: 8px 14px; border-radius: 8px; font-size: 0.85rem; font-weight: 600; cursor: pointer;">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                        </svg>
                                        Add to calendar
                                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" :style="open ? 'transform: rotate(180deg);' : ''">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>

                                    <div x-show="open" x-transition style="display: none; position: absolute; top: 100%; right: 0; margin-top: 6px; background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-200)); border-radius: 8px; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); min-width: 210px; z-index: 40; overflow: hidden;">
                                        <a href="{{ $contentable->googleCalendarUrl() }}" target="_blank" rel="noopener noreferrer" @click="open = false"
                                           style="display: block; padding: 10px 14px; font-size: 0.85rem; color: rgb(var(--c-gray-700)); text-decoration: none; border-bottom: 1px solid rgb(var(--c-gray-100));">
                                            Google Calendar
                                        </a>
                                        <a href="{{ route('live-class.ics', $contentable->id) }}" @click="open = false"
                                           style="display: block; padding: 10px 14px; font-size: 0.85rem; color: rgb(var(--c-gray-700)); text-decoration: none;">
                                            Apple / Outlook (.ics)
                                        </a>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>

                    @if($contentable->description)
                        <div style="margin-top: 20px; padding-top: 16px; border-top: 1px solid {{ $palette['border'] }}; color: rgb(var(--c-gray-700)); font-size: 0.95rem; line-height: 1.6;">
                            {!! nl2br(e($contentable->description)) !!}
                        </div>
                    @endif
                </div>
            @elseif($type === 'SessionContent')
                <!-- Each viewer gets their own session on this block, managed inside the panel. -->
                <livewire:sessions.content-panel :session-content="$contentable->id" :key="'session-panel-' . $contentable->id" />
            @elseif($type == 'ImageContent')
                <div class="cs-image cs-bleed">
                    <img src="{{ $contentable->file_url }}" alt="{{ $contentable->name }}">
                </div>
            @else
                <div style="color: rgb(var(--c-gray-500)); text-align: center; padding: 40px;">
                    Content not available.
                </div>
            @endif

            @if($singleContent->pivot->is_exercise)
                @php
                    $exerciseAnswer = $singleContent->pivot->exerciseAnswerFor(auth()->user());
                @endphp
                <div style="margin-top: 24px; padding: 24px; border: 1px solid rgb(var(--c-amber-300)); background: rgb(var(--c-amber-50)); border-radius: 12px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 12px;">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span style="font-size: 1.25rem;">📝</span>
                            <h3 style="font-size: 1.1rem; font-weight: 700; color: rgb(var(--c-amber-800)); margin: 0;">Exercise Submission Required</h3>
                        </div>
                        @php
                            $submissionCount = $singleContent->pivot->exerciseAnswers()
                                ->where(function ($q) {
                                    $q->whereNotNull('submission_link')->orWhereNotNull('submission_file_path');
                                })->count();
                        @endphp
                        @if($this->canManage)
                        <button type="button" wire:click="openScoring({{ $singleContent->pivot->id }})" style="background: rgb(var(--c-white)); color: rgb(var(--c-amber-800)); border: 1px solid rgb(var(--c-amber-500)); padding: 8px 14px; border-radius: 8px; font-weight: 600; font-size: 0.85rem; cursor: pointer; display: inline-flex; align-items: center; gap: 8px;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                            </svg>
                            Submissions &amp; Scoring
                            <span style="background: rgb(var(--c-amber-100)); border: 1px solid rgb(var(--c-amber-300)); border-radius: 9999px; padding: 0 7px; font-size: 0.75rem; font-weight: 700;">{{ $submissionCount }}</span>
                        </button>
                        @endif
                    </div>

                    @php
                        $pivotId = $singleContent->pivot->id;
                    @endphp

                    @error("submission.$pivotId")
                        <div style="background-color: rgb(var(--c-red-100)); color: rgb(var(--c-red-600)); border: 1px solid rgb(var(--c-red-300)); padding: 10px 14px; border-radius: 6px; margin-bottom: 16px; font-size: 0.875rem;">
                            {{ $message }}
                        </div>
                    @enderror

                    @if($exerciseAnswer && ($exerciseAnswer->submission_link || $exerciseAnswer->submission_file_path || $exerciseAnswer->score))
                        <div style="background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-amber-200)); border-radius: 8px; padding: 16px; margin-bottom: 16px;">
                            <h4 style="font-size: 0.9rem; font-weight: 600; color: rgb(var(--c-amber-900)); margin-top: 0; margin-bottom: 8px;">Your Submitted Exercise Details:</h4>
                            @if($exerciseAnswer->submission_link)
                                <div style="margin-bottom: 6px; font-size: 0.9rem;">
                                    <strong>Answer Link:</strong>
                                    <a href="{{ $exerciseAnswer->submission_link }}" target="_blank" rel="noopener noreferrer" style="color: rgb(var(--c-blue-600)); text-decoration: underline;">
                                        {{ $exerciseAnswer->submission_link }}
                                    </a>
                                </div>
                            @endif
                            @if($exerciseAnswer->submission_file_path)
                                <div style="margin-bottom: 6px; font-size: 0.9rem;">
                                    <strong>Submitted File:</strong>
                                    <a href="{{ asset('storage/' . $exerciseAnswer->submission_file_path) }}" target="_blank" style="color: rgb(var(--c-blue-600)); text-decoration: underline;">
                                        Download File
                                    </a>
                                </div>
                            @endif
                            @if($exerciseAnswer->score)
                                <div style="font-size: 0.9rem;">
                                    <strong>Score:</strong>
                                    <span style="font-weight: 700; color: rgb(var(--c-amber-600)); background: rgb(var(--c-amber-100)); border: 1px solid rgb(var(--c-amber-300)); padding: 2px 10px; border-radius: 6px;">
                                        {{ $exerciseAnswer->score }}
                                    </span>
                                </div>
                            @endif
                        </div>
                    @endif

                    <form wire:submit="submitExercise({{ $pivotId }})"
                          x-data="{ progress: 0, uploading: false }"
                          x-on:livewire-upload-start="uploading = true; progress = 0"
                          x-on:livewire-upload-finish="uploading = false; progress = 100"
                          x-on:livewire-upload-cancel="uploading = false"
                          x-on:livewire-upload-error="uploading = false"
                          x-on:livewire-upload-progress="progress = $event.detail.progress">
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap: 16px; margin-bottom: 16px;">
                            <div>
                                <label style="display: block; font-size: 0.875rem; font-weight: 600; color: rgb(var(--c-amber-900)); margin-bottom: 6px;">Provide Answer Link</label>
                                <input type="url" wire:model="submissionLinks.{{ $pivotId }}" style="width: 100%; padding: 8px 12px; border: 1px solid rgb(var(--c-gray-300)); border-radius: 6px; font-size: 0.875rem; outline: none;" placeholder="https://github.com/... or Google Doc URL">
                                @error("submissionLinks.$pivotId") <span style="color: rgb(var(--c-red-600)); font-size: 0.75rem; display: block; margin-top: 4px;">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label style="display: block; font-size: 0.875rem; font-weight: 600; color: rgb(var(--c-amber-900)); margin-bottom: 6px;">Or Upload Answer File</label>
                                <input type="file" wire:model="submissionFiles.{{ $pivotId }}" style="width: 100%; padding: 6px 12px; background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-300)); border-radius: 6px; font-size: 0.875rem;">
                                @error("submissionFiles.$pivotId") <span style="color: rgb(var(--c-red-600)); font-size: 0.75rem; display: block; margin-top: 4px;">{{ $message }}</span> @enderror
                                @if(isset($submissionFiles[$pivotId]) && $submissionFiles[$pivotId])
                                    <span style="font-size: 0.75rem; color: rgb(var(--c-emerald-800)); display: block; margin-top: 4px;">
                                        Ready: {{ $submissionFiles[$pivotId]->getClientOriginalName() }}
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div x-show="uploading" style="display: none; margin-bottom: 16px;">
                            <div style="font-size: 0.75rem; color: rgb(var(--c-amber-900)); margin-bottom: 4px;">Uploading… <span x-text="progress + '%'"></span></div>
                            <div style="width: 100%; background: rgb(var(--c-amber-200)); border-radius: 4px;">
                                <div :style="`width: ${progress}%`" style="height: 8px; background: #D97706; border-radius: 4px; transition: width 0.2s;"></div>
                            </div>
                        </div>

                        <div style="display: flex; justify-content: flex-end; align-items: center; margin-top: 16px;">
                            <button type="submit" x-bind:disabled="uploading" wire:loading.attr="disabled" wire:target="submitExercise" style="background-color: #D97706; color: white; border: none; padding: 10px 24px; border-radius: 8px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; box-shadow: 0 2px 4px rgba(217, 119, 6, 0.2);">
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                </svg>
                                {{ ($exerciseAnswer && ($exerciseAnswer->submission_link || $exerciseAnswer->submission_file_path || $exerciseAnswer->score)) ? 'Update Submission' : 'Submit Answer' }}
                            </button>
                        </div>
                    </form>
                </div>
            @endif
            @endif

            @if($this->canManage)
                @if($addingType && (string) $addingAfter === (string) $singleContent->id)
                    <div style="margin-top: 24px;">
                        <livewire:create-content-form :moduleContentId="$moduleContent->id" :type="$addingType" :insertAfter="$singleContent->id" :inline="true" :key="'add-' . $addingType . '-' . $singleContent->id" />
                    </div>
                @elseif(! $loop->last)
                    <x-block-inserter variant="between" :after="$singleContent->id" />
                @endif
            @endif
            </div>
        @empty
            <div style="color: rgb(var(--c-gray-500)); text-align: center; padding: 40px 20px 24px;">
                No content added yet.@if($this->canManage) Drop a file or paste a link below to get started.@endif
            </div>
        @endforelse
        </div>

        @if($this->canManage)
            <div style="margin-top: 28px;">
                @if($addingType && $addingAfter === 'end')
                    <livewire:create-content-form :moduleContentId="$moduleContent->id" :type="$addingType" :inline="true" :key="'add-' . $addingType . '-end'" />
                @else
                    <x-block-inserter variant="bar" />
                @endif
            </div>
        @endif

        @if($this->canManage && $removedContentId)
            {{-- The removal only becomes permanent once this notice closes. --}}
            <div class="cs-undo" role="status" wire:key="undo-{{ $removedContentId }}"
                 x-data="{
                    timer: null,
                    init() { this.timer = setTimeout(() => $wire.purgeRemovedItems({{ $removedContentId }}), 8000); },
                    destroy() { clearTimeout(this.timer); },
                 }">
                <span>Block deleted.</span>
                <button type="button" x-on:click="clearTimeout(timer); $wire.undoDeleteContentItem()">Undo</button>
                <button type="button" x-on:click="clearTimeout(timer); $wire.purgeRemovedItems({{ $removedContentId }})" aria-label="Dismiss" style="color: rgb(var(--c-gray-400)); font-weight: 400;">✕</button>
            </div>
        @endif

        {{-- Desktop: hides while the reader scrolls down and comes back on scrolling up,
             after a short pause, or at the end of the lesson (see .cs-footer.is-tucked). --}}
        <div class="cs-footer"
             x-data="{
                tucked: false, lastY: 0, idle: null, pane: null,
                init() {
                    this.pane = this.$el.closest('.content-read');
                    if (!this.pane) return;
                    this.lastY = this.pane.scrollTop;
                    this.onScroll = () => {
                        const y = this.pane.scrollTop;
                        const atEnd = y + this.pane.clientHeight >= this.pane.scrollHeight - 80;
                        if (atEnd || y < this.lastY - 4) this.tucked = false;
                        else if (y > this.lastY + 4) this.tucked = true;
                        this.lastY = y;
                        clearTimeout(this.idle);
                        this.idle = setTimeout(() => this.tucked = false, 900);
                    };
                    this.pane.addEventListener('scroll', this.onScroll, { passive: true });
                },
                destroy() {
                    this.pane?.removeEventListener('scroll', this.onScroll);
                    clearTimeout(this.idle);
                },
             }"
             :class="{ 'is-tucked': tucked }"
             style="margin-top: 30px; padding-top: 20px; border-top: 1px solid rgb(var(--c-gray-200)); display: flex; justify-content: flex-end; align-items: center; gap: 12px; flex-wrap: wrap;">
            <div class="cs-complete">
                @if($moduleContent->isCompletedFor(auth()->user()))
                    <button type="button" wire:click="toggleComplete" wire:confirm="Mark this lesson as not completed?" wire:loading.attr="disabled" wire:target="toggleComplete" style="background-color: rgb(var(--c-emerald-50)); color: rgb(var(--c-emerald-600)); border: 1px solid rgb(var(--c-emerald-200)); padding: 10px 20px; border-radius: 8px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: all 0.2s;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                        Completed <span class="cs-unmark-hint">(Click to unmark)</span>
                    </button>
                @else
                    <button type="button" wire:click="toggleComplete" wire:loading.attr="disabled" wire:target="toggleComplete" style="background-color: #4F46E5; color: white; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: all 0.2s;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                        Mark as Completed
                    </button>
                @endif
            </div>

            @if($this->nextModuleContent)
                <a href="{{ route('content.show', $this->nextModuleContent->id) }}" wire:navigate
                   style="background-color: rgb(var(--c-indigo-50)); color: rgb(var(--c-indigo-600)); border: 1px solid rgb(var(--c-indigo-200)); text-decoration: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; display: flex; align-items: center; gap: 8px; transition: all 0.2s;">
                    <span class="cs-next-label">Next: {{ \Illuminate\Support\Str::limit($this->nextModuleContent->label ?? 'Content', 32) }}</span>
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                    </svg>
                </a>
            @else
                <span style="color: rgb(var(--c-gray-500)); font-size: 14px; font-weight: 600; padding: 10px 4px;">
                    You've reached the last content in this course.
                </span>
            @endif
        </div>
    </div>

    @endif

    @if($this->scoringPivot)
        @php
            $scoringContent = $this->scoringPivot->content;
            $scoringRows = $this->scoringRows;
            $scoredCount = $scoringRows->filter(fn ($row) => $row['answer'] && $row['answer']->score)->count();
        @endphp
        <div style="position: fixed; inset: 0; background-color: rgba(17, 24, 39, 0.6); z-index: 60; display: flex; align-items: center; justify-content: center; padding: 24px;">
            <div style="background: rgb(var(--c-white)); border-radius: 12px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.2); width: 100%; max-width: 68rem; max-height: 88vh; display: flex; flex-direction: column; overflow: hidden;">

                <div style="padding: 20px 24px; border-bottom: 1px solid rgb(var(--c-gray-200)); display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;">
                    <div>
                        <h2 style="margin: 0; font-size: 1.15rem; font-weight: 700; color: rgb(var(--c-gray-900));">Exercise Submissions &amp; Scoring</h2>
                        <p style="margin: 4px 0 0 0; font-size: 0.85rem; color: rgb(var(--c-gray-500));">
                            {{ $moduleContent->label ?? 'Content' }}
                            @if($scoringContent)
                                &middot; {{ $contentTypeLabels[class_basename($scoringContent->contentable_type)] ?? 'Content' }}
                            @endif
                            &middot; {{ $scoredCount }}/{{ $scoringRows->count() }} scored
                        </p>
                    </div>
                    <button type="button" wire:click="closeScoring" style="background: none; border: none; cursor: pointer; color: rgb(var(--c-gray-500)); padding: 4px; line-height: 0;" title="Close">
                        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div style="overflow: auto; flex: 1;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 0.875rem;">
                        <thead>
                            <tr style="background: rgb(var(--c-gray-50)); position: sticky; top: 0; z-index: 1;">
                                <th style="text-align: left; padding: 10px 24px; font-size: 0.72rem; letter-spacing: 0.05em; text-transform: uppercase; color: rgb(var(--c-gray-500)); border-bottom: 1px solid rgb(var(--c-gray-200));">Student</th>
                                <th style="text-align: left; padding: 10px 16px; font-size: 0.72rem; letter-spacing: 0.05em; text-transform: uppercase; color: rgb(var(--c-gray-500)); border-bottom: 1px solid rgb(var(--c-gray-200));">Submission</th>
                                <th style="text-align: left; padding: 10px 16px; font-size: 0.72rem; letter-spacing: 0.05em; text-transform: uppercase; color: rgb(var(--c-gray-500)); border-bottom: 1px solid rgb(var(--c-gray-200)); white-space: nowrap;">Submitted</th>
                                <th style="text-align: left; padding: 10px 24px; font-size: 0.72rem; letter-spacing: 0.05em; text-transform: uppercase; color: rgb(var(--c-gray-500)); border-bottom: 1px solid rgb(var(--c-gray-200)); width: 220px;">Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($scoringRows as $row)
                                @php
                                    $rowUser = $row['user'];
                                    $answer = $row['answer'];
                                    $hasSubmission = $answer && ($answer->submission_link || $answer->submission_file_path);
                                @endphp
                                <tr style="border-bottom: 1px solid rgb(var(--c-gray-100)); {{ $rowUser->id === auth()->id() ? 'background: rgb(var(--c-gray-50));' : '' }}">
                                    <td style="padding: 12px 24px; vertical-align: top;">
                                        <div style="font-weight: 600; color: rgb(var(--c-gray-900));">
                                            {{ $rowUser->displayName() }}
                                            @if($rowUser->id === auth()->id())
                                                <span style="font-size: 0.7rem; font-weight: 600; color: rgb(var(--c-indigo-600)); background: rgb(var(--c-indigo-50)); border: 1px solid rgb(var(--c-indigo-200)); padding: 1px 6px; border-radius: 9999px; margin-left: 4px;">You</span>
                                            @endif
                                        </div>
                                        <div style="color: rgb(var(--c-gray-500)); font-size: 0.8rem;">{{ $rowUser->email }}</div>
                                    </td>
                                    <td style="padding: 12px 16px; vertical-align: top;">
                                        @if($hasSubmission)
                                            @if($answer->submission_link)
                                                <div style="margin-bottom: 4px;">
                                                    <a href="{{ $answer->submission_link }}" target="_blank" rel="noopener noreferrer" style="color: rgb(var(--c-blue-600)); text-decoration: underline; word-break: break-all;">
                                                        {{ \Illuminate\Support\Str::limit($answer->submission_link, 60) }}
                                                    </a>
                                                </div>
                                            @endif
                                            @if($answer->submission_file_path)
                                                <a href="{{ asset('storage/' . $answer->submission_file_path) }}" target="_blank" style="display: inline-flex; align-items: center; gap: 6px; color: rgb(var(--c-blue-600)); text-decoration: underline;">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                                    </svg>
                                                    Download file
                                                </a>
                                            @endif
                                        @else
                                            <span style="color: rgb(var(--c-gray-400)); font-style: italic;">No submission yet</span>
                                        @endif
                                    </td>
                                    <td style="padding: 12px 16px; vertical-align: top; color: rgb(var(--c-gray-500)); white-space: nowrap;">
                                        {{ $hasSubmission && $answer->updated_at ? $answer->updated_at->format('M j, Y H:i') : '—' }}
                                    </td>
                                    <td style="padding: 12px 24px; vertical-align: top;">
                                        <div style="display: flex; align-items: center; gap: 6px;">
                                            <input type="number" step="any" wire:model="scoreInputs.{{ $rowUser->id }}.obtained" placeholder="9" style="width: 72px; padding: 6px 10px; border: 1px solid rgb(var(--c-gray-300)); border-radius: 6px; font-size: 0.875rem; outline: none;">
                                            <span style="font-weight: 700; color: rgb(var(--c-gray-500));">/</span>
                                            <input type="number" step="any" wire:model="scoreInputs.{{ $rowUser->id }}.total" placeholder="10" style="width: 72px; padding: 6px 10px; border: 1px solid rgb(var(--c-gray-300)); border-radius: 6px; font-size: 0.875rem; outline: none;">
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" style="padding: 40px; text-align: center; color: rgb(var(--c-gray-500));">
                                        No students found for this course.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div style="padding: 16px 24px; border-top: 1px solid rgb(var(--c-gray-200)); display: flex; justify-content: space-between; align-items: center; gap: 12px; background: rgb(var(--c-gray-50));">
                    <span style="font-size: 0.8rem; color: rgb(var(--c-gray-500));">Leave a score blank to clear it.</span>
                    <div style="display: flex; gap: 10px;">
                        <button type="button" wire:click="closeScoring" style="padding: 9px 18px; border: 1px solid rgb(var(--c-gray-300)); border-radius: 8px; background: rgb(var(--c-white)); font-size: 0.875rem; font-weight: 600; color: rgb(var(--c-gray-700)); cursor: pointer;">Cancel</button>
                        <button type="button" wire:click="saveScores" style="padding: 9px 18px; border: none; border-radius: 8px; background: #4F46E5; color: white; font-size: 0.875rem; font-weight: 600; cursor: pointer;">Save Scores</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
