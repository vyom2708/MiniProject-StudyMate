{{--
    Submit button for an AI generation form: shows a spinner and "Generating..."
    while the request runs. Use inside a form with x-data="{ busy: false }"
    x-on:submit="busy = true". docs/DESIGN.md#ai-output
--}}
@props(['icon' => 'sparkles', 'variant' => 'primary', 'disabled' => false])

<x-button type="submit" :variant="$variant" {{ $attributes }} :disabled="$disabled"
    x-bind:disabled="busy || {{ $disabled ? 'true' : 'false' }}" x-bind:aria-busy="busy.toString()">
    <span class="inline-flex items-center gap-2" x-show="!busy"><x-icon :name="$icon" class="size-4" />{{ $slot }}</span>
    <span class="inline-flex items-center gap-2" x-show="busy" x-cloak><x-icon name="loader-circle" class="size-4 animate-spin motion-reduce:animate-none" />Generating...</span>
</x-button>
