{{--
    Edit a class's name and type (private or public). The host Livewire component owns
    the state; this only renders it.

    title     wire:model name for the class name
    type      wire:model name for the boolean "is public"
    isPublic  that boolean's current value, to highlight the chosen type
    description  wire:model name for the public description; omit to hide it
    slug      wire:model name for the web address; omit to hide it
    price     wire:model name for the price (empty for free); omit to hide pricing
    currency  wire:model name for the price's currency
    save      method called on submit
    cancel    method called on Cancel, Escape or a click on the backdrop
    inline    render as a card on the page (the class Settings tab) instead of a dialog;
              Cancel becomes "Discard changes"
--}}
@props(['title', 'type', 'isPublic' => false, 'description' => null, 'slug' => null, 'price' => null, 'currency' => null, 'save', 'cancel', 'inline' => false])

@php
    $types = [
        [
            'value' => false,
            'label' => 'Private',
            'hint' => 'Only people you invite can join.',
            'icon' => 'M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z',
        ],
        [
            'value' => true,
            'label' => 'Public',
            'hint' => 'Anyone can find it under Discover and join without an invite.',
            'icon' => 'M21 12a9 9 0 11-18 0 9 9 0 0118 0zM3.6 9h16.8M3.6 15h16.8M12 3a15 15 0 010 18a15 15 0 010-18z',
        ],
    ];
@endphp

@if($inline)
<div>
    <form wire:submit="{{ $save }}"
          style="background-color: rgb(var(--c-white)); border: 1px solid rgb(var(--c-gray-200)); border-radius: 12px; padding: clamp(18px, 3vw, 28px);">
        <h2 id="class-edit-heading" style="margin: 0 0 4px; font-size: 18px; font-weight: 700; color: rgb(var(--c-gray-900));">Class details</h2>
        <p style="margin: 0 0 20px; font-size: 13px; color: rgb(var(--c-gray-500));">Name, address, description, who can join and price.</p>
@else
<div wire:keydown.escape.window="{{ $cancel }}"
     wire:click.self="{{ $cancel }}"
     role="dialog" aria-modal="true" aria-labelledby="class-edit-heading"
     style="position: fixed; inset: 0; background-color: rgba(0, 0, 0, 0.5); z-index: 50; display: flex; align-items: center; justify-content: center; padding: 16px;">
    <form wire:submit="{{ $save }}"
          style="background-color: rgb(var(--c-white)); border-radius: 12px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); padding: 24px; width: 100%; max-width: 30rem;">
        <h2 id="class-edit-heading" style="margin: 0 0 18px; font-size: 18px; font-weight: 700; color: rgb(var(--c-gray-900));">Edit class</h2>
