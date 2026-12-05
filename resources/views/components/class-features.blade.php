{{--
    A class's feature tags ("Self paced", "Quizzes"…), from Classroom::featuresFor().

    features  list of labels
    limit     show at most this many (the rest are dropped); null for all
--}}
@props(['features' => [], 'limit' => null])

@php
    $icons = [
        'Self paced' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
        'Live classes' => 'M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z',
        'Video lessons' => 'M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664zM21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'Quizzes' => 'M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'Exercises' => 'M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z',
        'Mentor sessions' => 'M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z',
        'Free preview' => 'M15 12a3 3 0 11-6 0 3 3 0 016 0zM2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z',
    ];
    $shown = $limit ? array_slice($features, 0, $limit) : $features;
@endphp

@if($shown)
    <ul {{ $attributes->merge(['class' => 'class-features']) }} aria-label="What this class offers"
        style="list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 6px;">
        @foreach($shown as $label)
            <li style="display: inline-flex; align-items: center; gap: 5px; font-size: 12px; font-weight: 600; padding: 3px 9px; border-radius: 9999px;
                       color: rgb(var(--c-gray-700)); background: rgb(var(--c-gray-100)); border: 1px solid rgb(var(--c-gray-200)); white-space: nowrap;">
                @isset($icons[$label])
                    <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" style="flex-shrink: 0; color: rgb(var(--c-indigo-600));">
                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$label] }}" />
                    </svg>
                @endisset
                {{ $label }}
            </li>
        @endforeach
    </ul>
@endif
