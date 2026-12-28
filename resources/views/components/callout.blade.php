{{-- Inline message block. docs/DESIGN.md#callouts --}}
@props(['tone' => 'info', 'icon' => null, 'title' => null])

@php
    $tones = [
        'info' => ['bg-info-soft text-info', 'info'],
        'success' => ['bg-success-soft text-success', 'circle-check'],
        'warning' => ['bg-warning-soft text-warning', 'triangle-alert'],
        'error' => ['bg-error-soft text-error', 'circle-alert'],
    ];
    [$classes, $defaultIcon] = $tones[$tone] ?? $tones['info'];
@endphp

<div {{ $attributes->class(['flex items-start gap-3 rounded-card px-4 py-3.5', $classes]) }}>
    <x-icon :name="$icon ?? $defaultIcon" class="mt-0.5 size-[18px]" />
    <div class="min-w-0 flex-1 text-sm">
        @if ($title)<p class="font-medium">{{ $title }}</p>@endif
        <div @class(['opacity-90', 'mt-0.5' => $title])>{{ $slot }}</div>
    </div>
</div>
