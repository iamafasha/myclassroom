{{-- Light / dark / system switch for the sidebar footer. The preference itself is kept by
     the script in partials/theme.blade.php; this only reads and sets it. --}}
<div x-data="{
        open: false,
        pref: window.getThemePreference ? window.getThemePreference() : 'system',
        choose(value) { window.setThemePreference(value); this.open = false; },
     }"
     @theme-changed.window="pref = $event.detail"
     @click.outside="open = false" @keydown.escape.window="open = false"
     style="position: relative;">

    <button type="button" @click="open = !open" class="sidebar-item" :class="open ? 'active' : ''"
            title="Theme" aria-haspopup="menu" :aria-expanded="open">
        {{-- Sun --}}
        <svg x-show="pref === 'light'" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
        </svg>
        {{-- Moon --}}
        <svg x-show="pref === 'dark'" x-cloak width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
        </svg>
        {{-- Monitor --}}
        <svg x-show="pref === 'system'" x-cloak width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
        </svg>
    </button>

    <div x-show="open" x-transition x-cloak role="menu" class="theme-menu">
        @foreach (['light' => 'Light', 'dark' => 'Dark', 'system' => 'System'] as $value => $label)
            <button type="button" role="menuitemradio" class="theme-menu-option"
                    :class="pref === '{{ $value }}' ? 'selected' : ''" :aria-checked="pref === '{{ $value }}'"
                    @click="choose('{{ $value }}')">
                <span>{{ $label }}</span>
                <svg x-show="pref === '{{ $value }}'" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                </svg>
            </button>
        @endforeach
    </div>
</div>
