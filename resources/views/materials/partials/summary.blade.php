{{-- Material page, Summary tab. --}}
@if (! $aiReady)
    @include('materials.partials.ai-unavailable')
@elseif ($summaryGen?->isInProgress())
    @include('materials.partials.ai-progress', ['what' => 'the summary'])
@elseif ($summary)
    <div class="space-y-4">
        @include('materials.partials.ai-notices', ['generation' => $summaryGen, 'what' => 'summary'])

        <x-card :padding="false" as="article" aria-labelledby="summary-title">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line px-5 py-4 sm:px-6">
                <div>
                    <h2 id="summary-title" class="font-serif text-xl font-medium text-ink">Summary</h2>
                    <p class="mt-0.5 text-xs text-ink-muted">
                        Generated {{ $summary->updated_at->diffForHumans() }}@if ($summary->model) · {{ $summary->model }}@endif
                    </p>
                </div>
                <x-button variant="secondary" size="sm" icon="refresh-cw" x-data x-on:click="$dispatch('open-modal', 'regenerate-summary')">Regenerate</x-button>
            </div>

            <div class="space-y-4 px-5 py-5 font-serif text-[17px] leading-8 text-ink sm:px-6">
                @foreach ($summary->paragraphs() as $paragraph)
                    <p>{{ $paragraph }}</p>
                @endforeach
            </div>

            @if ($topics->isNotEmpty())
                <div class="border-t border-line px-5 py-4 sm:px-6">
                    <h3 class="text-sm font-medium text-ink">Topics</h3>
                    <ul class="mt-2 flex flex-wrap gap-2">
                        @foreach ($topics as $topic)
                            <li><x-badge tone="accent">{{ $topic->name }}</x-badge></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <x-ai-disclaimer class="border-t border-line px-5 py-2 sm:px-6" report-type="summary" :report-id="$summary->id" report-label="this summary" />
        </x-card>

        <p class="text-sm text-ink-muted">
            Key points and terms are on the <a href="{{ route('materials.show', [$material, 'tab' => 'key-points']) }}" class="font-medium text-accent-text hover:underline">Key points and terms</a> tab.
        </p>
    </div>
@else
    @include('materials.partials.ai-empty', [
        'action' => route('materials.summary.generate', $material),
        'icon' => 'notebook-text',
        'title' => 'No summary yet',
        'description' => 'Get a short summary, the key points and the key terms of this material, based only on its text.',
        'button' => 'Generate summary',
        'calls' => $summaryCalls,
        'generation' => $summaryGen,
    ])
@endif
