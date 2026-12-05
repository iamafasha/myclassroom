{{--
    "Web address" input for a slug. Empty means "make it from the title".

    model   wire:model name of the slug property
    prefix  the address before the slug, e.g. https://site/classes/
    id      input id (unique on the page)
    editing true on an edit form, to explain that old links keep working
--}}
@props(['model', 'prefix', 'id' => null, 'editing' => false])

@php $id ??= 'slug-' . \Illuminate\Support\Str::slug($model); @endphp

<div>
    <label for="{{ $id }}" style="display: block; font-size: 13px; font-weight: 600; color: rgb(var(--c-gray-700)); margin-bottom: 6px;">
        Web address <span style="font-weight: 400; color: rgb(var(--c-gray-500));">(optional)</span>
    </label>
    <div style="display: flex; align-items: stretch; border: 1px solid rgb(var(--c-gray-300)); border-radius: 8px; overflow: hidden; background: rgb(var(--c-white));">
        <span style="display: flex; align-items: center; padding: 0 10px; font-size: 13px; color: rgb(var(--c-gray-500)); background: rgb(var(--c-gray-50)); border-right: 1px solid rgb(var(--c-gray-200)); white-space: nowrap; max-width: 55%; overflow: hidden; text-overflow: ellipsis; direction: rtl;"
              title="{{ $prefix }}">{{ $prefix }}</span>
        <input id="{{ $id }}" type="text" wire:model="{{ $model }}" placeholder="made-from-the-title" autocomplete="off" spellcheck="false"
               style="flex: 1; min-width: 0; border: 0; outline: none; padding: 10px 12px; font-size: 14px; background: transparent; color: rgb(var(--c-gray-900)); font-family: inherit;">
    </div>
    <span style="display: block; font-size: 12px; color: rgb(var(--c-gray-500)); margin-top: 4px;">
        Letters, numbers and dashes. Leave empty to make it from the title.
        @if($editing) If you change it, the old address keeps working and redirects here. @endif
    </span>
    @error($model) <span style="display: block; color: rgb(var(--c-red-500)); font-size: 12px; margin-top: 4px;">{{ $message }}</span> @enderror
</div>
