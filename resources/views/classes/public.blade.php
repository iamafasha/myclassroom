{{-- Public class page: see App\Support\PublicClassPage. --}}
@php
    $teacher = $classroom->admin?->name;
    $isPaid = $classroom->isPaid();
    $user = auth()->user();
    $structured = [
        '@context' => 'https://schema.org',
        '@type' => 'Course',
        'name' => $classroom->title,
        'description' => \Illuminate\Support\Str::limit($description, 500),
        'url' => $classroom->url(),
        'provider' => ['@type' => 'Organization', 'name' => config('app.name'), 'url' => url('/')],
        'hasCourseInstance' => [array_filter([
            '@type' => 'CourseInstance',
            'courseMode' => 'online',
            'instructor' => $teacher ? ['@type' => 'Person', 'name' => $teacher] : null,
        ])],
        'offers' => [[
            '@type' => 'Offer',
            'category' => $isPaid ? 'Paid' : 'Free',
            'price' => $isPaid ? (string) $classroom->price : '0',
            'priceCurrency' => $classroom->currency ?? config('payments.currency'),
            'url' => $classroom->url(),
        ]],
        'hasPart' => $classroom->courses->map(fn ($course) => [
            '@type' => 'Course',
            'name' => $course->title,
            'url' => $course->url(),
        ])->all(),
    ];
@endphp

@php $cover = $classroom->courses->first(fn ($course) => $course->thumbnail_path)?->thumbnailUrl(); @endphp
<x-public-layout :title="$classroom->title" :description="$description" :canonical="$classroom->url()" :image="$cover">
    @push('head')
        <meta property="og:type" content="website">
        <script type="application/ld+json">{!! json_encode($structured, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
        @include('partials.public-detail-styles')
    @endpush

    <div class="cp-grid">
        <article>
            <nav class="cp-crumbs" aria-label="Breadcrumb">
                <a href="{{ route('home') }}">Classes</a> &rsaquo; {{ $classroom->title }}
            </nav>

            <h1 class="cp-title">{{ $classroom->title }}</h1>
            <p class="cp-lead">{{ $description }}</p>

            <div class="cp-facts">
                @if($teacher)<span>Taught by <strong>{{ $teacher }}</strong></span>@endif
                <span>{{ $classroom->courses->count() }} {{ \Illuminate\Support\Str::plural('course', $classroom->courses->count()) }}</span>
                <span>{{ $lessonCount }} {{ \Illuminate\Support\Str::plural('lesson', $lessonCount) }}</span>
                @if($isPaid && $previewCount)
                    <span>{{ $previewCount }} free {{ \Illuminate\Support\Str::plural('preview', $previewCount) }}</span>
                @endif
                <span>{{ $classroom->users_count }} {{ \Illuminate\Support\Str::plural('student', $classroom->users_count) }}</span>
            </div>

            <x-class-features :features="$features" style="margin-top: 16px;" />

            <h2 class="cp-section-title">What you'll take</h2>
            @forelse($classroom->courses as $course)
                <section class="cp-course">
                    <h3 class="cp-course-title">
                        @if($course->thumbnailUrl())
                            <img src="{{ $course->thumbnailUrl() }}" alt="" class="cp-course-thumb" loading="lazy">
                        @else
                            <span class="cp-step">{{ $loop->iteration }}</span>
                        @endif
                        <a href="{{ $course->url() }}">{{ $course->title }}</a>
                    </h3>
                    @foreach($course->modules as $module)
                        <details class="cp-module" @if($loop->parent->first && $loop->first) open @endif>
                            <summary>
                                <span>{{ $module->title }}</span>
                                <span>{{ $module->moduleContents->count() }} {{ \Illuminate\Support\Str::plural('lesson', $module->moduleContents->count()) }}</span>
                            </summary>
                            <ul class="cp-lessons">
                                @foreach($module->moduleContents as $lesson)
                                    <li>
                                        <span>{{ $lesson->label ?? 'Lesson' }}</span>
                                        @if($isPaid)
                                            @if($lesson->is_free_preview)
                                                <span class="pub-badge pub-badge-free">Free preview</span>
                                            @else
                                                <svg class="cp-lock" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-label="Paid lesson" role="img">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                                </svg>
                                            @endif
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endforeach
                </section>
            @empty
                <p style="color: rgb(var(--c-gray-500));">Courses are on their way.</p>
            @endforelse
            @if($classroom->courses->count() > 1)
                <p class="cp-note">Courses open one after another, as your teacher moves the class on.</p>
            @endif
        </article>

        <aside class="cp-sticky" aria-label="Join this class">
            <div class="cp-card">
                <p class="cp-price">{{ $isPaid ? $classroom->priceLabel() : 'Free' }}</p>
                <p class="cp-offer-meta">
                    {{ $isPaid ? 'One payment, full access to every lesson.' : 'Join and start learning right away.' }}
                    @if($isPaid && $previewCount) Try {{ $previewCount }} free {{ \Illuminate\Support\Str::plural('lesson', $previewCount) }} first. @endif
                </p>

                <div class="cp-actions">
                    @guest
                        <a href="{{ route('register') }}" class="pub-btn pub-btn-primary">
                            {{ $isPaid ? 'Sign up to start the free preview' : 'Sign up to join' }}
                        </a>
                        <a href="{{ route('login') }}" class="pub-btn pub-btn-outline">I already have an account</a>
                    @else
                        <form method="POST" action="{{ route('classes.join', $classroom) }}">
                            @csrf
                            <button type="submit" class="pub-btn {{ $isPaid ? 'pub-btn-outline' : 'pub-btn-primary' }}">
                                {{ $isPaid ? 'Start the free preview' : 'Join this class' }}
                            </button>
                        </form>
                        @if($isPaid)
                            <form method="POST" action="{{ route('payments.checkout', $classroom) }}">
                                @csrf
                                <input type="hidden" name="back" value="{{ route('browse', ['class' => $classroom->id], false) }}">
                                <button type="submit" class="pub-btn pub-btn-primary">Buy for {{ $classroom->priceLabel() }}</button>
                            </form>
                        @endif
                    @endguest
                </div>
            </div>
        </aside>
    </div>
</x-public-layout>
