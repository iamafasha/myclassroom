{{--
    Shell for pages anyone can open without signing in: the landing page and public
    course pages. Server-rendered and light, so search engines read everything.

    title        page title (the app name is appended)
    description  meta description, also used for social previews
    canonical    the one URL this page should be indexed under
    noindex      true for pages not worth indexing (e.g. search results)
    image        absolute URL of the picture for social previews, if any
    Push extra <head> tags (structured data, og:type) to the 'head' stack.
--}}
@props(['title' => null, 'description' => null, 'canonical' => null, 'noindex' => false, 'image' => null])

@php
    $appName = config('app.name', 'Classroom');
    $fullTitle = $title ? $title . ' · ' . $appName : $appName;
    $description = $description ? \Illuminate\Support\Str::limit(strip_tags($description), 160) : null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $fullTitle }}</title>
    @if($description)
        <meta name="description" content="{{ $description }}">
    @endif
    @if($canonical)
        <link rel="canonical" href="{{ $canonical }}">
    @endif
    @if($noindex)
        <meta name="robots" content="noindex, follow">
    @endif
    <meta property="og:site_name" content="{{ $appName }}">
    <meta property="og:title" content="{{ $title ?? $appName }}">
    @if($description)
        <meta property="og:description" content="{{ $description }}">
    @endif
    @if($canonical)
        <meta property="og:url" content="{{ $canonical }}">
    @endif
    @if($image)
        <meta property="og:image" content="{{ $image }}">
        <meta name="twitter:card" content="summary_large_image">
    @else
        <meta name="twitter:card" content="summary">
    @endif
    @stack('head')

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @include('partials.theme')
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Inter', system-ui, -apple-system, sans-serif; background: rgb(var(--c-shell)); color: rgb(var(--c-gray-900)); }
        a { color: inherit; }
        .pub-wrap { max-width: 72rem; margin: 0 auto; padding: 0 20px; }
        /* Floating header: a rounded, translucent bar that stays put while the page scrolls. */
        .pub-header { position: sticky; top: 12px; z-index: 40; padding-top: 12px; }
        .pub-bar { display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; gap: 16px; height: 64px; padding: 0 10px 0 18px;
                   background: rgb(var(--c-white) / 0.82); -webkit-backdrop-filter: saturate(1.6) blur(14px); backdrop-filter: saturate(1.6) blur(14px);
                   border: 1px solid rgb(var(--c-gray-200) / 0.8); border-radius: 18px; box-shadow: 0 6px 24px rgba(17, 24, 39, 0.06); }
        .pub-logo { display: flex; align-items: center; text-decoration: none; justify-self: start; }
        .pub-links { display: flex; align-items: center; gap: 2px; list-style: none; margin: 0; padding: 0; }
        .pub-links a { display: inline-flex; align-items: center; height: 36px; padding: 0 14px; border-radius: 9999px; font-size: 14px; font-weight: 500; color: rgb(var(--c-gray-600)); text-decoration: none; transition: color .15s, background-color .15s; }
        .pub-links a:hover { color: rgb(var(--c-gray-900)); background: rgb(var(--c-gray-100)); }
        .pub-links a[aria-current="page"] { color: rgb(var(--c-gray-900)); font-weight: 600; background: rgb(var(--c-gray-100)); }
        .pub-nav { display: flex; align-items: center; gap: 8px; justify-self: end; }
        .pub-nav .pub-btn { border-radius: 12px; }
        .pub-btn-soft { background: rgb(var(--c-white)); color: rgb(var(--c-gray-800)); border-color: rgb(var(--c-gray-200)); box-shadow: 0 1px 2px rgba(17, 24, 39, 0.06); }
        .pub-btn-soft:hover { background: rgb(var(--c-gray-50)); }
        @media (max-width: 860px) {
            .pub-bar { grid-template-columns: 1fr auto; }
            .pub-links { display: none; }
        }
        @media (max-width: 480px) {
            .pub-logo span span { display: none; } /* just the mark, so the buttons fit */
        }
        .pub-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 9px 16px; border-radius: 8px; font-size: 14px; font-weight: 600; text-decoration: none; border: 1px solid transparent; cursor: pointer; font-family: inherit; line-height: 1.2; }
        .pub-btn-primary { background: #4F46E5; color: #fff; }
        .pub-btn-primary:hover { background: #4338CA; }
        .pub-btn-ghost { background: transparent; color: rgb(var(--c-gray-700)); }
        .pub-btn-ghost:hover { background: rgb(var(--c-gray-100)); }
        .pub-btn-outline { background: rgb(var(--c-white)); color: rgb(var(--c-gray-800)); border-color: rgb(var(--c-gray-300)); }
        .pub-btn-outline:hover { background: rgb(var(--c-gray-50)); }
        .pub-badge { display: inline-flex; align-items: center; gap: 4px; font-size: 12px; font-weight: 600; padding: 3px 9px; border-radius: 9999px; white-space: nowrap; }
        .pub-badge-free { color: rgb(var(--c-emerald-700)); background: rgb(var(--c-emerald-50)); border: 1px solid rgb(var(--c-emerald-200)); }
        .pub-badge-paid { color: rgb(var(--c-amber-800)); background: rgb(var(--c-amber-50)); border: 1px solid rgb(var(--c-amber-300)); }
        .pub-footer { margin-top: 48px; padding: 40px 0 28px; border-top: 1px solid rgb(var(--c-gray-200)); font-size: 14px; color: rgb(var(--c-gray-600)); }
        .pub-footer-grid { display: grid; grid-template-columns: minmax(0, 1.6fr) repeat(3, minmax(0, 1fr)); gap: 32px; }
        @media (max-width: 760px) { .pub-footer-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .pub-footer-brand { grid-column: 1 / -1; } }
        .pub-footer-brand p { margin: 12px 0 0; max-width: 20rem; line-height: 1.6; color: rgb(var(--c-gray-500)); }
        .pub-footer h2 { font-size: 13px; font-weight: 700; color: rgb(var(--c-gray-900)); margin: 4px 0 12px; }
        .pub-footer ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
        .pub-footer ul a { color: rgb(var(--c-gray-600)); text-decoration: none; }
        .pub-footer ul a:hover { color: rgb(var(--c-indigo-600)); }
        .pub-footer-bottom { display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-top: 32px; padding-top: 20px; border-top: 1px solid rgb(var(--c-gray-200)); font-size: 13px; color: rgb(var(--c-gray-500)); }
        .pub-footer-bottom a { color: inherit; }
        .pub-flash { margin: 16px 0 0; padding: 12px 16px; border-radius: 8px; font-size: 14px; }
        .pub-flash-ok { background: rgb(var(--c-emerald-50)); border: 1px solid rgb(var(--c-emerald-200)); color: rgb(var(--c-emerald-800)); }
        .pub-flash-err { background: rgb(var(--c-red-50)); border: 1px solid rgb(var(--c-red-200)); color: rgb(var(--c-red-800)); }
        @media (max-width: 560px) { .pub-hide-sm { display: none; } }
    </style>
</head>
<body>
    @php
        $onHome = request()->routeIs('home');
        $priceTab = $onHome ? request()->query('price') : null;
        $links = [
            ['label' => 'Classes', 'href' => route('home') . '#classes', 'current' => $onHome && ! $priceTab],
            ['label' => 'Free', 'href' => route('home', ['price' => 'free']) . '#classes', 'current' => $priceTab === 'free'],
            ['label' => 'Paid', 'href' => route('home', ['price' => 'paid']) . '#classes', 'current' => $priceTab === 'paid'],
            ['label' => 'Top courses', 'href' => route('home') . '#explore', 'current' => false],
        ];
    @endphp
    <header class="pub-header">
        <div class="pub-wrap">
            <div class="pub-bar">
                <a href="{{ route('home') }}" class="pub-logo" aria-label="{{ $appName }} home">
                    <x-app-logo />
                </a>

                <nav aria-label="Main">
                    <ul class="pub-links">
                        @foreach($links as $link)
                            <li><a href="{{ $link['href'] }}" @if($link['current']) aria-current="page" @endif>{{ $link['label'] }}</a></li>
                        @endforeach
                    </ul>
                </nav>

                <div class="pub-nav">
                    @auth
                        <a href="{{ route('dashboard') }}" class="pub-btn pub-btn-primary">Go to dashboard</a>
                    @else
                        <a href="{{ route('register') }}" class="pub-btn pub-btn-soft">Sign up</a>
                        <a href="{{ route('login') }}" class="pub-btn pub-btn-primary">Log in</a>
                    @endauth
                </div>
            </div>
        </div>
    </header>

    <main class="pub-wrap">
        @if(session('payment_status') || session('status'))
            <div role="status" class="pub-flash pub-flash-ok">{{ session('payment_status') ?? session('status') }}</div>
        @endif
        @if(session('payment_error'))
            <div role="alert" class="pub-flash pub-flash-err">{{ session('payment_error') }}</div>
        @endif

        {{ $slot }}
    </main>

    <footer class="pub-footer">
        <div class="pub-wrap">
            <div class="pub-footer-grid">
                <div class="pub-footer-brand">
                    <a href="{{ route('home') }}" style="text-decoration: none;" aria-label="{{ $appName }} home"><x-app-logo :size="28" /></a>
                    <p>Online classes taught by real teachers. Try the free lessons, join a class and learn at your own pace.</p>
                </div>
                <nav aria-labelledby="footer-explore">
                    <h2 id="footer-explore">Explore</h2>
                    <ul>
                        <li><a href="{{ route('home') }}#classes">All classes</a></li>
                        <li><a href="{{ route('home', ['price' => 'free']) }}#classes">Free classes</a></li>
                        <li><a href="{{ route('home', ['price' => 'paid']) }}#classes">Paid classes</a></li>
                        <li><a href="{{ route('home') }}#explore">Top courses</a></li>
                    </ul>
                </nav>
                <nav aria-labelledby="footer-account">
                    <h2 id="footer-account">Account</h2>
                    <ul>
                        @auth
                            <li><a href="{{ route('dashboard') }}">Dashboard</a></li>
                            <li><a href="{{ route('classes.index') }}">My classes</a></li>
                        @else
                            <li><a href="{{ route('login') }}">Log in</a></li>
                            <li><a href="{{ route('register') }}">Sign up</a></li>
                        @endauth
                    </ul>
                </nav>
                <nav aria-labelledby="footer-legal">
                    <h2 id="footer-legal">Legal</h2>
                    <ul>
                        <li><a href="{{ route('privacy') }}">Privacy policy</a></li>
                        <li><a href="{{ route('cookies') }}">Cookie policy</a></li>
                    </ul>
                </nav>
            </div>
            <div class="pub-footer-bottom">
                <span>&copy; {{ date('Y') }} {{ $appName }}. All rights reserved.</span>
                <span><a href="{{ route('privacy') }}">Privacy</a> · <a href="{{ route('cookies') }}">Cookies</a></span>
            </div>
        </div>
    </footer>

    @include('partials.cookie-notice')
</body>
</html>
