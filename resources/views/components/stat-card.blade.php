{{--
    Dashboard number. docs/DESIGN.md#stat-cards
    Every card has the same structure: label (+ icon), big serif number, one line of helper text.
    <x-stat-card label="Materials" icon="file-text" :value="12" hint="Total uploaded" />
--}}
@props(['label', 'value', 'hint', 'icon' => null])

<x-card {{ $attributes->class(['flex h-full flex-col']) }}>
    <div class="flex items-center justify-between gap-3">
        <p class="truncate text-sm font-medium text-ink-muted">{{ $label }}</p>
        @if ($icon)
            <x-icon :name="$icon" class="size-4 shrink-0 text-ink-subtle" />
        @endif
    </div>
    <p class="mt-3 font-serif text-4xl font-medium leading-none tracking-tight text-ink tabular-nums">{{ $value }}</p>
    <p class="mt-auto truncate pt-2.5 text-xs text-ink-muted" title="{{ $hint }}">{{ $hint }}</p>
</x-card>
