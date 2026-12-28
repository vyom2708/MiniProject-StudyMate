<x-layout.app title="Quizzes">
    <x-page-header title="Quizzes" description="Every quiz you have generated, and how you did.">
        <x-slot:actions>
            <x-button variant="secondary" :href="route('materials.index')" icon="file-text">Materials</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-tabs class="mt-8" label="Quiz sections" :active="$tab" :tabs="[
        ['key' => 'quizzes', 'label' => 'All quizzes', 'icon' => 'list-checks', 'href' => route('quizzes.index')],
        ['key' => 'history', 'label' => 'Attempt history', 'icon' => 'history', 'href' => route('quizzes.index', ['tab' => 'history'])],
    ]" />

    <div class="mt-6">
        @if ($tab === 'quizzes')
            @php($running = $quizzes->getCollection()->filter(fn ($q) => $q->isInProgress()))
            @if ($running->isNotEmpty())
                <div x-data="aiStatusPoller(@js(route('quizzes.statuses', ['ids' => $running->pluck('id')->all()])), @js($running->mapWithKeys(fn ($q) => [$q->id => $q->currentStatus()->value])->all()))"></div>
            @endif

            @if ($quizzes->isEmpty())
                <x-card :padding="false">
                    <x-empty-state icon="list-checks" title="No quizzes yet">
                        Open a material that is ready, choose the Quiz tab and generate your first quiz.
                        <x-slot:action><x-button :href="route('materials.index')" icon="file-text">Go to materials</x-button></x-slot:action>
                    </x-empty-state>
                </x-card>
            @else
                {{-- Desktop: table --}}
                <x-card :padding="false" class="hidden overflow-hidden md:block">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-line bg-surface-muted/60 text-xs font-medium uppercase tracking-wider text-ink-muted">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Quiz</th>
                                <th scope="col" class="px-5 py-3 font-medium">Difficulty</th>
                                <th scope="col" class="px-5 py-3 text-right font-medium">Questions</th>
                                <th scope="col" class="px-5 py-3 text-right font-medium">Best score</th>
                                <th scope="col" class="px-5 py-3 text-right font-medium">Attempts</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($quizzes as $quiz)
                                @php($quizStatus = $quiz->currentStatus())
                                <tr class="relative transition-colors duration-150 hover:bg-surface-muted">
                                    <td class="w-1/2 max-w-0 px-5 py-3.5">
                                        <a href="{{ route('quizzes.show', $quiz) }}" class="block truncate font-medium text-ink after:absolute after:inset-0">{{ $quiz->title }}</a>
                                        <span class="block truncate text-xs text-ink-muted">
                                            {{ $quiz->material?->title ?? 'Material deleted' }} · {{ $quiz->created_at->format('j M Y') }}
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-ink-muted">{{ $quiz->difficulty->label() }}</td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-right tabular-nums text-ink-muted">{{ $quiz->question_count ?: '–' }}</td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-right tabular-nums">
                                        @if ($quizStatus->value !== 'ready')
                                            <x-badge :tone="$quizStatus->tone()" :pulse="$quizStatus->isInProgress()">{{ $quizStatus->label() }}</x-badge>
                                        @elseif ($quiz->attempts_count > 0)
                                            <span class="font-medium text-ink">{{ $quiz->best_score }} / {{ $quiz->question_count }}</span>
                                            <span class="text-ink-muted">({{ round($quiz->best_percentage) }}%)</span>
                                        @else
                                            <span class="text-ink-muted">Not taken yet</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-right tabular-nums text-ink-muted">{{ $quiz->attempts_count }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-card>

                {{-- Mobile: stacked cards --}}
                <ul class="space-y-3 md:hidden">
                    @foreach ($quizzes as $quiz)
                        <li class="rounded-card border border-line bg-surface">@include('quizzes.partials.row', ['showMaterial' => true])</li>
                    @endforeach
                </ul>

                <div class="mt-6">{{ $quizzes->links() }}</div>
            @endif
        @elseif ($attempts->isEmpty())
            <x-card :padding="false">
                <x-empty-state icon="history" title="No attempts yet">
                    Take a quiz and every result is kept here, so you can see how you improve.
                    <x-slot:action><x-button :href="route('quizzes.index')" icon="list-checks">See your quizzes</x-button></x-slot:action>
                </x-empty-state>
            </x-card>
        @else
            <x-card :padding="false" class="overflow-hidden">
                <ul class="divide-y divide-line">
                    @foreach ($attempts as $attempt)
                        <li>@include('quizzes.partials.attempt-row')</li>
                    @endforeach
                </ul>
            </x-card>
            <div class="mt-6">{{ $attempts->links() }}</div>
        @endif
    </div>
</x-layout.app>
