{{-- Material page, Flashcards tab: study mode (flip cards) + list of all cards. --}}
@if (! $aiReady)
    @include('materials.partials.ai-unavailable')
@elseif ($cardsGen?->isInProgress())
    @include('materials.partials.ai-progress', ['what' => 'flashcards'])
@elseif ($flashcards->isNotEmpty())
    @php
        $deck = $flashcards->map(fn ($card) => [
            'id' => $card->id,
            'front' => $card->front,
            'back' => $card->back,
            'topic' => $card->topic?->name,
        ])->values();
        $requested = $cardsGen?->requestedCount();
    @endphp

    <div class="space-y-4">
        @include('materials.partials.ai-notices', ['generation' => $cardsGen, 'what' => 'flashcards'])

        @if ($requested !== null && $requested > $flashcards->count())
            <x-callout tone="info" title="Fewer cards than requested">
                You asked for {{ $requested }} cards; the AI made {{ $flashcards->count() }} because the material doesn't cover more distinct facts.
            </x-callout>
        @endif

        <section x-data="flashcardDeck(@js($deck))" x-on:keydown.window="onKey($event)" aria-labelledby="deck-title"
                 class="rounded-card border border-line bg-surface">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4 sm:px-6">
                <div>
                    <h2 id="deck-title" class="font-serif text-xl font-medium text-ink">Study mode</h2>
                    <p class="mt-0.5 text-xs text-ink-muted">
                        {{ $flashcards->count() }} cards · generated {{ $cardsGen?->generated_at?->diffForHumans() ?? $flashcards->first()->created_at->diffForHumans() }}@if ($cardsGen?->model) · {{ $cardsGen->model }}@endif
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <x-button variant="secondary" size="sm" icon="shuffle" x-on:click="toggleShuffle()" x-bind:aria-pressed="shuffled.toString()">
                        <span x-text="shuffled ? 'Shuffled' : 'Shuffle'">Shuffle</span>
                    </x-button>
                    <x-button variant="secondary" size="sm" icon="refresh-cw" x-on:click="$dispatch('open-modal', 'regenerate-flashcards')">Regenerate</x-button>
                </div>
            </div>

            <div class="px-5 py-5 sm:px-6">
                {{-- Progress "7 / 20" --}}
                <div class="flex items-center gap-3">
                    <span class="shrink-0 text-sm font-medium tabular-nums text-ink" x-text="`${index + 1} / ${cards.length}`">1 / {{ $flashcards->count() }}</span>
                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-surface-muted" role="progressbar"
                         aria-label="Progress through the deck" aria-valuemin="1" x-bind:aria-valuemax="cards.length" x-bind:aria-valuenow="index + 1">
                        <div class="h-full rounded-full bg-accent transition-[width] duration-200 ease-calm" x-bind:style="`width: ${((index + 1) / cards.length) * 100}%`"></div>
                    </div>
                </div>

                {{-- The card: click or Space flips it. --}}
                <div class="mt-5 perspective-distant">
                    <button type="button" x-on:click="flip()"
                            class="relative block h-72 w-full rounded-card text-left transform-3d transition-transform duration-300 ease-calm motion-reduce:transition-none sm:h-80"
                            x-bind:class="flipped && 'rotate-y-180'"
                            x-bind:aria-label="flipped ? 'Answer shown. Activate to show the question.' : 'Question shown. Activate to show the answer.'">
                        <span class="absolute inset-0 flex flex-col rounded-card border border-line-strong bg-surface p-6 backface-hidden sm:p-8" x-bind:aria-hidden="flipped.toString()">
                            <span class="flex items-center justify-between gap-3 text-xs font-medium text-ink-muted">
                                <span>Question</span>
                                <span x-show="current.topic" x-text="current.topic" class="truncate rounded-full bg-accent-soft px-2 py-0.5 text-accent-text"></span>
                            </span>
                            <span class="flex flex-1 items-center justify-center overflow-y-auto py-4 text-center font-serif text-xl leading-8 text-ink sm:text-2xl sm:leading-9" x-text="current.front"></span>
                            <span class="text-center text-xs text-ink-muted">Click or press Space to flip</span>
                        </span>
                        <span class="absolute inset-0 flex rotate-y-180 flex-col rounded-card border border-accent bg-surface-muted p-6 backface-hidden sm:p-8" x-bind:aria-hidden="(!flipped).toString()">
                            <span class="text-xs font-medium text-accent-text">Answer</span>
                            <span class="flex flex-1 items-center justify-center overflow-y-auto py-4 text-center text-lg leading-8 text-ink" x-text="current.back"></span>
                            <span class="text-center text-xs text-ink-muted">Press → for the next card</span>
                        </span>
                    </button>
                </div>

                {{-- Screen readers: announce the visible side. --}}
                <p class="sr-only" aria-live="polite" x-text="announcement"></p>

                <div class="mt-5 flex items-center justify-between gap-3">
                    <x-button variant="secondary" icon="chevron-left" x-on:click="prev()" x-bind:disabled="index === 0">Previous</x-button>
                    <div class="max-sm:hidden"><x-button variant="ghost" icon="repeat" x-on:click="flip()">Flip</x-button></div>
                    <x-button variant="secondary" icon-right="chevron-right" x-on:click="next()" x-bind:disabled="index === cards.length - 1">Next</x-button>
                </div>
                <p class="mt-3 hidden text-center text-xs text-ink-muted pointer-fine:block">
                    Keyboard: <kbd class="rounded border border-line px-1">Space</kbd> flip · <kbd class="rounded border border-line px-1">←</kbd> <kbd class="rounded border border-line px-1">→</kbd> previous / next
                </p>
            </div>

            <x-ai-disclaimer class="border-t border-line px-5 py-2 sm:px-6" report-type="flashcard" report-id-expr="current.id" report-label="this flashcard" />
        </section>

        <details class="group rounded-card border border-line bg-surface">
            <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-5 py-3 text-sm font-medium text-ink sm:px-6 [&::-webkit-details-marker]:hidden">
                Show all {{ $flashcards->count() }} cards
                <x-icon name="chevron-down" class="size-4 text-ink-muted transition-transform duration-150 group-open:rotate-180" />
            </summary>
            <ol class="divide-y divide-line border-t border-line">
                @foreach ($flashcards as $card)
                    <li class="grid gap-1 px-5 py-3.5 sm:grid-cols-2 sm:gap-6 sm:px-6">
                        <p class="text-sm font-medium text-ink"><span class="mr-1 tabular-nums text-ink-muted">{{ $loop->iteration }}.</span>{{ $card->front }}</p>
                        <p class="text-sm text-ink-muted">{{ $card->back }}@if ($card->topic) <span class="ml-1 text-xs">({{ $card->topic->name }})</span>@endif</p>
                    </li>
                @endforeach
            </ol>
        </details>
    </div>
@else
    @include('materials.partials.ai-empty', [
        'action' => route('materials.flashcards.generate', $material),
        'icon' => 'square-stack',
        'title' => 'No flashcards yet',
        'description' => 'Turn this material into question-and-answer cards for active recall, each tagged with a topic.',
        'button' => 'Generate flashcards',
        'calls' => $cardCalls,
        'generation' => $cardsGen,
        'countSelect' => true,
    ])
@endif
