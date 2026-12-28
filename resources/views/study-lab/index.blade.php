@php
    $totalCards = $flashcard_sets->sum(fn ($g) => $g->material->flashcards_count);
    $isEmpty = $summaries->isEmpty() && $flashcard_sets->isEmpty();
@endphp

<x-layout.app title="Study Lab">
    <x-page-header title="Study Lab" description="Everything the AI has prepared from your materials: summaries and flashcard sets.">
        <x-slot:actions>
            <x-button variant="secondary" :href="route('materials.index')" icon="file-text">Materials</x-button>
        </x-slot:actions>
    </x-page-header>

    <section class="mt-8 grid grid-cols-2 gap-4 lg:grid-cols-4" aria-label="Overview">
        <x-stat-card label="Summaries" icon="notebook-text" :value="$summaries->count()" hint="With key points and terms" />
        <x-stat-card label="Flashcard sets" icon="square-stack" :value="$flashcard_sets->count()" hint="One set per material" />
        <x-stat-card label="Flashcards" icon="layers" :value="$totalCards" hint="Cards to study" />
        <x-stat-card label="AI requests left" icon="sparkles" :value="$quota['remaining_today']" :hint="'Of '.$quota['daily_limit'].' today, resets at midnight'" />
    </section>

    @if ($in_progress > 0)
        <x-callout tone="info" icon="loader-circle" title="Generating" class="mt-6">
            {{ $in_progress }} {{ Str::plural('generation', $in_progress) }} still running. Open the material to follow it.
        </x-callout>
    @endif

    @if ($isEmpty)
        <x-card :padding="false" class="mt-6">
            <x-empty-state icon="flask-conical" title="Nothing generated yet">
                Open a material that is ready and choose Summary or Flashcards to let the AI prepare it for studying.
                <x-slot:action>
                    <x-button :href="route('materials.index')" icon="file-text">Go to materials</x-button>
                </x-slot:action>
            </x-empty-state>
        </x-card>
    @else
        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <x-card :padding="false" as="section" aria-labelledby="lab-summaries">
                <div class="border-b border-line px-5 py-4 sm:px-6">
                    <h2 id="lab-summaries" class="font-serif text-xl font-medium text-ink">Summaries</h2>
                </div>
                @forelse ($summaries as $generation)
                    <a href="{{ route('materials.show', [$generation->material, 'tab' => 'summary']) }}"
                       class="flex items-center gap-4 border-b border-line px-5 py-3.5 transition-colors duration-150 last:border-b-0 hover:bg-surface-muted sm:px-6">
                        <span class="grid size-9 shrink-0 place-items-center rounded-control bg-accent-soft text-accent-text">
                            <x-icon name="notebook-text" class="size-[18px]" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium text-ink">{{ $generation->material->title }}</span>
                            <span class="block truncate text-sm text-ink-muted">{{ $generation->material->subject }} · {{ $generation->generated_at->diffForHumans() }}</span>
                        </span>
                        <x-icon name="chevron-right" class="size-4 shrink-0 text-ink-muted" />
                    </a>
                @empty
                    <p class="px-5 py-6 text-sm text-ink-muted sm:px-6">No summaries yet.</p>
                @endforelse
            </x-card>

            <x-card :padding="false" as="section" aria-labelledby="lab-flashcards">
                <div class="border-b border-line px-5 py-4 sm:px-6">
                    <h2 id="lab-flashcards" class="font-serif text-xl font-medium text-ink">Flashcard sets</h2>
                </div>
                @forelse ($flashcard_sets as $generation)
                    <a href="{{ route('materials.show', [$generation->material, 'tab' => 'flashcards']) }}"
                       class="flex items-center gap-4 border-b border-line px-5 py-3.5 transition-colors duration-150 last:border-b-0 hover:bg-surface-muted sm:px-6">
                        <span class="grid size-9 shrink-0 place-items-center rounded-control bg-accent-soft text-accent-text">
                            <x-icon name="square-stack" class="size-[18px]" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium text-ink">{{ $generation->material->title }}</span>
                            <span class="block truncate text-sm text-ink-muted">{{ $generation->material->subject }} · {{ $generation->generated_at->diffForHumans() }}</span>
                        </span>
                        <x-badge>{{ $generation->material->flashcards_count }} {{ Str::plural('card', $generation->material->flashcards_count) }}</x-badge>
                    </a>
                @empty
                    <p class="px-5 py-6 text-sm text-ink-muted sm:px-6">No flashcard sets yet.</p>
                @endforelse
            </x-card>
        </div>
    @endif
</x-layout.app>
