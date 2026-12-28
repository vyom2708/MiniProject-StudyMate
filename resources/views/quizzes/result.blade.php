@php
    $attempt = $result->attempt;
    $quiz = $attempt->quiz;
    $material = $quiz->material;
    $filters = [
        'all' => ['All', $attempt->total],
        'incorrect' => ['Incorrect', $result->counts['incorrect']],
        'skipped' => ['Skipped', $result->counts['skipped']],
    ];
@endphp

<x-layout.app title="Quiz result">
    <x-page-header title="Quiz result" :description="$quiz->title" :back="route('quizzes.index', ['tab' => 'history'])" back-label="Attempt history">
        <x-slot:actions>
            @if ($material)
                <x-button variant="secondary" icon="file-text" :href="route('materials.show', [$material, 'tab' => 'quiz'])">Back to material</x-button>
            @endif
            <x-button icon="rotate-ccw" :href="route('quizzes.show', $quiz)">Retake quiz</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="mt-8 grid items-start gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
        <x-card as="section" aria-labelledby="score-title">
            <h2 id="score-title" class="text-sm font-medium text-ink-muted">Your score</h2>
            <p class="mt-3 font-serif text-6xl font-medium leading-none tracking-tight text-ink tabular-nums">{{ $attempt->score }} / {{ $attempt->total }}</p>
            <p class="mt-3 text-lg tabular-nums text-ink">{{ round($attempt->percentage) }}% correct</p>
            <dl class="mt-5 space-y-2 border-t border-line pt-4 text-sm">
                @foreach (array_filter([
                    'Correct' => $result->counts['correct'],
                    'Incorrect' => $result->counts['incorrect'],
                    'Skipped' => $result->counts['skipped'],
                    'Time taken' => $attempt->durationLabel(),
                    'Submitted' => $attempt->submitted_at->format('j M Y, H:i'),
                ], fn ($value) => $value !== null) as $label => $value)
                    <div class="flex justify-between gap-4">
                        <dt class="text-ink-muted">{{ $label }}</dt>
                        <dd class="tabular-nums text-ink">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-card>

        <x-card as="section" aria-labelledby="topics-title">
            <h2 id="topics-title" class="font-serif text-xl font-medium text-ink">By topic</h2>
            <ul class="mt-4 space-y-4">
                @foreach ($result->topics as $row)
                    <li>
                        <div class="flex items-baseline justify-between gap-4 text-sm">
                            <span class="min-w-0 break-words font-medium text-ink">{{ $row['topic']?->name ?? 'No topic' }}</span>
                            <span class="shrink-0 tabular-nums text-ink-muted">{{ $row['correct'] }} of {{ $row['total'] }} · {{ round($row['percentage']) }}%</span>
                        </div>
                        <x-progress-bar :value="$row['percentage']" class="mt-2" />
                    </li>
                @endforeach
            </ul>
        </x-card>
    </div>

    <section class="mt-10" x-data="{ filter: 'all' }" aria-labelledby="review-heading">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <h2 id="review-heading" class="font-serif text-2xl font-medium text-ink">Question review</h2>
            <div class="flex gap-2" role="group" aria-label="Show questions">
                @foreach ($filters as $key => [$label, $count])
                    <button type="button" x-on:click="filter = @js($key)" x-bind:aria-pressed="(filter === @js($key)).toString()"
                            class="inline-flex h-9 items-center gap-1.5 rounded-control border px-3 text-sm font-medium transition-colors duration-150 ease-calm pointer-coarse:h-11"
                            x-bind:class="filter === @js($key) ? 'border-accent bg-accent-soft text-ink' : 'border-line-strong bg-surface text-ink-muted hover:bg-surface-muted hover:text-ink'">
                        {{ $label }} <span class="tabular-nums">{{ $count }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        <ol class="mt-5 space-y-4">
            @foreach ($result->answers as $answer)
                @php
                    $question = $answer->question;
                    $status = $answer->status();
                @endphp
                <li x-show="filter === 'all' || filter === @js($status->value)">
                    <x-card as="article">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="mr-1 text-sm tabular-nums text-ink-muted">Question {{ $loop->iteration }}</span>
                            <x-badge :tone="$status->tone()"><x-icon :name="$status->icon()" class="size-3.5" />{{ $status->label() }}</x-badge>
                            @if ($question->topic)
                                <x-badge tone="accent" class="max-w-full overflow-hidden">{{ $question->topic->name }}</x-badge>
                            @endif
                            <x-badge>{{ $question->difficulty->label() }}</x-badge>
                        </div>
                        <h3 class="mt-3 whitespace-pre-line break-words font-medium text-ink">{{ $question->text }}</h3>

                        <ul class="mt-4 space-y-2">
                            @foreach ($question->options as $i => $option)
                                @php
                                    $isRight = $i === $question->correct_index;
                                    $isChosen = $i === $answer->selected_index;
                                @endphp
                                <li @class([
                                    'flex flex-wrap items-start gap-x-3 gap-y-1 rounded-control border px-4 py-2.5 text-sm',
                                    'border-success bg-success-soft text-ink' => $isRight,
                                    'border-error bg-error-soft text-ink' => $isChosen && ! $isRight,
                                    'border-line text-ink-muted' => ! $isRight && ! $isChosen,
                                ])>
                                    <span class="min-w-0 flex-1 basis-40 break-words">{{ $option }}</span>
                                    @if ($isRight || $isChosen)
                                        <span @class(['inline-flex shrink-0 items-center gap-1.5 text-xs font-medium leading-5', 'text-success' => $isRight, 'text-error' => ! $isRight])>
                                            <x-icon :name="$isRight ? 'circle-check' : 'circle-x'" class="size-4" />
                                            {{ $isRight ? ($isChosen ? 'Your answer, correct' : 'Correct answer') : 'Your answer' }}
                                        </span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>

                        @if ($question->explanation)
                            <div class="mt-4 rounded-control bg-surface-sunken px-4 py-3 text-sm text-ink">
                                <p class="font-medium">Explanation</p>
                                <p class="mt-0.5 whitespace-pre-line break-words">{{ $question->explanation }}</p>
                            </div>
                        @endif
                        <div class="mt-3 flex justify-end">
                            <x-ai-report-button type="question" :id="$question->id" :label="'question '.$loop->iteration" />
                        </div>
                    </x-card>
                </li>
            @endforeach
        </ol>

        @foreach (['incorrect' => 'No incorrect answers in this attempt.', 'skipped' => 'You did not skip any questions.'] as $key => $text)
            @if ($result->counts[$key] === 0)
                <p x-show="filter === @js($key)" x-cloak class="mt-5 rounded-card border border-line bg-surface px-5 py-8 text-center text-sm text-ink-muted">{{ $text }}</p>
            @endif
        @endforeach

        <x-ai-disclaimer class="mt-6" />
    </section>

    <x-report-ai-modal />
</x-layout.app>
