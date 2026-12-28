{{--
    Sidebar link. Not built yet? Pass :soon="true" to show it disabled with a "Soon" label.
    The label hides when the desktop sidebar is collapsed (then shown as a tooltip).
--}}
@props(['href' => null, 'icon', 'label', 'active' => false, 'soon' => false])

@php
    $base = 'group flex h-11 items-center gap-3 rounded-control px-3 text-sm font-medium transition-colors duration-150 ease-calm lg:sidebar-collapsed:justify-center lg:sidebar-collapsed:px-0';
@endphp

@if ($soon)
    <span class="{{ $base }} cursor-not-allowed text-ink-subtle" aria-disabled="true" title="{{ $label }} (coming soon)">
        <x-icon :name="$icon" class="size-[18px]" />
        <span class="flex-1 truncate lg:sidebar-collapsed:sr-only">{{ $label }}</span>
        <span class="rounded-full border border-line px-1.5 text-[11px] font-medium leading-4 text-ink-subtle lg:sidebar-collapsed:hidden">Soon</span>
        <span class="sr-only">, coming soon</span>
    </span>
@else
    <a href="{{ $href }}" title="{{ $label }}"
       @if ($active) aria-current="page" @endif
       @class([
           $base,
           'bg-accent-soft text-ink' => $active,
           'text-ink-muted hover:bg-surface-muted hover:text-ink' => ! $active,
       ])>
        <x-icon :name="$icon" @class(['size-[18px]', 'text-accent-text' => $active]) />
        <span class="flex-1 truncate lg:sidebar-collapsed:sr-only">{{ $label }}</span>
    </a>
@endif