@endif

        <div style="margin-bottom: 18px;">
            <label for="class-edit-title" style="display: block; font-size: 13px; font-weight: 600; color: rgb(var(--c-gray-700)); margin-bottom: 6px;">Class name</label>
            <input id="class-edit-title" type="text" wire:model="{{ $title }}" @unless($inline) autofocus @endunless placeholder="e.g. Computer Science 101"
                   style="width: 100%; padding: 10px 12px; border-radius: 8px; border: 1px solid rgb(var(--c-gray-300)); font-size: 14px; outline: none; background: rgb(var(--c-white)); color: rgb(var(--c-gray-900));">
            @error($title) <span style="display: block; color: rgb(var(--c-red-500)); font-size: 12px; margin-top: 4px;">{{ $message }}</span> @enderror
        </div>

        @if($slug)
            <div style="margin-bottom: 18px;">
                <x-slug-field :model="$slug" id="class-edit-slug" :prefix="url('/classes') . '/'" editing />
            </div>
        @endif

        @if($description)
            <div style="margin-bottom: 18px;">
                <label for="class-edit-description" style="display: block; font-size: 13px; font-weight: 600; color: rgb(var(--c-gray-700)); margin-bottom: 6px;">Description</label>
                <textarea id="class-edit-description" wire:model="{{ $description }}" rows="3" placeholder="What will people learn? Shown on the class's public page and in search results."
                          style="width: 100%; padding: 10px 12px; border-radius: 8px; border: 1px solid rgb(var(--c-gray-300)); font-size: 14px; outline: none; resize: vertical; font-family: inherit; background: rgb(var(--c-white)); color: rgb(var(--c-gray-900));"></textarea>
                @error($description) <span style="display: block; color: rgb(var(--c-red-500)); font-size: 12px; margin-top: 4px;">{{ $message }}</span> @enderror
            </div>
        @endif

        <fieldset style="border: none; margin: 0; padding: 0;">
            <legend style="font-size: 13px; font-weight: 600; color: rgb(var(--c-gray-700)); margin-bottom: 6px; padding: 0;">Class type</legend>
            <div style="display: grid; gap: 8px;">
                @foreach($types as $option)
                    @php $selected = (bool) $isPublic === $option['value']; @endphp
                    <label style="display: flex; align-items: flex-start; gap: 10px; padding: 12px; border-radius: 8px; cursor: pointer; transition: background-color 0.2s, border-color 0.2s;
                                  border: 1px solid {{ $selected ? 'rgb(var(--c-indigo-300))' : 'rgb(var(--c-gray-200))' }};
                                  background: {{ $selected ? 'rgb(var(--c-indigo-50))' : 'rgb(var(--c-white))' }};">
                        <input type="radio" name="class-edit-type" wire:model.live="{{ $type }}" value="{{ $option['value'] ? '1' : '0' }}"
                               @checked($selected)
                               style="margin-top: 3px; accent-color: rgb(var(--c-indigo-600)); cursor: pointer;">
                        <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="flex-shrink: 0; margin-top: 2px; color: {{ $selected ? 'rgb(var(--c-indigo-600))' : 'rgb(var(--c-gray-500))' }};">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $option['icon'] }}"></path>
                        </svg>
                        <span>
                            <span style="display: block; font-size: 13px; font-weight: 600; color: rgb(var(--c-gray-800));">{{ $option['label'] }}</span>
                            <span style="display: block; font-size: 12px; color: rgb(var(--c-gray-500)); margin-top: 2px;">{{ $option['hint'] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error($type) <span style="display: block; color: rgb(var(--c-red-500)); font-size: 12px; margin-top: 4px;">{{ $message }}</span> @enderror
        </fieldset>

        @if($price)
            <div style="margin-top: 18px;">
                <label for="class-edit-price" style="display: block; font-size: 13px; font-weight: 600; color: rgb(var(--c-gray-700)); margin-bottom: 6px;">Price</label>
                <div style="display: flex; gap: 8px;">
                    <select wire:model="{{ $currency }}" aria-label="Currency"
                            style="padding: 10px 8px; border-radius: 8px; border: 1px solid rgb(var(--c-gray-300)); font-size: 14px; background: rgb(var(--c-white)); color: rgb(var(--c-gray-900));">
                        @foreach(config('payments.currencies') as $code)
                            <option value="{{ $code }}">{{ $code }}</option>
                        @endforeach
                    </select>
                    <input id="class-edit-price" type="text" inputmode="decimal" wire:model="{{ $price }}" placeholder="Free"
                           style="flex: 1; min-width: 0; padding: 10px 12px; border-radius: 8px; border: 1px solid rgb(var(--c-gray-300)); font-size: 14px; outline: none; background: rgb(var(--c-white)); color: rgb(var(--c-gray-900));">
                </div>
                <span style="display: block; font-size: 12px; color: rgb(var(--c-gray-500)); margin-top: 4px;">
                    Leave empty for a free class. With a price, people who join see only the lessons you mark as free preview until they pay once. People you invite, and everyone already in the class, keep full access.
                </span>
                @error($price) <span style="display: block; color: rgb(var(--c-red-500)); font-size: 12px; margin-top: 4px;">{{ $message }}</span> @enderror
                @error($currency) <span style="display: block; color: rgb(var(--c-red-500)); font-size: 12px; margin-top: 4px;">{{ $message }}</span> @enderror
            </div>
        @endif

        <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 22px;">
            <button type="button" wire:click="{{ $cancel }}"
                    style="padding: 8px 16px; border: 1px solid rgb(var(--c-gray-300)); border-radius: 8px; background-color: rgb(var(--c-white)); font-size: 13px; font-weight: 600; color: rgb(var(--c-gray-700)); cursor: pointer;">{{ $inline ? 'Discard changes' : 'Cancel' }}</button>
            <button type="submit" wire:loading.attr="disabled" wire:target="{{ $save }}"
                    style="padding: 8px 16px; border: none; border-radius: 8px; background-color: #4F46E5; color: white; font-size: 13px; font-weight: 600; cursor: pointer;">Save changes</button>
        </div>
    </form>
</div>
