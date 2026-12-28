{{--
    Accessible dialog (focus trapped, Esc / backdrop close, scroll locked).
    docs/DESIGN.md#modals
    Open:  x-on:click="$dispatch('open-modal', 'delete-material')"
    Close: x-on:click="$dispatch('close-modal', 'delete-material')"
--}}
@props([
    'name',
    'title',
    'description' => null,
    'show' => false,
])

<div
    x-data="{ open: @js((bool) $show) }"
    x-on:open-modal.window="if ($event.detail === @js($name)) open = true"
    x-on:close-modal.window="if ($event.detail === @js($name)) open = false"
    x-on:keydown.escape.window="open = false"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center"
    role="dialog"
    aria-modal="true"
    aria-labelledby="modal-{{ $name }}-title"
    @if ($description) aria-describedby="modal-{{ $name }}-description" @endif
>
    <div x-show="open" x-on:click="open = false" class="fixed inset-0 bg-overlay"
         x-transition:enter="transition-opacity duration-200 ease-calm" x-transition:enter-start="opacity-0"
         x-transition:leave="transition-opacity duration-150 ease-calm" x-transition:leave-end="opacity-0"></div>

    <div x-show="open" x-trap.inert.noscroll="open"
         x-transition:enter="transition duration-200 ease-calm" x-transition:enter-start="translate-y-2 opacity-0"
         x-transition:leave="transition duration-150 ease-calm" x-transition:leave-end="translate-y-2 opacity-0"
         {{ $attributes->class(['relative w-full max-w-md rounded-card border border-line bg-surface p-6 shadow-popover']) }}>
        <div class="flex items-start justify-between gap-4">
            <h2 id="modal-{{ $name }}-title" class="font-serif text-xl font-medium text-ink">{{ $title }}</h2>
            <x-button variant="ghost" size="sm" square icon="x" class="-mr-2 -mt-1" x-on:click="open = false">
                <span class="sr-only">Close</span>
            </x-button>
        </div>
        @if ($description)
            <p id="modal-{{ $name }}-description" class="mt-2 text-sm text-ink-muted">{{ $description }}</p>
        @endif
        <div class="mt-5">
            {{ $slot }}
        </div>
    </div>
</div>
