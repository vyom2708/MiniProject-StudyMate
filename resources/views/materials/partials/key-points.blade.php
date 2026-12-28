{{-- Material page, Key points and terms tab (part of the summary artifact). --}}
@if (! $aiReady)
    @include('materials.partials.ai-unavailable')
@elseif ($summaryGen?->isInProgress())
    @include('materials.partials.ai-progress', ['what' => 'key points and terms'])
@elseif ($summary)
    <div class="space-y-4">
        @include('materials.partials.ai-notices', ['generation' => $summaryGen, 'what' => 'key points and terms'])

        <div class="grid gap-6 lg:grid-cols-2">
            <x-card :padding="false" as="section" aria-labelledby="points-title">
                <div class="border-b border-line px-5 py-4 sm:px-6">
                    <h2 id="points-title" class="font-serif text-xl font-medium text-ink">Key points</h2>
                </div>
                <ol class="space-y-3 px-5 py-5 sm:px-6">
                    @foreach ($summary->key_points as $point)
                        <li class="flex gap-3 text-[15px] leading-7 text-ink">
                            <span class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full bg-accent-soft text-xs font-medium tabular-nums text-accent-text" aria-hidden="true">{{ $loop->iteration }}</span>
                            <span>{{ $point }}</span>
                        </li>
                    @endforeach
                </ol>
            </x-card>

            <x-card :padding="false" as="section" aria-labelledby="terms-title">
                <div class="border-b border-line px-5 py-4 sm:px-6">
                    <h2 id="terms-title" class="font-serif text-xl font-medium text-ink">Key terms</h2>
                </div>
                @if (count($summary->key_terms ?? []) > 0)
                    <dl class="divide-y divide-line px-5 sm:px-6">
                        @foreach ($summary->key_terms as $term)
                            <div class="py-3.5">
                                <dt class="font-medium text-ink">{{ $term['term'] }}</dt>
                                <dd class="mt-1 text-sm leading-6 text-ink-muted">{{ $term['definition'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @else
                    <p class="px-5 py-5 text-sm text-ink-muted sm:px-6">The AI found no terms that this material defines.</p>
                @endif
            </x-card>
        </div>

        <x-card :padding="false">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-1 sm:px-6">
                <x-ai-disclaimer class="flex-1" report-type="summary" :report-id="$summary->id" report-label="these key points and terms" />
                <x-button variant="ghost" size="sm" icon="refresh-cw" x-data x-on:click="$dispatch('open-modal', 'regenerate-summary')">Regenerate</x-button>
            </div>
        </x-card>
    </div>
@else
    @include('materials.partials.ai-empty', [
        'action' => route('materials.summary.generate', $material),
        'icon' => 'list-checks',
        'title' => 'No key points yet',
        'description' => 'Key points and key terms are generated together with the summary.',
        'button' => 'Generate summary',
        'calls' => $summaryCalls,
        'generation' => $summaryGen,
    ])
@endif
