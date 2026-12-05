{{--
    The app's logo, as on the login and sign-up pages: the blue layered mark and
    "Classroom". Inline styles so it renders without depending on compiled Tailwind classes.

    size  height of the mark in px; the name scales with it
--}}
@props(['size' => 32])

<span {{ $attributes->merge(['style' => 'display: inline-flex; align-items: center; gap: ' . round($size / 4) . 'px; line-height: 1;']) }}>
    <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"
         style="flex-shrink: 0; color: rgb(var(--c-blue-600));">
        <path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5" />
    </svg>
    <span style="font-size: {{ round($size * 0.75) }}px; font-weight: 700; color: rgb(var(--c-gray-800));">Classroom</span>
</span>
