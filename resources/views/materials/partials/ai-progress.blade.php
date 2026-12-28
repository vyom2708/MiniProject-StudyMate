{{-- A generation is pending/generating: skeleton; the page polls and reloads when done. --}}
<x-card role="status" aria-live="polite">
    <div class="flex items-center gap-2 text-sm font-medium text-ink">
        <x-icon name="loader-circle" class="size-4 animate-spin text-accent-text motion-reduce:animate-none" />
        Generating {{ $what }}...
    </div>
    <p class="mt-1 text-sm text-ink-muted">This usually takes 10 to 60 seconds. The page updates by itself.</p>
    <div class="mt-5 space-y-3" aria-hidden="true">
        <x-skeleton class="h-4 w-11/12" />
        <x-skeleton class="h-4 w-full" />
        <x-skeleton class="h-4 w-4/5" />
        <x-skeleton class="h-4 w-9/12" />
    </div>
</x-card>
