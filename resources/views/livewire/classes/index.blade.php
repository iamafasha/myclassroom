<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Attributes\Url;
use App\Models\Classroom;

new #[Layout('layouts.app')] class extends Component {

    #[Validate('required|string|max:255')]
    public string $title = '';

    /** Public classes show up in Discover and anyone may join them. */
    public bool $is_public = false;

    /** Optional web address for the new class; empty makes it from the title. */
    public string $slug = '';

    public string $editingSlug = '';

    /** Id of the class open in the Edit class dialog, or null. */
    public ?int $editingId = null;

    public string $editingTitle = '';

    /** Draft class type in the Edit class dialog: true for public. */
    public bool $editingIsPublic = false;

    /** Draft public description in the Edit class dialog. */
    public string $editingDescription = '';

    /** Draft price in the Edit class dialog; empty for a free class. */
    public string $editingPrice = '';

    public string $editingCurrency = '';

    /** Which list is on screen: 'mine', 'attending' or 'discover'. */
    #[Url]
    public string $tab = 'mine';

    /** Search term for the Discover tab. */
    #[Url(as: 'q')]
    public string $search = '';

    public function selectTab(string $tab)
    {
        $this->tab = in_array($tab, ['mine', 'attending', 'discover']) ? $tab : 'mine';
    }

    #[Computed]
    public function classrooms()
    {
        return Classroom::with('admin')
            ->withCount(['courses', 'users'])
            ->where('admin_id', auth()->id())
            ->latest()
            ->get();
    }

    /** Classes someone else administers that I was added to as an attendee. */
    #[Computed]
    public function attendingClassrooms()
    {
        return Classroom::with(['admin', 'courses' => fn ($q) => $q->visibleTo(auth()->user())])
            ->whereHas('users', fn ($q) => $q->where('users.id', auth()->id()))
            ->where('admin_id', '!=', auth()->id())
            ->latest()
            ->get();
    }

    /** Public classes anyone may find and join, minus the ones I am already in. */
    #[Computed]
    public function discoverableClassrooms()
    {
        return Classroom::with('admin')
            ->withCount(['courses', 'users'])
            ->joinableBy(auth()->id())
            ->search($this->search)
            ->latest()
            ->limit(50)
            ->get();
    }

    /** Keeps the new class's web address in step with its title until someone types their own. */
    public function updatingTitle($value)
    {
        if ($this->slug === '' || $this->slug === \App\Support\Slug::normalize($this->title)) {
            $this->slug = \App\Support\Slug::normalize($value);
        }
    }

    public function createClassroom()
    {
        $this->slug = \App\Support\Slug::normalize($this->slug);
        $this->validate();

        // Still the one made from the title: number it if taken rather than fail.
        if ($this->slug === \App\Support\Slug::normalize($this->title)) {
            $this->slug = Classroom::uniqueSlug($this->title);
        }

        $this->validate(['slug' => \App\Support\Slug::rules('classrooms')], \App\Support\Slug::messages('slug'));

        Classroom::create([
            'title' => $this->title,
            'slug' => $this->slug ?: null,
            'is_public' => $this->is_public,
            'admin_id' => auth()->id(),
        ]);

        $this->reset(['title', 'is_public', 'slug']);
        $this->tab = 'mine';
        unset($this->classrooms);
        session()->flash('success', 'Classroom created successfully.');
    }

    /** Join a public class straight from Discover. */
    public function joinClassroom(int $classroomId)
    {
        $classroom = Classroom::findOrFail($classroomId);

        abort_unless($classroom->is_public, 403, 'This class is not open to join.');
        abort_if($classroom->isAdministeredBy(auth()->user()), 403, 'You already administer this class.');

        $classroom->join(auth()->id());

        unset($this->attendingClassrooms, $this->discoverableClassrooms);
        session()->flash('success', $classroom->hasUnlocked(auth()->id())
            ? 'You have joined ' . $classroom->title . '.'
            : 'You have joined ' . $classroom->title . '. Free preview lessons are open now; unlock the rest for ' . $classroom->priceLabel() . '.');
    }

    public function startEditing(int $classroomId)
    {
        $classroom = Classroom::findOrFail($classroomId);

        abort_unless($classroom->isAdministeredBy(auth()->user()), 403, 'You do not manage this class.');

        $this->editingId = $classroom->id;
        $this->editingTitle = $classroom->title;
        $this->editingIsPublic = (bool) $classroom->is_public;
        $this->editingDescription = (string) $classroom->description;
        $this->editingSlug = (string) $classroom->slug;
        $this->editingPrice = $classroom->isPaid() ? (string) (float) $classroom->price : '';
        $this->editingCurrency = $classroom->currency ?? config('payments.currency');
        $this->resetValidation();
    }

    public function cancelEditing()
    {
        $this->reset(['editingId', 'editingTitle', 'editingIsPublic', 'editingDescription', 'editingSlug', 'editingPrice', 'editingCurrency']);
        $this->resetValidation();
    }

    /** Save the name and type of a class I administer. */
    public function updateClassroom()
    {
        $classroom = Classroom::findOrFail($this->editingId);

        abort_unless($classroom->isAdministeredBy(auth()->user()), 403, 'You do not manage this class.');

        $this->editingSlug = \App\Support\Slug::normalize($this->editingSlug);

        $validated = $this->validate([
            'editingTitle' => 'required|string|max:255',
            'editingSlug' => \App\Support\Slug::rules('classrooms', $classroom->id),
            'editingIsPublic' => 'boolean',
            'editingDescription' => 'nullable|string|max:2000',
            'editingPrice' => 'nullable|numeric|min:0|max:9999999',
            'editingCurrency' => ['nullable', \Illuminate\Validation\Rule::in(config('payments.currencies'))],
        ], [
            'editingPrice.numeric' => 'Enter the price as a number, or leave it empty for a free class.',
        ] + \App\Support\Slug::messages('editingSlug'));

        $classroom->update([
            'title' => trim($validated['editingTitle']),
            'is_public' => (bool) $validated['editingIsPublic'],
            'description' => trim((string) ($validated['editingDescription'] ?? '')) ?: null,
            'slug' => $this->editingSlug ?: Classroom::uniqueSlug($validated['editingTitle'], $classroom->id),
        ]);
        $classroom->setPrice($validated['editingPrice'] ?? null, $validated['editingCurrency'] ?? null);

        $this->reset(['editingId', 'editingTitle', 'editingIsPublic', 'editingDescription', 'editingSlug', 'editingPrice', 'editingCurrency']);
        unset($this->classrooms, $this->discoverableClassrooms);
        session()->flash('success', 'Class saved.');
    }

    /** Soft delete a class I administer; attendees and courses stay attached. */
    public function deleteClassroom(int $classroomId)
    {
        $classroom = Classroom::findOrFail($classroomId);

        abort_unless($classroom->isAdministeredBy(auth()->user()), 403, 'You do not manage this class.');

        $classroom->delete();

        unset($this->classrooms);
        session()->flash('success', 'Class deleted successfully.');
    }

    /** Step out of a class someone else administers. */
    public function leaveClassroom(int $classroomId)
    {
        $classroom = Classroom::findOrFail($classroomId);

        abort_if($classroom->isAdministeredBy(auth()->user()), 403, 'Admins cannot leave their own class.');
        abort_unless($classroom->users()->where('users.id', auth()->id())->exists(), 403, 'You are not in this class.');

        $classroom->users()->detach(auth()->id());

        unset($this->attendingClassrooms, $this->discoverableClassrooms);
        session()->flash('success', 'You have left the class.');
    }
}; ?>

