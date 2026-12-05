{{-- Cookie policy: the cookies and browser storage this site really uses. Keep in step with the notice. --}}
@php
    $app = config('app.name');
    $contact = config('app.contact_email');
    $sessionMinutes = (int) config('session.lifetime');
@endphp

<x-public-layout title="Cookie policy" description="The cookies {{ $app }} uses and why." :canonical="route('cookies')">
    @push('head') @include('partials.legal-styles') @endpush

    <article class="legal">
        <h1>Cookie policy</h1>
        <p class="legal-updated">Last updated 5 December 2026</p>

        <p>Cookies are small files a website stores in your browser. {{ $app }} only uses the ones it needs to work: to keep you signed in and to protect your account. We don’t use analytics, advertising or social media cookies, and we don’t track you across other websites.</p>

        <h2>Cookies we set</h2>
        <table>
            <thead>
                <tr><th scope="col">Name</th><th scope="col">What it does</th><th scope="col">How long</th></tr>
            </thead>
            <tbody>
                <tr>
                    <td><code>{{ config('session.cookie') }}</code></td>
                    <td>Keeps you signed in as you move between pages.</td>
                    <td>{{ $sessionMinutes >= 60 ? round($sessionMinutes / 60) . ' ' . \Illuminate\Support\Str::plural('hour', round($sessionMinutes / 60)) : $sessionMinutes . ' minutes' }} after your last visit</td>
                </tr>
                <tr>
                    <td><code>XSRF-TOKEN</code></td>
                    <td>Protects forms from being submitted by other websites on your behalf.</td>
                    <td>Same as above</td>
                </tr>
                <tr>
                    <td><code>remember_web_…</code></td>
                    <td>Only if you tick “Remember me”: keeps you signed in after closing the browser.</td>
                    <td>Until you log out</td>
                </tr>
            </tbody>
        </table>
        <p>These cookies are strictly necessary, so they don’t need your consent. Without them you couldn’t sign in.</p>

        <h2>Other things stored in your browser</h2>
        <ul>
            <li><strong>Theme</strong> (light, dark or system), so the site looks the way you chose.</li>
            <li><strong>Cookie notice,</strong> so we don’t show you the notice again after you click “Got it”.</li>
        </ul>
        <p>These stay on your device and are never sent to us.</p>

        <h2>Third parties</h2>
        <ul>
            <li><strong>Flutterwave</strong> sets its own cookies on its checkout page when you pay for a class. See <a href="https://flutterwave.com/us/privacy-policy" rel="noopener" target="_blank">Flutterwave’s privacy policy</a>.</li>
            <li><strong>Google Fonts</strong> delivers the typeface. Your browser asks Google’s servers for it, which shares your IP address with Google, but no cookies are set.</li>
            <li><strong>Embedded videos</strong> (such as YouTube) in a lesson may set their own cookies when they play.</li>
        </ul>

        <h2>Managing cookies</h2>
        <p>You can block or delete cookies in your browser settings. If you block the essential ones, you won’t be able to sign in.</p>

        <p>
            Questions?
            @if($contact)
                Write to us at <a href="mailto:{{ $contact }}">{{ $contact }}</a>.
            @else
                Contact the {{ $app }} team.
            @endif
            See also our <a href="{{ route('privacy') }}">privacy policy</a>.
        </p>
    </article>
</x-public-layout>
