{{--
    The front page: find a class to join. Plain GET search and tabs, so every result
    page is a real, linkable, crawlable URL. Uses the app's own theme colours, so it
    follows light and dark mode.
--}}
@php
    use Illuminate\Support\Str;

    $tabs = ['' => 'All classes', 'free' => 'Free', 'paid' => 'Paid'];
    $isFiltered = $search !== '' || $price !== null;

    // Card art panels and avatar tints cycle through the theme's tints.
    $panels = [
        ['bg' => 'rgb(var(--c-violet-100))', 'ink' => 'rgb(var(--c-violet-700))'],
        ['bg' => 'rgb(var(--c-amber-100))', 'ink' => 'rgb(var(--c-amber-700))'],
        ['bg' => 'rgb(var(--c-indigo-100))', 'ink' => 'rgb(var(--c-indigo-700))'],
        ['bg' => 'rgb(var(--s-gray-900))', 'ink' => 'rgb(var(--c-amber-300))'],
    ];
    $tints = [
        ['rgb(var(--c-indigo-100))', 'rgb(var(--c-indigo-700))'],
        ['rgb(var(--c-amber-100))', 'rgb(var(--c-amber-800))'],
        ['rgb(var(--c-violet-100))', 'rgb(var(--c-violet-700))'],
        ['rgb(var(--c-emerald-100))', 'rgb(var(--c-emerald-700))'],
    ];
    $initials = fn ($user) => Str::upper(Str::substr(trim($user->name ?: $user->email), 0, 1));
@endphp

