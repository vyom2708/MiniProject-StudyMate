{{--
    Short label shown on hover and on keyboard focus. docs/DESIGN.md#tooltips
    <x-tooltip text="Collapse sidebar" side="bottom-end"><x-button ...><span class="sr-only">Collapse sidebar</span></x-button></x-tooltip>
    The wrapped control must carry its own accessible name: the tooltip is visual only.
    To hide/show a tooltip responsively, put the display classes on a wrapper element (the root is inline-flex).
--}}
@props([
    'text',
    'side' => 'bottom', // bottom | bottom-end | right
])

<span {{ $attributes->class(['group/tooltip relative inline-flex']) }}>
    {{ $slot }}
    <span aria-hidden="true" @class([
        'pointer-events-none absolute z-50 whitespace-nowrap rounded-control border border-line bg-surface px-2.5 py-1.5 text-xs font-medium text-ink shadow-popover',
        'opacity-0 transition-opacity duration-150 ease-calm',
        'group-hover/tooltip:opacity-100 group-hover/tooltip:delay-300 group-has-[:focus-visible]/tooltip:opacity-100',
        'pointer-coarse:hidden',
        'left-1/2 top-full mt-2 -translate-x-1/2' => $side === 'bottom',
        'right-0 top-full mt-2' => $side === 'bottom-end',
        'left-full top-1/2 ml-3 -translate-y-1/2' => $side === 'right',
    ])>{{ $text }}</span>
</span>
