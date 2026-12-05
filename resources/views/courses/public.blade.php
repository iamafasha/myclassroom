{{-- Public course page: see App\Support\PublicCoursePage. --}}
@php
    $teacher = $course->creator?->name;
    $structured = [
        '@context' => 'https://schema.org',
        '@type' => 'Course',
        'name' => $course->title,
        'description' => \Illuminate\Support\Str::limit($description, 500),
        'url' => $course->url(),
        'image' => $course->thumbnailUrl(),
        'provider' => [
            '@type' => 'Organization',
            'name' => config('app.name'),
            'url' => url('/'),
        ],
        'hasCourseInstance' => $offerings->map(fn ($o) => array_filter([
            '@type' => 'CourseInstance',
            'name' => $o['classroom']->title,
            'courseMode' => 'online',
            'instructor' => $o['classroom']->admin?->name ? ['@type' => 'Person', 'name' => $o['classroom']->admin->name] : null,
        ]))->all(),
        'offers' => $offerings->map(fn ($o) => [
            '@type' => 'Offer',
            'category' => $o['classroom']->isPaid() ? 'Paid' : 'Free',
            'price' => $o['classroom']->isPaid() ? (string) $o['classroom']->price : '0',
            'priceCurrency' => $o['classroom']->currency ?? config('payments.currency'),
        ])->all(),
    ];
@endphp

<x-public-layout :title="$course->title" :description="$description" :canonical="$course->url()" :image="$course->thumbnailUrl()">
    @push('head')
        <meta property="og:type" content="website">
        <script type="application/ld+json">{!! json_encode($structured, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
        @include('partials.public-detail-styles')
    @endpush

    <div class="cp-grid">
        <article>
            <nav class="cp-crumbs" aria-label="Breadcrumb">
                <a href="{{ route('home') }}">Classes</a> &rsaquo;
                @if($offerings->count() === 1)
                    <a href="{{ $offerings->first()['classroom']->url() }}">{{ $offerings->first()['classroom']->title }}</a> &rsaquo;
                @endif
                {{ $course->title }}
            </nav>

            @if($course->thumbnailUrl())
                <img src="{{ $course->thumbnailUrl() }}" alt="" class="cp-cover">
            @endif
            <h1 class="cp-title">{{ $course->title }}</h1>
            <p class="cp-lead">{{ $description }}</p>

            <div class="cp-facts">
                @if($teacher)<span>By <strong>{{ $teacher }}</strong></span>@endif
                <span>{{ $course->modules->count() }} {{ \Illuminate\Support\Str::plural('module', $course->modules->count()) }}</span>
                <span>{{ $lessonCount }} {{ \Illuminate\Support\Str::plural('lesson', $lessonCount) }}</span>
                @if($isPaidAnywhere && $previewCount)
                    <span>{{ $previewCount }} free {{ \Illuminate\Support\Str::plural('preview', $previewCount) }}</span>
                @endif
            </div>

            <h2 class="cp-section-title">What's inside</h2>
            @forelse($course->modules as $module)
                <details class="cp-module" @if($loop->first) open @endif>
                    <summary>
                        <span>{{ $module->title }}</span>
                        <span>{{ $module->moduleContents->count() }} {{ \Illuminate\Support\Str::plural('lesson', $module->moduleContents->count()) }}</span>
                    </summary>
                    <ul class="cp-lessons">
                        @foreach($module->moduleContents as $lesson)
                            <li>
                                <span>{{ $lesson->label ?? 'Lesson' }}</span>
                                @if($isPaidAnywhere)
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
            @empty
                <p style="color: rgb(var(--c-gray-500));">The syllabus is still being written.</p>
            @endforelse
        </article>

        <aside class="cp-sticky" aria-label="Join this course">
            <div class="cp-card">
                @foreach($offerings as $offering)
                    @php $classroom = $offering['classroom']; @endphp
                    <div class="cp-offer">
                        <p class="cp-price">{{ $classroom->isPaid() ? $classroom->priceLabel() : 'Free' }}</p>
                        <p class="cp-offer-name"><a href="{{ $classroom->url() }}" style="text-decoration: none;">{{ $classroom->title }}</a></p>
                        <p class="cp-offer-meta">
                            @if($classroom->admin?->name) Taught by {{ $classroom->admin->name }} · @endif
                            {{ $classroom->isPaid() ? 'One payment, full access' : 'Join and start learning' }}
                        </p>

                        <div class="cp-actions">
                            @guest
                                <a href="{{ route('register') }}" class="pub-btn pub-btn-primary">
                                    {{ $classroom->isPaid() ? 'Sign up to start the free preview' : 'Sign up to join' }}
                                </a>
                                <a href="{{ route('login') }}" class="pub-btn pub-btn-outline">I already have an account</a>
                            @else
                                @if(! $offering['isMember'])
                                    <form method="POST" action="{{ route('classes.join', $classroom) }}">
                                        @csrf
                                        <input type="hidden" name="course" value="{{ $course->slug }}">
                                        <button type="submit" class="pub-btn {{ $classroom->isPaid() ? 'pub-btn-outline' : 'pub-btn-primary' }}">
                                            {{ $classroom->isPaid() ? 'Start the free preview' : 'Join this class' }}
                                        </button>
                                    </form>
                                @endif

                                @if($classroom->isPaid() && ! $offering['isUnlocked'])
                                    <form method="POST" action="{{ route('payments.checkout', $classroom) }}">
                                        @csrf
                                        <input type="hidden" name="back" value="{{ parse_url($course->url(), PHP_URL_PATH) }}">
                                        <button type="submit" class="pub-btn pub-btn-primary">Buy for {{ $classroom->priceLabel() }}</button>
                                    </form>
                                @endif

                                @if($offering['isMember'])
                                    <p class="cp-note">You're in this class. This course opens once your teacher moves you on to it.</p>
                                @endif
                            @endguest
                        </div>
                    </div>
                @endforeach
            </div>
        </aside>
    </div>
</x-public-layout>
