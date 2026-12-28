{{-- Small status label. docs/DESIGN.md#badges --}}
@props([
    'tone' => 'neutral', // neutral | accent | success | warning | error | info
    'dot' => false,
    'pulse' => false,    // animated dot for "in progress"
])

@php
    $tones = [
        'neutral' => 'bg-surface-muted text-ink-muted',
        'accent' => 'bg-accent-soft text-accent-text',
        'success' => 'bg-success-soft text-success',
        'warning' => 'bg-warning-soft text-warning',
        'error' => 'bg-error-soft text-error',
        'info' => 'bg-info-soft text-info',
    ];
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium leading-5', $tones[$tone] ?? $tones['neutral']]) }}>
    @if ($dot || $pulse)
        <span @class(['size-1.5 rounded-full bg-current', 'motion-safe:animate-pulse' => $pulse]) aria-hidden="true"></span>
    @endif
    {{ $slot }}
</span>
