{{--
    Course thumbnail: pick an image, see it before saving, or remove the current one.

    model    wire:model name of the upload property (WithFileUploads)
    upload   that property's value, for the preview
    current  URL of the saved thumbnail, or null
    remove   wire:model name of a boolean "remove the saved one" property; omit on create forms
    removing that boolean's value
--}}
@props(['model', 'upload' => null, 'current' => null, 'remove' => null, 'removing' => false])

@php
    $id = 'thumb-' . \Illuminate\Support\Str::slug($model);
    $preview = null;
    if ($upload && method_exists($upload, 'temporaryUrl')) {
        try { $preview = $upload->temporaryUrl(); } catch (\Throwable $e) { $preview = null; }
    }
    $preview ??= $removing ? null : $current;
@endphp

<div>
    <span style="display: block; font-size: 13px; font-weight: 600; color: rgb(var(--c-gray-700)); margin-bottom: 6px;">
        Thumbnail <span style="font-weight: 400; color: rgb(var(--c-gray-500));">(optional)</span>
    </span>
    <div style="display: flex; align-items: center; gap: 14px;">
        <div style="width: 128px; aspect-ratio: 16 / 9; flex-shrink: 0; border-radius: 10px; overflow: hidden; border: 1px solid rgb(var(--c-gray-200)); background: rgb(var(--c-gray-100)); display: flex; align-items: center; justify-content: center; color: rgb(var(--c-gray-400));">
            @if($preview)
                <img src="{{ $preview }}" alt="" style="width: 100%; height: 100%; object-fit: cover; display: block;">
            @else
                <svg width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
            @endif
        </div>
        <div style="display: flex; flex-direction: column; gap: 6px; min-width: 0;">
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <label for="{{ $id }}" style="display: inline-flex; align-items: center; padding: 7px 12px; border: 1px solid rgb(var(--c-gray-300)); border-radius: 8px; font-size: 13px; font-weight: 600; color: rgb(var(--c-gray-700)); background: rgb(var(--c-white)); cursor: pointer;">
                    {{ $preview ? 'Change image' : 'Upload image' }}
                </label>
                <input id="{{ $id }}" type="file" wire:model="{{ $model }}" accept="image/png,image/jpeg,image/webp" style="position: absolute; width: 1px; height: 1px; opacity: 0;">
                @if($remove && $current && ! $removing && ! $upload)
                    <button type="button" wire:click="$set('{{ $remove }}', true)"
                            style="padding: 7px 12px; border: 1px solid rgb(var(--c-red-200)); border-radius: 8px; font-size: 13px; font-weight: 600; color: rgb(var(--c-red-600)); background: rgb(var(--c-white)); cursor: pointer;">Remove</button>
                @elseif($upload)
                    <button type="button" wire:click="$set('{{ $model }}', null)"
                            style="padding: 7px 12px; border: 1px solid rgb(var(--c-gray-300)); border-radius: 8px; font-size: 13px; font-weight: 600; color: rgb(var(--c-gray-600)); background: rgb(var(--c-white)); cursor: pointer;">Cancel</button>
                @elseif($remove && $removing)
                    <button type="button" wire:click="$set('{{ $remove }}', false)"
                            style="padding: 7px 12px; border: 1px solid rgb(var(--c-gray-300)); border-radius: 8px; font-size: 13px; font-weight: 600; color: rgb(var(--c-gray-600)); background: rgb(var(--c-white)); cursor: pointer;">Keep image</button>
                @endif
            </div>
            <span wire:loading wire:target="{{ $model }}" style="font-size: 12px; color: rgb(var(--c-indigo-600));">Uploading…</span>
            <span style="font-size: 12px; color: rgb(var(--c-gray-500));">
                @if($remove && $removing) Removed when you save. @else JPG, PNG or WebP, up to 4 MB. Wide images (16:9) look best. @endif
            </span>
            @error($model) <span style="font-size: 12px; color: rgb(var(--c-red-500));">{{ $message }}</span> @enderror
        </div>
    </div>
</div>
