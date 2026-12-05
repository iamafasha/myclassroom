{{--
    A course's thumbnail at a small size, or its initials on a tint when it has none,
    so lists line up either way.

    course  the Course
    width   px; height follows at 16:9
--}}
@props(['course', 'width' => 48])

@php $height = round($width * 9 / 16); @endphp

@if($course?->thumbnailUrl())
    <img src="{{ $course->thumbnailUrl() }}" alt="" loading="lazy" width="{{ $width }}" height="{{ $height }}"
         {{ $attributes->merge(['style' => "width: {$width}px; height: {$height}px; object-fit: cover; border-radius: 6px; flex-shrink: 0; border: 1px solid rgb(var(--c-gray-200)); display: block;"]) }}>
@else
    <span aria-hidden="true"
          {{ $attributes->merge(['style' => "width: {$width}px; height: {$height}px; border-radius: 6px; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; font-size: " . max(10, round($height * 0.42)) . "px; font-weight: 700; color: rgb(var(--c-indigo-700)); background: rgb(var(--c-indigo-50)); border: 1px solid rgb(var(--c-indigo-100));"]) }}>
        {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr((string) $course?->title, 0, 2)) }}
    </span>
@endif
