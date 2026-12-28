{{--
    Button / button-styled link. docs/DESIGN.md#buttons
    <x-button>Save</x-button>
    <x-button variant="secondary" href="..." icon="arrow-left">Back</x-button>
    <x-button variant="ghost" square icon="x"><span class="sr-only">Close</span></x-button>
--}}
@props([
    'variant' => 'primary', // primary | secondary | ghost | danger | danger-ghost
    'size' => 'md',         // sm | md | lg
    'href' => null,
    'type' => 'button',
    'icon' => null,
    'iconRight' => null,
    'square' => false,      // icon-only: width = height
    'disabled' => false,
])

@php
    $classes = [
        'inline-flex select-none items-center justify-center gap-2 whitespace-nowrap rounded-control font-medium',
        'transition-colors duration-150 ease-calm disabled:pointer-events-none disabled:opacity-50 aria-disabled:pointer-events-none aria-disabled:opacity-50',
        match ($size) {
            'sm' => $square ? 'size-9 pointer-coarse:size-11' : 'h-9 px-3 text-sm pointer-coarse:h-11',
            'lg' => $square ? 'size-12' : 'h-12 px-5 text-base',
            default => $square ? 'size-10 pointer-coarse:size-11' : 'h-10 px-4 text-sm pointer-coarse:h-11',
        },
        match ($variant) {
            'secondary' => 'border border-line-strong bg-surface text-ink hover:bg-surface-muted',
            'ghost' => 'text-ink-muted hover:bg-surface-muted hover:text-ink',
            'danger' => 'bg-danger text-white hover:bg-danger-hover',
            'danger-ghost' => 'text-error hover:bg-error-soft',
            default => 'bg-accent-strong text-white hover:bg-accent-strong-hover',
        },
    ];
    $iconSize = $size === 'lg' ? 'size-5' : 'size-4';
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }} @if ($disabled) aria-disabled="true" tabindex="-1" @endif>
        @if ($icon)<x-icon :name="$icon" :class="$iconSize" />@endif
        {{ $slot }}
        @if ($iconRight)<x-icon :name="$iconRight" :class="$iconSize" />@endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }} @disabled($disabled)>
        @if ($icon)<x-icon :name="$icon" :class="$iconSize" />@endif
        {{ $slot }}
        @if ($iconRight)<x-icon :name="$iconRight" :class="$iconSize" />@endif
    </button>
@endif