<x-public-layout
    :title="$isFiltered ? ($search !== '' ? 'Classes matching “' . $search . '”' : ucfirst($price) . ' classes') : 'Find the right class for you'"
    description="Search online classes taught by real teachers. Try the free preview lessons, then join to follow the courses, submit exercises and track your progress."
    :canonical="$isFiltered || $classrooms->currentPage() > 1 ? null : route('home')"
    :noindex="$search !== ''">
    @push('head')
        <style>
            #classes, #explore { scroll-margin-top: 96px; }
            .lp-panel { background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-200)); border-radius: 24px; padding: clamp(24px, 4vw, 48px); margin-top: 24px; }
            .lp-accent { color: rgb(var(--c-indigo-600)); }
            .lp-eyebrow { display: inline-block; font-size: 12px; font-weight: 600; padding: 3px 10px; border-radius: 9999px; color: rgb(var(--c-indigo-700)); background: rgb(var(--c-indigo-50)); border: 1px solid rgb(var(--c-indigo-200)); }
            .lp-h1 { font-size: clamp(34px, 5.4vw, 60px); font-weight: 800; letter-spacing: -0.035em; line-height: 1.04; margin: 0 0 16px; }
            .lp-h2 { font-size: clamp(26px, 3.6vw, 40px); font-weight: 800; letter-spacing: -0.03em; line-height: 1.1; margin: 0; }
            .lp-lead { font-size: 16px; line-height: 1.6; color: rgb(var(--c-gray-600)); margin: 0 0 24px; max-width: 30rem; }

            /* Hero */
            .lp-hero { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 0.9fr); gap: 32px; align-items: center; }
            @media (max-width: 860px) { .lp-hero { grid-template-columns: 1fr; } .lp-hero-art { display: none; } }
            .lp-search { display: flex; gap: 6px; max-width: 34rem; background: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-300)); border-radius: 12px; padding: 5px; box-shadow: 0 6px 20px rgba(0,0,0,0.05); }
            .lp-search:focus-within { border-color: rgb(var(--c-indigo-400)); }
            .lp-search input { flex: 1; min-width: 0; border: 0; outline: none; background: transparent; font-size: 15px; padding: 10px 12px; color: rgb(var(--c-gray-900)); font-family: inherit; }
            .lp-link { display: inline-flex; align-items: center; gap: 4px; font-size: 14px; font-weight: 600; color: rgb(var(--c-indigo-600)); text-decoration: none; margin-top: 14px; }
            .lp-link:hover { text-decoration: underline; }
            .lp-stats { display: flex; gap: 12px; margin-top: 32px; flex-wrap: wrap; }
            .lp-stat { min-width: 120px; padding: 14px 18px; border-radius: 16px; border: 1px solid rgb(var(--c-gray-200)); }
            .lp-stat:nth-child(2) { transform: rotate(-2deg); }
            .lp-stat:nth-child(3) { transform: rotate(2deg); }
            .lp-stat small { display: block; font-size: 12px; font-weight: 600; color: rgb(var(--c-gray-600)); margin-bottom: 2px; }
            .lp-stat strong { font-size: 30px; font-weight: 800; letter-spacing: -0.03em; }
            .lp-teachers { display: flex; align-items: center; gap: 10px; justify-content: flex-end; margin-bottom: 18px; font-size: 13px; color: rgb(var(--c-gray-500)); }
            .lp-avatars { display: flex; }
            .lp-avatars span { width: 36px; height: 36px; border-radius: 9999px; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; font-size: 14px; border: 2px solid rgb(var(--c-white)); margin-left: -10px; }
            .lp-avatars span:first-child { margin-left: 0; }

            /* Classes */
            .lp-section-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 24px; flex-wrap: wrap; margin-bottom: 24px; }
            .lp-section-note { max-width: 18rem; font-size: 14px; line-height: 1.5; color: rgb(var(--c-gray-500)); }
            .lp-section-note p { margin: 8px 0 0; }
            .lp-tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 20px; }
            .lp-tab { font-size: 13px; font-weight: 600; padding: 8px 14px; border-radius: 9999px; text-decoration: none; border: 1px solid rgb(var(--c-gray-300)); color: rgb(var(--c-gray-700)); background: rgb(var(--c-white)); }
            .lp-tab:hover { border-color: rgb(var(--c-gray-400)); }
            .lp-tab[aria-current="page"] { background: rgb(var(--s-gray-900)); border-color: rgb(var(--s-gray-900)); color: #fff; }
            .lp-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 16px; }
            .lp-card { display: flex; flex-direction: column; border: 1px solid rgb(var(--c-gray-200)); border-radius: 18px; padding: 8px; background: rgb(var(--c-white)); transition: border-color .15s, box-shadow .15s, transform .15s; }
            .lp-card:hover { border-color: rgb(var(--c-indigo-300)); box-shadow: 0 10px 28px rgba(0,0,0,0.07); transform: translateY(-2px); }
            .lp-art { position: relative; height: 150px; border-radius: 12px; overflow: hidden; display: flex; align-items: center; justify-content: center; }
            .lp-art .lp-price { position: absolute; z-index: 1; top: 10px; left: 10px; font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 9999px; background: rgb(var(--c-white)); color: rgb(var(--c-gray-800)); }
            .lp-card-body { padding: 12px 8px 8px; display: flex; flex-direction: column; gap: 8px; flex: 1; }
            .lp-card h3 { font-size: 16px; font-weight: 700; margin: 0; line-height: 1.3; }
            .lp-card h3 a { text-decoration: none; }
            .lp-card h3 a::after { content: ''; position: absolute; inset: 0; } /* whole card clickable */
            .lp-card { position: relative; }
            .lp-card p { font-size: 13px; line-height: 1.5; color: rgb(var(--c-gray-600)); margin: 0; }
            .lp-card-meta { font-size: 12px; color: rgb(var(--c-gray-500)); margin-top: auto; }
            .lp-card .pub-btn { width: 100%; margin-top: 4px; }
            .lp-empty { text-align: center; padding: 48px 20px; border: 1px dashed rgb(var(--c-gray-300)); border-radius: 18px; color: rgb(var(--c-gray-500)); }
            .lp-pager { display: flex; justify-content: center; align-items: center; gap: 12px; margin: 24px 0 0; font-size: 14px; color: rgb(var(--c-gray-500)); }

            /* Free banner */
            .lp-banner { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 32px; align-items: center; background: rgb(var(--c-amber-100)); border: 1px solid rgb(var(--c-amber-200)); border-radius: 24px; padding: clamp(24px, 4vw, 48px); margin-top: 24px; overflow: hidden; }
            @media (max-width: 720px) { .lp-banner { grid-template-columns: 1fr; } .lp-banner-art { display: none; } }
            .lp-banner .lp-h2 { color: rgb(var(--c-gray-900)); }
            .lp-banner .lp-h2 em { font-style: normal; color: rgb(var(--c-amber-700)); }
            .lp-banner p { color: rgb(var(--c-gray-700)); margin: 12px 0 22px; max-width: 32rem; line-height: 1.6; font-size: 15px; }
            .lp-btn-dark { background: rgb(var(--s-gray-900)); color: #fff; }
            .lp-btn-dark:hover { opacity: 0.9; }
            .lp-tiles { display: grid; grid-template-columns: 90px 90px; gap: 8px; transform: rotate(-8deg); }
            .lp-tiles span { height: 90px; border-radius: 22px; }

            /* Explore top courses: radio tabs, no script needed */
            .lp-explore input { position: absolute; opacity: 0; pointer-events: none; }
            .lp-chips { display: flex; gap: 8px; flex-wrap: wrap; margin: 24px 0 28px; }
            .lp-chips label { font-size: 13px; font-weight: 600; padding: 8px 14px; border-radius: 9999px; border: 1px solid rgb(var(--c-gray-300)); color: rgb(var(--c-gray-700)); background: rgb(var(--c-white)); cursor: pointer; }
            .lp-topic { display: none; grid-template-columns: minmax(0, 1fr) minmax(0, 0.8fr); gap: 32px; align-items: center; }
            @media (max-width: 720px) { .lp-topic { grid-template-columns: 1fr; } .lp-topic-art { display: none; } }
            .lp-topic p { font-size: 15px; line-height: 1.6; color: rgb(var(--c-gray-600)); margin: 0 0 8px; max-width: 32rem; }
            .lp-topic-actions { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; margin-top: 18px; }
            .lp-topic-actions .lp-link { margin-top: 0; }
            @for($i = 0; $i < 5; $i++)
                #topic-{{ $i }}:checked ~ .lp-chips label[for="topic-{{ $i }}"] { background: rgb(var(--s-gray-900)); border-color: rgb(var(--s-gray-900)); color: #fff; }
                #topic-{{ $i }}:checked ~ .lp-topics .lp-topic-{{ $i }} { display: grid; }
                #topic-{{ $i }}:focus-visible ~ .lp-chips label[for="topic-{{ $i }}"] { outline: 2px solid rgb(var(--c-indigo-500)); outline-offset: 2px; }
            @endfor
        </style>
    @endpush

    {{-- 1. Hero --}}
    <section class="lp-panel" aria-labelledby="lp-title">
        <div class="lp-hero">
            <div>
                <h1 id="lp-title" class="lp-h1">Find the right <span class="lp-accent">class</span> for you</h1>
                <p class="lp-lead">Classes taught by real teachers. Try the free preview lessons, then join to follow the courses and track your progress.</p>

                <form method="GET" action="{{ route('home') }}#classes" class="lp-search" role="search">
                    @if($price)<input type="hidden" name="price" value="{{ $price }}">@endif
                    <label for="lp-q" style="position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0);">Search classes</label>
                    <input id="lp-q" type="search" name="q" value="{{ $search }}" placeholder="Search by class, topic or teacher" autocomplete="off">
                    <button type="submit" class="pub-btn pub-btn-primary">Find a class</button>
                </form>
                @if($tabCounts['free'] && ! $isFiltered)
                    <a href="{{ route('home', ['price' => 'free']) }}#classes" class="lp-link">Browse free classes &nearr;</a>
                @endif

                <div class="lp-stats">
                    <div class="lp-stat" style="background: rgb(var(--c-white));">
                        <small>Classes</small><strong>{{ number_format($stats['classes']) }}</strong>
                    </div>
                    <div class="lp-stat" style="background: rgb(var(--c-violet-100)); border-color: rgb(var(--c-violet-200));">
                        <small>Courses</small><strong>{{ number_format($stats['courses']) }}</strong>
                    </div>
                    <div class="lp-stat" style="background: rgb(var(--c-amber-100)); border-color: rgb(var(--c-amber-200));">
                        <small>Students</small><strong>{{ number_format($stats['students']) }}</strong>
                    </div>
                </div>
            </div>

            <div class="lp-hero-art" aria-hidden="true">
                @if($teachers->isNotEmpty())
                    <div class="lp-teachers">
                        <span>Taught by {{ $teachers->count() }} {{ Str::plural('teacher', $teachers->count()) }}</span>
                        <div class="lp-avatars">
                            @foreach($teachers->take(4) as $teacher)
                                <span style="background: {{ $tints[$loop->index % 4][0] }}; color: {{ $tints[$loop->index % 4][1] }};">{{ $initials($teacher) }}</span>
                            @endforeach
                            @if($teachers->count() > 4)
                                <span style="background: rgb(var(--c-amber-300)); color: rgb(var(--c-gray-900)); font-size: 11px;">+{{ $teachers->count() - 4 }}</span>
                            @endif
                        </div>
                    </div>
                @endif
                {{-- A stack of lesson cards: the shapes are drawn here, no image files. --}}
                <svg viewBox="0 0 420 320" width="100%" role="presentation">
                    <rect x="70" y="70" width="250" height="170" rx="22" transform="rotate(-10 195 155)" style="fill: rgb(var(--c-amber-100)); stroke: rgb(var(--c-amber-300));" stroke-width="2"/>
                    <rect x="90" y="80" width="250" height="170" rx="22" transform="rotate(5 215 165)" style="fill: rgb(var(--c-violet-100)); stroke: rgb(var(--c-violet-300));" stroke-width="2"/>
                    <g transform="rotate(-3 210 170)">
                        <rect x="85" y="90" width="250" height="170" rx="22" style="fill: rgb(var(--c-white)); stroke: rgb(var(--c-gray-300));" stroke-width="2"/>
                        <rect x="108" y="114" width="58" height="58" rx="14" style="fill: rgb(var(--c-indigo-600));"/>
                        <path d="M128 130 L150 143 L128 156 Z" fill="#fff"/>
                        <rect x="180" y="120" width="128" height="12" rx="6" style="fill: rgb(var(--c-gray-800));"/>
                        <rect x="180" y="144" width="92" height="10" rx="5" style="fill: rgb(var(--c-gray-300));"/>
                        <rect x="108" y="196" width="200" height="10" rx="5" style="fill: rgb(var(--c-gray-200));"/>
                        <rect x="108" y="196" width="130" height="10" rx="5" style="fill: rgb(var(--c-emerald-500));"/>
                        <rect x="108" y="222" width="86" height="22" rx="11" style="fill: rgb(var(--c-indigo-50)); stroke: rgb(var(--c-indigo-200));"/>
                    </g>
                    <path d="M360 50 l7 16 17 2 -13 11 4 17 -15 -9 -15 9 4 -17 -13 -11 17 -2z" style="fill: rgb(var(--c-amber-400));"/>
                    <path d="M45 230 l5 11 12 1 -9 8 3 12 -11 -6 -11 6 3 -12 -9 -8 12 -1z" style="fill: rgb(var(--c-violet-400));"/>
                    <circle cx="370" cy="270" r="9" style="fill: rgb(var(--c-indigo-300));"/>
                    <path d="M30 70 q20 -30 40 0 t40 0" fill="none" style="stroke: rgb(var(--c-gray-300));" stroke-width="3" stroke-linecap="round"/>
                </svg>
            </div>
        </div>
    </section>

    {{-- 2. Classes --}}
    <section id="classes" class="lp-panel" aria-labelledby="lp-classes-title">
        <div class="lp-section-head">
            <h2 id="lp-classes-title" class="lp-h2">
                @if($search !== '')
                    Results for <span class="lp-accent">“{{ $search }}”</span>
                @else
                    Take your learning <span class="lp-accent">further</span>
                @endif
            </h2>
            <div class="lp-section-note">
                <span class="lp-eyebrow">Our classes</span>
                <p>{{ $classrooms->total() }} {{ Str::plural('class', $classrooms->total()) }} you can join today, most at your own pace.</p>
            </div>
        </div>

        <nav class="lp-tabs" aria-label="Price">
            @foreach($tabs as $value => $label)
                <a href="{{ route('home', array_filter(['q' => $search ?: null, 'price' => $value ?: null])) }}#classes"
                   class="lp-tab" @if((string) $price === $value) aria-current="page" @endif>{{ $label }} ({{ $tabCounts[$value] }})</a>
            @endforeach
        </nav>

        @if($classrooms->isEmpty())
            <div class="lp-empty">
                <p style="margin: 0 0 12px; font-weight: 600; color: rgb(var(--c-gray-700));">No classes found.</p>
                @if($isFiltered)
                    <a href="{{ route('home') }}#classes" class="pub-btn pub-btn-outline">Clear search</a>
                @else
                    <p style="margin: 0;">Public classes will show up here.</p>
                @endif
            </div>
        @else
            <div class="lp-grid">
                @foreach($classrooms as $classroom)
                    @php
                        $panel = $panels[$loop->index % 4];
                        $counts = $lessonCounts[$classroom->id] ?? null;
                        $lessons = (int) ($counts->lessons ?? 0);
                        $summary = filled($classroom->description)
                            ? $classroom->description
                            : ($classroom->courses->isNotEmpty() ? 'Covers ' . $classroom->courses->pluck('title')->take(3)->implode(', ') . ($classroom->courses_count > 3 ? ' and more' : '') . '.' : 'New class: courses are on their way.');
                        $variant = $classroom->id % 4;
                        // The first course with a thumbnail stands in for the class.
                        $cover = $classroom->courses->first(fn ($course) => $course->thumbnail_path)?->thumbnailUrl();
                    @endphp
                    <article class="lp-card">
                        <div class="lp-art" style="background: {{ $panel['bg'] }}; color: {{ $panel['ink'] }};" aria-hidden="true">
                            <span class="lp-price">{{ $classroom->isPaid() ? $classroom->priceLabel() : 'Free' }}</span>
                            @if($cover)
                                <img src="{{ $cover }}" alt="" loading="lazy" style="position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover;">
                            @else
                            {{-- One of four abstract motifs, fixed per class so it doesn't change between visits. --}}
                            <svg width="140" height="110" viewBox="0 0 140 110" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                                @switch($variant)
                                    @case(0)
                                        <rect x="20" y="22" width="70" height="56" rx="10"/><path d="M34 40h42M34 52h30M34 64h36"/><path d="M100 30l14 14-30 30H70V60z" fill="currentColor" fill-opacity=".15"/>
                                        @break
                                    @case(1)
                                        <circle cx="50" cy="55" r="28" fill="currentColor" fill-opacity=".15"/><path d="M44 42l18 13-18 13z" fill="currentColor"/><path d="M95 30v50M110 40v30M125 48v14"/>
                                        @break
                                    @case(2)
                                        <path d="M25 80l25-40 20 25 15-15 30 30z" fill="currentColor" fill-opacity=".15"/><circle cx="95" cy="32" r="10"/><path d="M20 90h100"/>
                                        @break
                                    @default
                                        <path d="M70 18l9 20 22 3-16 15 4 22-19-11-19 11 4-22-16-15 22-3z" fill="currentColor" fill-opacity=".2"/><circle cx="28" cy="80" r="6"/><circle cx="114" cy="84" r="4"/><path d="M20 30q10-10 20 0"/>
                                @endswitch
                            </svg>
                            @endif
                        </div>
                        <div class="lp-card-body">
                            <h3><a href="{{ $classroom->url() }}">{{ $classroom->title }}</a></h3>
                            <x-class-features :features="$features[$classroom->id] ?? []" :limit="3" />
                            <p>{{ Str::limit($summary, 110) }}</p>
                            <div class="lp-card-meta">
                                {{ $classroom->admin?->name ?? 'Teacher' }}
                                · {{ $classroom->courses_count }} {{ Str::plural('course', $classroom->courses_count) }}
                                · {{ $lessons }} {{ Str::plural('lesson', $lessons) }}
                            </div>
                            <span class="pub-btn pub-btn-primary" aria-hidden="true">More details</span>
                        </div>
                    </article>
                @endforeach
            </div>

            @if($classrooms->hasPages())
                <nav class="lp-pager" aria-label="Pages">
                    @if($classrooms->previousPageUrl())
                        <a href="{{ $classrooms->previousPageUrl() }}#classes" class="pub-btn pub-btn-outline" rel="prev">&larr; Previous</a>
                    @endif
                    <span>Page {{ $classrooms->currentPage() }} of {{ $classrooms->lastPage() }}</span>
                    @if($classrooms->nextPageUrl())
                        <a href="{{ $classrooms->nextPageUrl() }}#classes" class="pub-btn pub-btn-outline" rel="next">Next &rarr;</a>
                    @endif
                </nav>
            @endif
        @endif
    </section>

    {{-- 3. Free classes banner --}}
    @if($tabCounts['free'] && ! $isFiltered)
        <section class="lp-banner" aria-labelledby="lp-free-title">
            <div>
                <h2 id="lp-free-title" class="lp-h2">Upgrade your skills with <em>free</em> classes</h2>
                <p>{{ $tabCounts['free'] }} {{ Str::plural('class', $tabCounts['free']) }} cost nothing to join. Follow the courses at your own pace, submit exercises and get feedback from your teacher.</p>
                <a href="{{ route('home', ['price' => 'free']) }}#classes" class="pub-btn lp-btn-dark">Start now</a>
            </div>
            <div class="lp-banner-art lp-tiles" aria-hidden="true">
                <span style="background: rgb(var(--c-indigo-600));"></span>
                <span style="background: rgb(var(--c-white));"></span>
                <span style="background: rgb(var(--c-violet-300));"></span>
                <span style="background: rgb(var(--s-gray-900));"></span>
            </div>
        </section>
    @endif

    {{-- 4. Explore top courses --}}
    @if($topCourses->isNotEmpty() && ! $isFiltered)
        <section id="explore" class="lp-panel lp-explore" aria-labelledby="lp-explore-title">
            <div class="lp-section-head" style="margin-bottom: 0;">
                <h2 id="lp-explore-title" class="lp-h2">Explore top <span class="lp-accent">courses</span></h2>
                <div class="lp-section-note">
                    <span class="lp-eyebrow">Our courses</span>
                    <p>The courses with the most to learn, and the classes that teach them.</p>
                </div>
            </div>

            @foreach($topCourses as $course)
                <input type="radio" name="lp-topic" id="topic-{{ $loop->index }}" @checked($loop->first)>
            @endforeach
            <div class="lp-chips" role="presentation">
                @foreach($topCourses as $course)
                    <label for="topic-{{ $loop->index }}">{{ $course->title }}</label>
                @endforeach
            </div>

            <div class="lp-topics">
                @foreach($topCourses as $course)
                    @php
                        $about = filled($course->description)
                            ? $course->description
                            : $course->lessons_count . ' ' . Str::plural('lesson', $course->lessons_count) . ($course->creator?->name ? ' by ' . $course->creator->name : '') . '.';
                        $panel = $panels[$loop->index % 4];
                    @endphp
                    <div class="lp-topic lp-topic-{{ $loop->index }}">
                        <div>
                            <p>{{ Str::limit($about, 260) }}</p>
                            <p style="font-size: 13px; color: rgb(var(--c-gray-500));">
                                Taught in {{ $course->classrooms->pluck('title')->take(3)->implode(', ') }}.
                            </p>
                            <div class="lp-topic-actions">
                                <a href="{{ $course->url() }}" class="pub-btn pub-btn-primary">View course</a>
                                <a href="{{ route('home', ['q' => $course->title]) }}#classes" class="lp-link">Find classes &nearr;</a>
                            </div>
                        </div>
                        <div class="lp-topic-art" aria-hidden="true"
                             style="height: 180px; border-radius: 20px; overflow: hidden; background: {{ $panel['bg'] }}; color: {{ $panel['ink'] }}; display: flex; align-items: center; justify-content: center; font-size: 64px; font-weight: 800; letter-spacing: -0.04em;">
                            @if($course->thumbnailUrl())
                                <img src="{{ $course->thumbnailUrl() }}" alt="" loading="lazy" style="width: 100%; height: 100%; object-fit: cover;">
                            @else
                                {{ Str::upper(Str::substr($course->title, 0, 2)) }}
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</x-public-layout>