<div class="responsive-shell classes-shell" style="display: flex; width: 100%; height: 100%; overflow: hidden;">
    <style>
        /* Desktop: the mobile-only toggle is hidden. */
        .classes-new-btn { display: none; }

        @media (max-width: 820px) {
            /* One scrolling page: header + (collapsible) form, then the list. */
            .classes-shell { display: block !important; height: auto !important; overflow: visible !important; }
            .classes-shell > .classes-form-panel {
                height: auto !important;
                overflow: visible !important;
                padding: 20px 16px 16px !important;
                border-right: none !important;
                border-bottom: 1px solid rgb(var(--c-gray-200)) !important;
            }
            .classes-form-panel .content-header {
                margin-bottom: 0 !important;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
            }
            .classes-form-panel .content-title { font-size: 22px !important; margin: 0; }
            .classes-new-btn {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                flex-shrink: 0;
                white-space: nowrap;
                padding: 9px 14px;
                border: none;
                border-radius: 9px;
                background: #2563EB;
                color: #ffffff;
                font: inherit;
                font-size: 13px;
                font-weight: 600;
                cursor: pointer;
            }
            .classes-form-card { margin-top: 16px; }
            .classes-form-panel:not(.form-open) .classes-form-card { display: none; }

            .classes-list-panel { padding: 16px 16px 24px !important; overflow: visible !important; }

            /* Tabs: a single row that scrolls sideways instead of wrapping. */
            .classes-tabs {
                overflow-x: auto;
                scrollbar-width: none;
                margin-left: -16px;
                margin-right: -16px;
                padding: 0 12px;
                margin-bottom: 18px !important;
            }
            .classes-tabs::-webkit-scrollbar { display: none; }
            .classes-tabs > button { white-space: nowrap; flex-shrink: 0; padding: 10px 12px !important; }
        }
    </style>

    <!-- Form Panel -->
    <div class="panel-list classes-form-panel" x-data="{ formOpen: false }" :class="formOpen ? 'form-open' : ''" style="width: 350px; padding: 40px 20px; overflow-y: auto; background-color: rgb(var(--c-gray-50)); border-right: 1px solid rgb(var(--c-gray-200)); flex-shrink: 0;">
        <div class="content-header" style="margin-bottom: 30px;">
            <div style="min-width: 0;">
                <h1 class="content-title" style="font-size: 20px;">Classes Management</h1>
                <p style="color: var(--text-secondary); font-size: 13px; margin-top: 5px;">Create and manage the classrooms you administer.</p>
            </div>
            {{-- Phones only: the create form is collapsed behind this. --}}
            <button type="button" class="classes-new-btn" @click="formOpen = !formOpen" :aria-expanded="formOpen">
                <svg x-show="!formOpen" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                <span x-text="formOpen ? 'Cancel' : 'New class'">New class</span>
            </button>
        </div>

        @if (session('success'))
            <div style="background-color: rgb(var(--c-emerald-50)); color: rgb(var(--c-emerald-800)); padding: 12px 15px; border-radius: 8px; font-size: 13px; font-weight: 500; margin-bottom: 20px; border: 1px solid rgb(var(--c-emerald-200));">
                {{ session('success') }}
            </div>
        @endif
        @if (session('payment_status'))
            <div role="status" style="background-color: rgb(var(--c-emerald-50)); color: rgb(var(--c-emerald-800)); padding: 12px 15px; border-radius: 8px; font-size: 13px; font-weight: 500; margin-bottom: 20px; border: 1px solid rgb(var(--c-emerald-200));">
                {{ session('payment_status') }}
            </div>
        @endif
        @if (session('payment_error'))
            <div role="alert" style="background-color: rgb(var(--c-red-50)); color: rgb(var(--c-red-800)); padding: 12px 15px; border-radius: 8px; font-size: 13px; font-weight: 500; margin-bottom: 20px; border: 1px solid rgb(var(--c-red-200));">
                {{ session('payment_error') }}
            </div>
        @endif

        <div class="progress-card classes-form-card" style="padding: 20px;">
            <h3 style="margin-top: 0; margin-bottom: 15px; font-size: 14px; color: rgb(var(--c-gray-900));">Add New Class</h3>
            
            <form wire:submit="createClassroom" style="display: flex; flex-direction: column; gap: 15px;">
                <div>
                    <label style="display: block; font-size: 12px; font-weight: 600; color: rgb(var(--c-gray-600)); margin-bottom: 5px;">Class Title</label>
                    <input type="text" wire:model.live.debounce.400ms="title" placeholder="e.g. Computer Science 101" 
                           style="width: 100%; padding: 10px; border-radius: 6px; border: 1px solid rgb(var(--c-gray-300)); font-size: 13px; outline: none; transition: border-color 0.2s;">
                    @error('title') <span style="color: rgb(var(--c-red-500)); font-size: 11px; display: block; margin-top: 4px;">{{ $message }}</span> @enderror
                </div>

                <x-slug-field model="slug" id="new-class-slug" :prefix="url('/classes') . '/'" />

                <label style="display: flex; align-items: flex-start; gap: 10px; padding: 12px; border: 1px solid {{ $is_public ? 'rgb(var(--c-blue-200))' : 'rgb(var(--c-gray-200))' }}; background: {{ $is_public ? 'rgb(var(--c-blue-50))' : 'rgb(var(--c-white))' }}; border-radius: 8px; cursor: pointer; transition: background-color 0.2s, border-color 0.2s;">
                    <input type="checkbox" wire:model.live="is_public" style="margin-top: 2px; width: 15px; height: 15px; accent-color: rgb(var(--c-blue-600)); cursor: pointer;">
                    <span>
                        <span style="display: block; font-size: 12px; font-weight: 600; color: rgb(var(--c-gray-700));">Public class</span>
                        <span style="display: block; font-size: 11px; color: rgb(var(--c-gray-500)); margin-top: 2px;">Anyone can find it under Discover and join without an invite.</span>
                    </span>
                </label>

                <p style="margin: 0; font-size: 12px; color: rgb(var(--c-gray-500));">
                    You will be the admin of this class.
                </p>

                <button type="submit" class="btn-solve" style="justify-content: center; width: 100%; margin-top: 10px; padding: 12px; background-color: #2563EB;">
                    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="margin-right: 4px;">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                    </svg>
                    Create Class
                </button>
            </form>
        </div>
    </div>

    <!-- List Panel -->
    <div class="classes-list-panel" style="flex: 1; padding: 40px; overflow-y: auto; background-color: rgb(var(--c-white));">
        <!-- Tabs -->
        <div class="classes-tabs" style="display: flex; gap: 4px; border-bottom: 1px solid rgb(var(--c-gray-200)); margin-bottom: 24px;">
            <button type="button" wire:click="selectTab('mine')"
                    style="background: none; border: none; border-bottom: 2px solid {{ $tab === 'mine' ? 'rgb(var(--c-blue-600))' : 'transparent' }}; padding: 10px 16px; margin-bottom: -1px; font-size: 14px; font-weight: 600; cursor: pointer; color: {{ $tab === 'mine' ? 'rgb(var(--c-blue-600))' : 'rgb(var(--c-gray-500))' }}; display: flex; align-items: center; gap: 8px; transition: color 0.2s;">
                My Classes
                <span style="font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 9999px; background: {{ $tab === 'mine' ? 'rgb(var(--c-blue-50))' : 'rgb(var(--c-gray-100))' }}; color: {{ $tab === 'mine' ? 'rgb(var(--c-blue-600))' : 'rgb(var(--c-gray-500))' }};">{{ $this->classrooms->count() }}</span>
            </button>
            <button type="button" wire:click="selectTab('attending')"
                    style="background: none; border: none; border-bottom: 2px solid {{ $tab === 'attending' ? 'rgb(var(--c-blue-600))' : 'transparent' }}; padding: 10px 16px; margin-bottom: -1px; font-size: 14px; font-weight: 600; cursor: pointer; color: {{ $tab === 'attending' ? 'rgb(var(--c-blue-600))' : 'rgb(var(--c-gray-500))' }}; display: flex; align-items: center; gap: 8px; transition: color 0.2s;">
                Classes I'm In
                <span style="font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 9999px; background: {{ $tab === 'attending' ? 'rgb(var(--c-blue-50))' : 'rgb(var(--c-gray-100))' }}; color: {{ $tab === 'attending' ? 'rgb(var(--c-blue-600))' : 'rgb(var(--c-gray-500))' }};">{{ $this->attendingClassrooms->count() }}</span>
            </button>
            <button type="button" wire:click="selectTab('discover')"
                    style="background: none; border: none; border-bottom: 2px solid {{ $tab === 'discover' ? 'rgb(var(--c-blue-600))' : 'transparent' }}; padding: 10px 16px; margin-bottom: -1px; font-size: 14px; font-weight: 600; cursor: pointer; color: {{ $tab === 'discover' ? 'rgb(var(--c-blue-600))' : 'rgb(var(--c-gray-500))' }}; display: flex; align-items: center; gap: 8px; transition: color 0.2s;">
                <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16z"></path>
                </svg>
                Discover
            </button>
        </div>

        @if($tab === 'discover')
            <!-- Public classes anyone can join -->
            <div style="position: relative; margin-bottom: 24px; max-width: 480px;">
                <svg width="16" height="16" fill="none" viewBox="0 0 24 24" style="stroke: rgb(var(--c-gray-400)); position: absolute; left: 14px; top: 50%; transform: translateY(-50%);">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16z"></path>
                </svg>
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search public classes by title or admin..."
                       style="width: 100%; padding: 11px 14px 11px 40px; border-radius: 8px; border: 1px solid rgb(var(--c-gray-300)); font-size: 13px; outline: none;">
            </div>

            @if($this->discoverableClassrooms->isEmpty())
                <div style="text-align: center; padding: 60px 20px; background: rgb(var(--c-gray-50)); border-radius: 12px; border: 1px dashed rgb(var(--c-gray-300));">
                    <svg width="40" height="40" fill="none" viewBox="0 0 24 24" style="stroke: rgb(var(--c-gray-400)); margin: 0 auto 10px;">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16z"></path>
                    </svg>
                    <h3 style="font-size: 14px; font-weight: 600; color: rgb(var(--c-gray-600)); margin-bottom: 5px;">
                        {{ trim($search) === '' ? 'No Public Classes Yet' : 'No Matches' }}
                    </h3>
                    <p style="font-size: 13px; color: rgb(var(--c-gray-500)); margin: 0;">
                        {{ trim($search) === '' ? 'Public classes created by other admins will show up here.' : 'No public class matches "' . $search . '". Try another search.' }}
                    </p>
                </div>
            @else
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px;">
                    @foreach($this->discoverableClassrooms as $classroom)
                        <div style="border: 1px solid rgb(var(--c-gray-200)); border-radius: 12px; padding: 20px; background: rgb(var(--c-white));">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; margin-bottom: 15px;">
                                <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: rgb(var(--c-gray-900));">{{ $classroom->title }}</h3>
                                @if($classroom->isPaid())
                                    <span class="badge" style="background-color: rgb(var(--c-amber-50)); color: rgb(var(--c-amber-800)); border: 1px solid rgb(var(--c-amber-300)); flex-shrink: 0;">{{ $classroom->priceLabel() }}</span>
                                @else
                                    <span class="badge" style="background-color: rgb(var(--c-emerald-50)); color: rgb(var(--c-emerald-700)); border: 1px solid rgb(var(--c-emerald-200)); flex-shrink: 0;">Free</span>
                                @endif
                            </div>

                            <div style="display: flex; align-items: center; gap: 16px; font-size: 12px; color: rgb(var(--c-gray-500));">
                                <span style="display: flex; align-items: center; gap: 5px;">
                                    <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    </svg>
                                    {{ $classroom->users_count }} attendee(s)
                                </span>
                                <span style="display: flex; align-items: center; gap: 5px;">
                                    <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.232.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                                    </svg>
                                    {{ $classroom->courses_count }} course(s)
                                </span>
                            </div>

                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-top: 15px; padding-top: 15px; border-top: 1px solid rgb(var(--c-gray-100));">
                                <div style="display: flex; align-items: center; gap: 10px; min-width: 0;">
                                    <div style="width: 32px; height: 32px; border-radius: 50%; background-color: rgb(var(--c-indigo-100)); display: flex; align-items: center; justify-content: center; color: rgb(var(--c-indigo-700)); font-weight: 700; font-size: 12px; flex-shrink: 0;">
                                        {{ strtoupper(substr($classroom->admin->name ?? '?', 0, 1)) }}
                                    </div>
                                    <div style="min-width: 0;">
                                        <p style="margin: 0; font-size: 10px; text-transform: uppercase; letter-spacing: 0.5px; color: rgb(var(--c-gray-500)); font-weight: 600;">Class Admin</p>
                                        <p style="margin: 0; font-size: 13px; font-weight: 500; color: rgb(var(--c-gray-700)); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $classroom->admin->name ?? 'Unknown' }}</p>
                                    </div>
                                </div>
                                <button type="button" wire:click="joinClassroom({{ $classroom->id }})"
                                        style="display: inline-flex; align-items: center; gap: 6px; background: #2563EB; border: none; color: white; font-size: 12px; font-weight: 600; padding: 8px 14px; border-radius: 8px; cursor: pointer; flex-shrink: 0; transition: background-color 0.2s;"
                                        onmouseover="this.style.backgroundColor='#1D4ED8'" onmouseout="this.style.backgroundColor='#2563EB'">
                                    <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path>
                                    </svg>
                                    {{ $classroom->isPaid() ? 'Join free preview' : 'Join' }}
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        @elseif($tab === 'attending')
            <!-- Classes I am an attendee of -->
            @if($this->attendingClassrooms->isEmpty())
                <div style="text-align: center; padding: 60px 20px; background: rgb(var(--c-gray-50)); border-radius: 12px; border: 1px dashed rgb(var(--c-gray-300));">
                    <svg width="40" height="40" fill="none" viewBox="0 0 24 24" style="stroke: rgb(var(--c-gray-400)); margin: 0 auto 10px;">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                    </svg>
                    <h3 style="font-size: 14px; font-weight: 600; color: rgb(var(--c-gray-600)); margin-bottom: 5px;">Not In Any Class</h3>
                    <p style="font-size: 13px; color: rgb(var(--c-gray-500)); margin: 0;">When a class admin adds you as an attendee, the class shows up here.</p>
                </div>
            @else
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px;">
                    @foreach($this->attendingClassrooms as $classroom)
                        <div style="border: 1px solid rgb(var(--c-gray-200)); border-radius: 12px; padding: 20px; background: rgb(var(--c-white));">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 15px;">
                                <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: rgb(var(--c-gray-900));">{{ $classroom->title }}</h3>
                                <span class="badge" style="background-color: rgb(var(--c-violet-50)); color: rgb(var(--c-violet-700)); border: 1px solid rgb(var(--c-violet-200));">Attendee</span>
                            </div>

                            <div style="display: flex; flex-direction: column; gap: 6px;">
                                @forelse($classroom->courses as $course)
                                    <a href="{{ $course->url() }}" wire:navigate
                                       style="display: flex; align-items: center; gap: 8px; text-decoration: none; font-size: 13px; font-weight: 500; color: rgb(var(--c-blue-600)); padding: 8px 10px; border-radius: 8px; background: rgb(var(--c-gray-50)); border: 1px solid rgb(var(--c-gray-100));">
                                        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="flex-shrink: 0;">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.232.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                                        </svg>
                                        {{ $course->title }}
                                    </a>
                                @empty
                                    <p style="margin: 0; font-size: 13px; color: rgb(var(--c-gray-400));">No courses in this class yet.</p>
                                @endforelse
                            </div>

                            @if(! $classroom->hasUnlocked(auth()->id()))
                                <form method="POST" action="{{ route('payments.checkout', $classroom) }}"
                                      style="margin: 12px 0 0; display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 12px; border-radius: 8px; background: rgb(var(--c-amber-50)); border: 1px solid rgb(var(--c-amber-200));">
                                    @csrf
                                    <input type="hidden" name="back" value="{{ route('classes.index', ['tab' => 'attending'], false) }}">
                                    <span style="font-size: 12px; color: rgb(var(--c-amber-800));">You're on the free preview.</span>
                                    <button type="submit" style="background: #4F46E5; color: white; border: none; font-size: 12px; font-weight: 600; padding: 6px 12px; border-radius: 8px; cursor: pointer; flex-shrink: 0;">
                                        Unlock for {{ $classroom->priceLabel() }}
                                    </button>
                                </form>
                            @endif

                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-top: 15px; padding-top: 15px; border-top: 1px solid rgb(var(--c-gray-100));">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <div style="width: 32px; height: 32px; border-radius: 50%; background-color: rgb(var(--c-indigo-100)); display: flex; align-items: center; justify-content: center; color: rgb(var(--c-indigo-700)); font-weight: 700; font-size: 12px;">
                                        {{ strtoupper(substr($classroom->admin->name ?? '?', 0, 1)) }}
                                    </div>
                                    <div>
                                        <p style="margin: 0; font-size: 10px; text-transform: uppercase; letter-spacing: 0.5px; color: rgb(var(--c-gray-500)); font-weight: 600;">Class Admin</p>
                                        <p style="margin: 0; font-size: 13px; font-weight: 500; color: rgb(var(--c-gray-700));">{{ $classroom->admin->name ?? 'Unknown' }}</p>
                                    </div>
                                </div>
                                <button type="button" wire:click="leaveClassroom({{ $classroom->id }})"
                                        wire:confirm="Leave &quot;{{ $classroom->title }}&quot;? You will lose access to its courses."
                                        style="display: inline-flex; align-items: center; gap: 6px; background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-red-200)); color: rgb(var(--c-red-600)); font-size: 12px; font-weight: 600; padding: 6px 12px; border-radius: 8px; cursor: pointer; transition: background-color 0.2s;"
                                        onmouseover="this.style.backgroundColor='rgb(var(--c-red-50))'" onmouseout="this.style.backgroundColor='rgb(var(--c-white))'">
                                    <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                                    </svg>
                                    Leave
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        @elseif($this->classrooms->isEmpty())
            <div style="text-align: center; padding: 60px 20px; background: rgb(var(--c-gray-50)); border-radius: 12px; border: 1px dashed rgb(var(--c-gray-300));">
                <svg width="40" height="40" fill="none" viewBox="0 0 24 24" style="stroke: rgb(var(--c-gray-400)); margin: 0 auto 10px;">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                </svg>
                <h3 style="font-size: 14px; font-weight: 600; color: rgb(var(--c-gray-600)); margin-bottom: 5px;">No Classes Yet</h3>
                <p style="font-size: 13px; color: rgb(var(--c-gray-500)); margin: 0;">Use the form on the left to create your first class.</p>
            </div>
        @else
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px;">
                @foreach($this->classrooms as $classroom)
                    <div style="border: 1px solid rgb(var(--c-gray-200)); border-radius: 12px; padding: 20px; transition: box-shadow 0.2s, border-color 0.2s; background: rgb(var(--c-white));"
                         onmouseover="this.style.boxShadow='0 4px 6px -1px rgba(0,0,0,0.1)'; this.style.borderColor='rgb(var(--c-blue-300))';"
                         onmouseout="this.style.boxShadow='none'; this.style.borderColor='rgb(var(--c-gray-200))';">

                        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; margin-bottom: 15px;">
                            <a href="{{ $classroom->url() }}" wire:navigate style="text-decoration: none; flex: 1; min-width: 0;">
                                <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: rgb(var(--c-gray-900));">{{ $classroom->title }}</h3>
                            </a>
                            <div style="display: flex; align-items: center; gap: 8px; flex-shrink: 0;">
                                @if($classroom->is_public)
                                    <span class="badge" style="background-color: rgb(var(--c-emerald-50)); color: rgb(var(--c-emerald-700)); border: 1px solid rgb(var(--c-emerald-200));">Public</span>
                                @else
                                    <span class="badge" style="background-color: rgb(var(--c-gray-100)); color: rgb(var(--c-gray-600)); border: 1px solid rgb(var(--c-gray-200));">Private</span>
                                @endif
                                <button type="button" wire:click="startEditing({{ $classroom->id }})"
                                        title="Edit class"
                                        style="background: none; border: none; cursor: pointer; color: rgb(var(--c-gray-500)); padding: 4px; line-height: 0; opacity: 0.6; transition: opacity 0.2s;"
                                        onmouseover="this.style.opacity='1'" onmouseout="this.style.opacity='0.6'">
                                    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                    </svg>
                                </button>
                                <button type="button" wire:click="deleteClassroom({{ $classroom->id }})"
                                        wire:confirm="Delete &quot;{{ $classroom->title }}&quot;? Attendees will lose access to its courses."
                                        title="Delete class"
                                        style="background: none; border: none; cursor: pointer; color: rgb(var(--c-red-500)); padding: 4px; line-height: 0; opacity: 0.6; transition: opacity 0.2s;"
                                        onmouseover="this.style.opacity='1'" onmouseout="this.style.opacity='0.6'">
                                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <a href="{{ $classroom->url() }}" wire:navigate style="display: flex; text-decoration: none; align-items: center; gap: 16px; margin-top: 15px; padding-top: 15px; border-top: 1px solid rgb(var(--c-gray-100));">
                            <span style="font-size: 12px; color: rgb(var(--c-gray-500)); display: flex; align-items: center; gap: 5px;">
                                <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                </svg>
                                {{ $classroom->users_count }} attendee(s)
                            </span>
                            <span style="font-size: 12px; color: rgb(var(--c-gray-500)); display: flex; align-items: center; gap: 5px;">
                                <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.232.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                                </svg>
                                {{ $classroom->courses_count }} course(s)
                            </span>
                        </a>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    @if($editingId)
        <x-class-edit-modal title="editingTitle" type="editingIsPublic" :is-public="$editingIsPublic" description="editingDescription" slug="editingSlug" price="editingPrice" currency="editingCurrency" save="updateClassroom" cancel="cancelEditing" />
    @endif
</div>
