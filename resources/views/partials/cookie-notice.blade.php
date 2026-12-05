{{--
    Cookie notice. The site only sets essential cookies (sign-in session, security token,
    "remember me"), which need no consent, so this informs rather than asks. If analytics
    or ad cookies are ever added, this must become a real choice that blocks them until
    accepted.

    Hidden until the script below decides it hasn't been dismissed, so returning visitors
    never see it flash.
--}}
<div id="cookie-notice" role="region" aria-label="Cookie notice" hidden
     style="position: fixed; left: 16px; right: 16px; bottom: 16px; z-index: 60; max-width: 30rem; margin-left: auto;
            background: rgb(var(--c-white)); color: rgb(var(--c-gray-800)); border: 1px solid rgb(var(--c-gray-200)); border-radius: 16px;
            box-shadow: 0 12px 32px rgba(17, 24, 39, 0.14); padding: 16px 18px; font-size: 14px; line-height: 1.5;">
    <div style="display: flex; gap: 12px; align-items: flex-start;">
        <span aria-hidden="true" style="font-size: 22px; line-height: 1;">🍪</span>
        <div style="flex: 1; min-width: 0;">
            <p style="margin: 0 0 12px;">
                We only use essential cookies, to keep you signed in and to keep forms secure. No tracking or advertising.
                <a href="{{ route('cookies') }}" style="color: rgb(var(--c-indigo-600)); font-weight: 600;">Cookie policy</a>
            </p>
            <button type="button" id="cookie-notice-ok"
                    style="padding: 8px 16px; border: none; border-radius: 10px; background: #4F46E5; color: #fff; font-size: 13px; font-weight: 600; cursor: pointer; font-family: inherit;">
                Got it
            </button>
        </div>
    </div>
</div>
<script>
    (function () {
        var key = 'cookie-notice-dismissed';
        var notice = document.getElementById('cookie-notice');
        try { if (localStorage.getItem(key)) return; } catch (e) { /* storage blocked: show it */ }
        notice.hidden = false;
        document.getElementById('cookie-notice-ok').addEventListener('click', function () {
            notice.hidden = true;
            try { localStorage.setItem(key, '1'); } catch (e) {}
        });
    })();
</script>
