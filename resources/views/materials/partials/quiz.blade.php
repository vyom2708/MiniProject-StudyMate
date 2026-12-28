{{-- Material page, Quiz tab: setup form + the quizzes made from this material. --}}
@php
    $running = $quizzes->filter(fn ($q) => $q->isInProgress());
    $tooFew = $quota['remaining_today'] < $cardCalls; // Same calls as flashcards: parts (+ topics once).
@endphp

<div class="space-y-6">
    @if (! $aiReady)
        @include('materials.partials.ai-unavailable')
    @elseif ($running->isNotEmpty())
        <div x-data="aiStatusPoller(@js(route('quizzes.statuses', ['ids' => $running->pluck('id')->all()])), @js($running->mapWithKeys(fn ($q) => [$q->id => $q->currentStatus()->value])->all()))">
            @include('materials.partials.ai-progress', ['what' => 'your quiz'])
        </div>
    @else
        @if ($errors->hasAny(['count', 'difficulty', 'topic_id']))
            <x-callout tone="error" title="Check the quiz settings">
                {{ $errors->first('count') ?: ($errors->first('difficulty') ?: $errors->first('topic_id')) }}
            </x-callout>
        @endif

        <form method="POST" action="{{ route('quizzes.generate', $material) }}" x-data="{ busy: false }" x-on:submit="busy = true">
            @csrf
            <x-card as="section" aria-labelledby="quiz-setup-title">
                <div x-show="!busy">
                    <h2 id="quiz-setup-title" class="font-serif text-xl font-medium text-ink">New quiz</h2>
                    <p class="mt-1 text-sm text-ink-muted">Multiple-choice questions written from this material, with an explanation for every answer.</p>

                    <div class="mt-5 grid gap-4 sm:grid-cols-3">
                        <x-select id="quiz-count" name="count" label="Questions"
                            :options="collect(range($quizLimits['min'], $quizLimits['max'], 5))->mapWithKeys(fn ($n) => [$n => $n.' questions'])->all()"
                            :selected="old('count', $quizLimits['default'])" />
                        <x-select id="quiz-difficulty" name="difficulty" label="Difficulty"
                            :options="\App\Enums\QuizDifficulty::options()" :selected="old('difficulty', 'mixed')" />
                        @if ($topics->isNotEmpty())
                            <x-select id="quiz-topic" name="topic_id" label="Topic" placeholder="All topics"
                                :options="$topics->pluck('name', 'id')->all()" :selected="old('topic_id')" />
                        @endif
                    </div>
                    @if ($topics->isEmpty())
                        <p class="mt-3 text-xs text-ink-muted">You can choose a topic once the AI has found the topics of this material, which happens with the first quiz, summary or flashcards.</p>
                    @endif

                    <div class="mt-5 flex flex-col gap-3 sm:flex-row sm:items-center">
                        <x-ai-generate-button :disabled="$tooFew">Generate quiz</x-ai-generate-button>
                        <p class="text-xs text-ink-muted">
                            @if ($tooFew)
                                This needs {{ $cardCalls }} AI {{ Str::plural('request', $cardCalls) }} and you have {{ $quota['remaining_today'] }} left today. They reset at midnight.
                            @else
                                Uses {{ $cardCalls }} AI {{ Str::plural('request', $cardCalls) }} · {{ $quota['remaining_today'] }} of {{ $quota['daily_limit'] }} left today
                            @endif
                        </p>
                    </div>
                </div>
                <div x-show="busy" x-cloak role="status" aria-live="polite">
                    <p class="flex items-center gap-2 text-sm font-medium text-ink">
                        <x-icon name="loader-circle" class="size-4 animate-spin text-accent-text motion-reduce:animate-none" />
                        Generating. This can take up to a minute, please keep this page open.
                    </p>
                    <div class="mt-5 space-y-3" aria-hidden="true">
                        <x-skeleton class="h-4 w-11/12" />
                        <x-skeleton class="h-4 w-full" />
                        <x-skeleton class="h-4 w-4/5" />
                        <x-skeleton class="h-4 w-2/3" />
                    </div>
                </div>
            </x-card>
        </form>
    @endif

    <x-card :padding="false" as="section" aria-labelledby="material-quizzes">
        <div class="border-b border-line px-5 py-4 sm:px-6">
            <h2 id="material-quizzes" class="font-serif text-xl font-medium text-ink">Quizzes from this material</h2>
        </div>
        <ul class="divide-y divide-line">
            @forelse ($quizzes as $quiz)
                <li>@include('quizzes.partials.row', ['showMaterial' => false])</li>
            @empty
                <li class="px-5 py-6 text-sm text-ink-muted sm:px-6">No quizzes yet. Your quizzes are kept here, so you can retake them.</li>
            @endforelse
        </ul>
    </x-card>
</div>
