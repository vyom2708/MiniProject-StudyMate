{{--
    Horizontal bar for a percentage. Decorative: always print the value as text
    next to it. docs/DESIGN.md#progress-bars
    <x-progress-bar :value="60" />
--}}
@props(['value'])

<div {{ $attributes->class(['h-2 overflow-hidden rounded-full bg-surface-muted']) }} aria-hidden="true">
    <div class="h-full rounded-full bg-accent" style="width: {{ max(0, min(100, (float) $value)) }}%"></div>
</div>
