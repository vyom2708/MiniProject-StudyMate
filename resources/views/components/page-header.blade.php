{{--
    Page title block. docs/DESIGN.md#page-header
    <x-page-header title="Materials" description="...">
        <x-slot:actions>...</x-slot:actions>
    </x-page-header>
--}}
@props(['title', 'description' => null, 'eyebrow' => null, 'back' => null, 'backLabel' => 'Back'])

<div {{ $attributes->class(['flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between']) }}>
    <div class="min-w-0">
        @if ($back)
            <a href="{{ $back }}" class="-ml-1 mb-3 inline-flex min-h-11 items-center gap-1.5 rounded-control px-1 text-sm text-ink-muted transition-colors duration-150 hover:text-ink sm:min-h-0">
                <x-icon name="arrow-left" class="size-4" />{{ $backLabel }}
            </a>
        @endif
        @if ($eyebrow)
            <p class="text-xs font-semibold uppercase tracking-wider text-accent-text">{{ $eyebrow }}</p>
        @endif
        <h1 class="break-words font-serif text-3xl font-medium tracking-tight text-ink sm:text-[2rem]">{{ $title }}</h1>
        @if ($description)
            <p class="mt-1.5 max-w-2xl text-ink-muted">{{ $description }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
