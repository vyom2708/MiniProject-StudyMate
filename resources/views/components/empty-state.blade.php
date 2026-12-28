{{--
    Icon + title + one sentence + one action. docs/DESIGN.md#empty-states
    <x-empty-state icon="inbox" title="No materials yet">
        Upload a PDF or paste notes to get started.
        <x-slot:action><x-button href="...">Add material</x-button></x-slot:action>
    </x-empty-state>
--}}
@props(['icon' => 'inbox', 'title'])

<div {{ $attributes->class(['flex flex-col items-center px-6 py-14 text-center']) }}>
    <div class="grid size-12 place-items-center rounded-card bg-accent-soft text-accent-text">
        <x-icon :name="$icon" class="size-6" />
    </div>
    <h2 class="mt-4 font-serif text-xl font-medium text-ink">{{ $title }}</h2>
    @if (trim($slot) !== '')
        <p class="mt-1.5 max-w-sm text-sm text-ink-muted">{{ $slot }}</p>
    @endif
    @isset($action)
        <div class="mt-6">{{ $action }}</div>
    @endisset
</div>
