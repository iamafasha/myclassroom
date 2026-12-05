{{--
    Privacy policy, written from what the app actually stores and who it shares it with.
    A starting point: have it reviewed for the countries you operate in before relying on it.
--}}
@php
    $app = config('app.name');
    $contact = config('app.contact_email');
    $updated = '5 December 2026';
@endphp

<x-public-layout title="Privacy policy" description="How {{ $app }} collects, uses and protects your personal data." :canonical="route('privacy')">
    @push('head') @include('partials.legal-styles') @endpush

    <article class="legal">
        <h1>Privacy policy</h1>
        <p class="legal-updated">Last updated {{ $updated }}</p>

        <p>This policy explains what personal data {{ $app }} (“we”, “us”) collects when you use this website, why we collect it, who we share it with and the choices you have. We keep it short and only collect what we need to run your classes.</p>

        <nav class="legal-toc" aria-label="On this page">
            <ol>
                <li><a href="#collect">What we collect</a></li>
                <li><a href="#use">How we use it</a></li>
                <li><a href="#share">Who we share it with</a></li>
                <li><a href="#payments">Payments</a></li>
                <li><a href="#cookies">Cookies</a></li>
                <li><a href="#retention">How long we keep it</a></li>
                <li><a href="#rights">Your rights</a></li>
                <li><a href="#security">Security</a></li>
                <li><a href="#children">Children</a></li>
                <li><a href="#changes">Changes and contact</a></li>
            </ol>
        </nav>

        <h2 id="collect">1. What we collect</h2>
        <ul>
            <li><strong>Account details:</strong> your name, email address and a securely hashed password. If a teacher invites you, we store your email before you sign up so they can add you to their class.</li>
            <li><strong>Learning activity:</strong> the classes you join, lessons you complete, quiz scores, where you stopped in a video or PDF, and exercise answers you submit (links and uploaded files).</li>
            <li><strong>Content you upload:</strong> files, course material, thumbnails and descriptions if you teach.</li>
            <li><strong>Mentor sessions:</strong> session requests and the times you book.</li>
            <li><strong>Payment records:</strong> for paid classes, the amount, currency, status and the payment provider’s reference. We never see or store your card or mobile money details.</li>
            <li><strong>Technical data:</strong> your IP address and browser details, recorded in server logs and used to keep you signed in and protect the site.</li>
        </ul>

        <h2 id="use">2. How we use it</h2>
        <ul>
            <li>To create your account and let you join classes, follow lessons and track your progress.</li>
            <li>To let teachers see their students’ progress, submissions and scores in their own classes.</li>
            <li>To take payment for paid classes and unlock them once paid.</li>
            <li>To send emails you need: class invitations, new content in your classes, session bookings and password resets.</li>
            <li>To keep the site secure, prevent abuse and fix problems.</li>
        </ul>
        <p>We rely on carrying out our agreement with you (running your account and classes), our legitimate interest in keeping the service secure, and legal obligations (such as keeping payment records). We do not sell your data or use it for advertising.</p>

        <h2 id="share">3. Who we share it with</h2>
        <ul>
            <li><strong>Your teachers and class admins</strong> see your name, email, progress and what you submit in their classes.</li>
            <li><strong>Payment provider:</strong> paid classes are processed by Flutterwave, who receive your name, email and the payment amount.</li>
            <li><strong>Service providers</strong> who host the site, store files and send email for us, under agreements to protect your data.</li>
            <li><strong>Authorities,</strong> if the law requires it.</li>
        </ul>
        <p>Public class and course pages show the class name, teacher’s name, description and syllabus. Your own name and progress are never shown publicly.</p>

        <h2 id="payments">4. Payments</h2>
        <p>When you buy a class you are sent to Flutterwave’s secure checkout. Flutterwave handles your card, mobile money or bank details under their own <a href="https://flutterwave.com/us/privacy-policy" rel="noopener" target="_blank">privacy policy</a>. We only keep the record of the payment so we can show what you bought and give you access.</p>

        <h2 id="cookies">5. Cookies</h2>
        <p>We only use essential cookies, to keep you signed in and to protect forms. We don’t use analytics or advertising cookies. See our <a href="{{ route('cookies') }}">cookie policy</a> for the full list.</p>

        <h2 id="retention">6. How long we keep it</h2>
        <p>We keep your account data while your account is open. When you ask us to delete your account, we delete your personal data within 30 days, except payment records we must keep for tax and accounting (usually up to 7 years) and backups, which expire on a rolling basis.</p>

        <h2 id="rights">7. Your rights</h2>
        <p>Depending on where you live, you may ask to see the data we hold about you, correct it, delete it, receive a copy, or object to how we use it. To change your details or delete your account, contact us below and we will do it within 30 days. You can also complain to your local data protection authority.</p>

        <h2 id="security">8. Security</h2>
        <p>Passwords are hashed, connections are encrypted with HTTPS and access to data is limited to what each person needs. No system is perfectly secure, so please use a strong password you don’t use elsewhere.</p>

        <h2 id="children">9. Children</h2>
        <p>If you are under the age required to consent to data processing in your country, please use {{ $app }} with a parent’s or school’s permission. A teacher who adds children to a class is responsible for having that permission.</p>

        <h2 id="changes">10. Changes and contact</h2>
        <p>If we change this policy we will update the date at the top, and tell you by email for important changes.</p>
        <p>
            Questions about your data?
            @if($contact)
                Write to us at <a href="mailto:{{ $contact }}">{{ $contact }}</a>.
            @else
                Contact the {{ $app }} team.
            @endif
        </p>
    </article>
</x-public-layout>
