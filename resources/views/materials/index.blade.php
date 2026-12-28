@php
    $hasFilters = filled($filters['search']) || filled($filters['subject']) || filled($filters['status']);
    $pendingIds = $materials->getCollection()->filter(fn ($m) => $m->status->isPending())->pluck('id')->values();
    $formatSize = fn (?int $bytes) => $bytes === null ? null : ($bytes < 1048576 ? max(1, round($bytes / 1024)).' KB' : number_format($bytes / 1048576, 1).' MB');
@endphp

<x-layout.app title="Materials">
    <x-page-header title="Materials" description="Your PDFs, text files and notes, ready to turn into study aids.">
        <x-slot:actions>
            <x-button :href="route('materials.create')" icon="cloud-upload">Add material</x-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Filters (plain GET form: works without JS, URLs are shareable) --}}
    <form method="GET" action="{{ route('materials.index') }}" class="mt-8 grid gap-3 sm:grid-cols-[minmax(0,1fr)_11rem_10rem_auto]" role="search">
        <div class="relative">
            <label for="search" class="sr-only">Search materials</label>
            <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-ink-subtle" />
            <input id="search" name="search" type="search" value="{{ $filters['search'] }}" maxlength="100" placeholder="Search by title, subject or file name"
                   class="block h-11 w-full rounded-control border border-line-strong bg-surface pl-10 pr-3.5 text-[15px] text-ink placeholder:text-ink-subtle transition-[border-color,box-shadow] duration-150 hover:border-ink-subtle focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent/20 focus-visible:outline-none">
        </div>
        <x-select name="subject" label="Subject" hide-label placeholder="All subjects" :selected="$filters['subject']"
            :options="collect($subjects)->mapWithKeys(fn ($s) => [$s => $s])->all()" />
        <x-select name="status" label="Status" hide-label placeholder="Any status" :selected="$filters['status']"
            :options="collect($statuses)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" />
        <div class="flex gap-2">
            <x-button type="submit" variant="secondary" class="flex-1 sm:flex-none">Filter</x-button>
            @if ($hasFilters)
                <x-button variant="ghost" :href="route('materials.index')">Clear</x-button>
            @endif
        </div>
    </form>

    <div class="mt-6" @if ($pendingIds->isNotEmpty()) x-data="statusPoller(@js($pendingIds), @js(route('materials.statuses')))" @endif>
        @if ($materials->isEmpty())
            <x-card :padding="false">
                @if ($hasFilters)
                    <x-empty-state icon="search" title="No materials match your filters">
                        Try a different search term or clear the filters.
                        <x-slot:action><x-button variant="secondary" :href="route('materials.index')">Clear filters</x-button></x-slot:action>
                    </x-empty-state>
                @else
                    <x-empty-state icon="book-open" title="No materials yet">
                        Upload a PDF or text file, or paste your notes, to start building your library.
                        <x-slot:action><x-button :href="route('materials.create')" icon="cloud-upload">Add your first material</x-button></x-slot:action>
                    </x-empty-state>
                @endif
            </x-card>
        @else
            <p class="mb-3 text-sm text-ink-muted" aria-live="polite">
                {{ $materials->total() }} {{ Str::plural('material', $materials->total()) }}{{ $hasFilters ? ' found' : '' }}
            </p>

            {{-- Desktop: table --}}
            <x-card :padding="false" class="hidden overflow-hidden md:block">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-line bg-surface-muted/60 text-xs font-medium uppercase tracking-wider text-ink-muted">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">Title</th>
                            <th scope="col" class="px-5 py-3 font-medium">Subject</th>
                            <th scope="col" class="px-5 py-3 font-medium">Status</th>
                            <th scope="col" class="px-5 py-3 text-right font-medium">Words</th>
                            <th scope="col" class="px-5 py-3 font-medium">Added</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($materials as $material)
                            <tr class="group relative transition-colors duration-150 hover:bg-surface-muted">
                                <td class="max-w-0 px-5 py-3.5">
                                    <a href="{{ route('materials.show', $material) }}" class="block truncate font-medium text-ink after:absolute after:inset-0">
                                        {{ $material->title }}
                                    </a>
                                    <span class="block truncate text-xs text-ink-muted">
                                        {{ $material->source->label() }}@if ($material->page_count) · {{ $material->page_count }} {{ Str::plural('page', $material->page_count) }}@endif @if ($material->size && $material->source->hasFile()) · {{ $formatSize($material->size) }}@endif
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-ink-muted">{{ $material->subject }}</td>
                                <td class="whitespace-nowrap px-5 py-3.5">
                                    <x-badge :tone="$material->status->tone()" :pulse="$material->status->isPending()">{{ $material->status->label() }}</x-badge>
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-right tabular-nums text-ink-muted">{{ $material->word_count !== null ? number_format($material->word_count) : '–' }}</td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-ink-muted">
                                    <time datetime="{{ $material->created_at->toIso8601String() }}" title="{{ $material->created_at->format('j M Y, H:i') }}">{{ $material->created_at->format('j M Y') }}</time>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-card>

            {{-- Mobile: stacked cards --}}
            <ul class="space-y-3 md:hidden">
                @foreach ($materials as $material)
                    <li>
                        <a href="{{ route('materials.show', $material) }}" class="block rounded-card border border-line bg-surface p-4 transition-colors duration-150 active:bg-surface-muted">
                            <div class="flex items-start justify-between gap-3">
                                <p class="min-w-0 font-medium text-ink">{{ $material->title }}</p>
                                <x-badge :tone="$material->status->tone()" :pulse="$material->status->isPending()">{{ $material->status->label() }}</x-badge>
                            </div>
                            <p class="mt-1 text-sm text-ink-muted">
                                {{ $material->subject }} · {{ $material->source->label() }}@if ($material->word_count) · {{ number_format($material->word_count) }} words @endif
                            </p>
                            <p class="mt-1 text-xs text-ink-muted">Added {{ $material->created_at->format('j M Y') }}</p>
                        </a>
                    </li>
                @endforeach
            </ul>

            <div class="mt-6">{{ $materials->links() }}</div>
        @endif
    </div>
</x-layout.app>
