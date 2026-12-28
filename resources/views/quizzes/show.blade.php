{{--
    Take a quiz: instructions, one question at a time, review, submit.
    $questions holds only the safe fields (QuizForAttemptResource): never print
    the correct answer or explanation on this page.
--}}
@php
    $quizStatus = $quiz->currentStatus();
    $limit = $quiz->timeLimitSeconds();
    $limitLabel = $limit === null ? null : ($limit % 60 === 0 ? ($limit / 60).' min' : floor($limit / 60).' min '.($limit % 60).' s');
    $back = $quiz->material
        ? route('materials.show', [$quiz->material, 'tab' => 'quiz'])
        : route('quizzes.index');
    $details = array_filter([
        'Questions' => $quiz->question_count,
        'Difficulty' => $quiz->difficulty->label(),
        'Topic' => $quiz->topic?->name ?? 'All topics',
        'Time limit' => $limitLabel,
        'Best score' => $quiz->attempts_count > 0 ? $quiz->best_score.' / '.$quiz->question_count.' ('.round($quiz->best_percentage).'%)' : null,
    ], fn ($value) => $value !== null);
@endphp

<x-layout.app :title="$quiz->title">
    @if ($quizStatus->value !== 'ready')
        <x-page-header :title="$quiz->title" :back="$back" :back-label="$quiz->material?->title ?? 'Quizzes'">
            @if ($quizStatus->value === 'failed')
                <x-slot:actions>
                    <x-button variant="danger-ghost" icon="trash-2" x-data x-on:click="$dispatch('open-modal', 'delete-quiz')">Delete</x-button>
                </x-slot:actions>
            @endif
        </x-page-header>

        <div class="mt-8">
            @if ($quizStatus->value === 'failed')
                <x-callout tone="error" title="This quiz could not be generated">{{ $quiz->currentErrorMessage() }}</x-callout>
                @if ($quiz->material)
                    <form method="POST" action="{{ route('quizzes.retry', $quiz) }}" class="mt-4" x-data="{ busy: false }" x-on:submit="busy = true">
                        @csrf
                        <x-ai-generate-button icon="refresh-cw">Try again</x-ai-generate-button>
                    </form>
                @endif
            @else
                <div x-data="aiStatusPoller(@js(route('quizzes.statuses', ['ids' => [$quiz->id]])), @js([$quiz->id => $quizStatus->value]))">
                    @include('materials.partials.ai-progress', ['what' => 'your quiz'])
                </div>
            @endif
        </div>
    @else
        <div x-data="quizPlayer(@js(['questions' => $questions, 'submitUrl' => route('quizzes.submit', $quiz), 'timeLimit' => $limit]))"
             x-on:keydown.window="onKey($event)">

            {{-- 1. Instructions --}}
            <div x-show="stage === 'intro'">
                <x-page-header :title="$quiz->title" :back="$back" :back-label="$quiz->material?->title ?? 'Quizzes'">
                    <x-slot:actions>
                        <x-button variant="danger-ghost" icon="trash-2" x-on:click="$dispatch('open-modal', 'delete-quiz')">Delete</x-button>
                    </x-slot:actions>
                </x-page-header>

                <div class="mt-8 max-w-2xl space-y-6">
                    @if ($quiz->is_partial)
                        <x-callout tone="warning" title="Only part of this material was used">
                            This material is long, so the AI read the first {{ number_format($quiz->input_chars) }} of
                            {{ number_format($quiz->source_chars) }} characters.
                        </x-callout>
                    @endif
                    @if ($quiz->requested_count !== null && $quiz->requested_count > $quiz->question_count)
                        <x-callout tone="info" title="Fewer questions than requested">
                            You asked for {{ $quiz->requested_count }} questions; the AI wrote {{ $quiz->question_count }} because the material doesn't cover more.
                        </x-callout>
                    @endif

                    <x-card as="section" aria-labelledby="quiz-intro">
                        <h2 id="quiz-intro" class="font-serif text-xl font-medium text-ink">Before you start</h2>
                        <dl class="mt-4 grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                            @foreach ($details as $label => $value)
                                <div class="min-w-0">
                                    <dt class="text-ink-muted">{{ $label }}</dt>
                                    <dd class="mt-0.5 break-words font-medium text-ink">{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                        <ul class="mt-5 list-disc space-y-1.5 pl-5 text-sm text-ink-muted marker:text-ink-subtle">
                            <li>Each question has four options and one correct answer.</li>
                            <li>You can skip a question and come back to it. Skipped questions score no points.</li>
                            <li>Check your answers on the review screen before you submit. You see the explanations afterwards.</li>
                            @if ($limitLabel)
                                <li>You have {{ $limitLabel }}. When the time is up, the quiz is submitted with the answers you have given.</li>
                            @endif
                            <li class="hidden pointer-fine:list-item">
                                Keyboard: <kbd class="rounded border border-line px-1">1</kbd> to <kbd class="rounded border border-line px-1">4</kbd> choose,
                                <kbd class="rounded border border-line px-1">Enter</kbd> confirms,
                                <kbd class="rounded border border-line px-1">←</kbd> <kbd class="rounded border border-line px-1">→</kbd> move between questions.
                            </li>
                        </ul>
                        <div class="mt-6">
                            <x-button size="lg" icon="play" x-on:click="start()">Start quiz</x-button>
                        </div>
                        <noscript><p class="mt-4 text-sm text-error">Taking a quiz needs JavaScript. Please enable it in your browser.</p></noscript>
                    </x-card>

                    @if ($recentAttempts->isNotEmpty())
                        <x-card :padding="false" as="section" aria-labelledby="quiz-attempts" class="overflow-hidden">
                            <div class="border-b border-line px-5 py-4 sm:px-6">
                                <h2 id="quiz-attempts" class="font-serif text-xl font-medium text-ink">Your last attempts</h2>
                            </div>
                            <ul class="divide-y divide-line">
                                @foreach ($recentAttempts as $attempt)
                                    <li>@include('quizzes.partials.attempt-row')</li>
                                @endforeach
                            </ul>
                        </x-card>
                    @endif

                    <x-ai-disclaimer />
                </div>
            </div>

            {{-- 2. One question at a time --}}
            <section x-show="stage === 'question'" x-cloak class="mx-auto max-w-2xl" aria-label="Question">
                <div class="flex items-center justify-between gap-4 text-sm text-ink-muted">
                    <p class="min-w-0 truncate">{{ $quiz->title }}</p>
                    @if ($limit !== null)
                        <p class="flex shrink-0 items-center gap-1.5 font-medium tabular-nums text-ink" x-bind:class="remaining <= 60 && 'text-error'" role="timer">
                            <x-icon name="timer" class="size-4" /><span class="sr-only">Time left</span><span x-text="clock"></span>
                        </p>
                    @endif
                </div>

                <div class="mt-3 flex items-center gap-3">
                    <span class="shrink-0 text-sm font-medium tabular-nums text-ink" x-text="`${index + 1} / ${total}`">1 / {{ $quiz->question_count }}</span>
                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-surface-muted" role="progressbar"
                         aria-label="Progress through the quiz" aria-valuemin="1" x-bind:aria-valuemax="total" x-bind:aria-valuenow="index + 1">
                        <div class="h-full rounded-full bg-accent transition-[width] duration-200 ease-calm" x-bind:style="`width: ${((index + 1) / total) * 100}%`"></div>
                    </div>
                </div>

                <x-card class="mt-5">
                    <h1 data-heading="question" id="question-text" tabindex="-1"
                        class="scroll-mt-24 break-words font-serif text-xl font-medium leading-8 text-ink focus:outline-none sm:text-2xl sm:leading-9">
                        <span class="sr-only" x-text="`Question ${index + 1} of ${total}. `"></span><span class="whitespace-pre-line" x-text="current.text"></span>
                    </h1>

                    <div class="mt-6 space-y-3" role="radiogroup" aria-labelledby="question-text">
                        <template x-for="(option, i) in current.options" :key="`${current.id}-${i}`">
                            <label class="flex min-h-12 cursor-pointer items-start gap-3 rounded-control border px-4 py-3 text-ink transition-colors duration-150 ease-calm has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent"
                                   x-bind:class="answers[current.id] === i ? 'border-accent bg-accent-soft' : 'border-line-strong bg-surface hover:bg-surface-muted'">
                                <input type="radio" class="sr-only" x-bind:name="`question-${current.id}`" x-bind:value="i"
                                       x-bind:checked="answers[current.id] === i" x-on:change="select(i)">
                                <span class="grid size-6 shrink-0 place-items-center rounded-full border text-xs font-medium tabular-nums"
                                      x-bind:class="answers[current.id] === i ? 'border-accent-strong bg-accent-strong text-white' : 'border-line-strong text-ink-muted'"
                                      x-text="i + 1" aria-hidden="true"></span>
                                <span class="min-w-0 flex-1 break-words" x-text="option"></span>
                            </label>
                        </template>
                    </div>

                    <div class="mt-3 min-h-11">
                        <div x-show="isAnswered(current)">
                            <x-button variant="ghost" size="sm" x-on:click="clear(); focusHeading()">Clear answer</x-button>
                        </div>
                    </div>
                </x-card>

                <div class="mt-5 flex items-center justify-between gap-3">
                    <x-button variant="secondary" icon="chevron-left" x-on:click="prev()" x-bind:disabled="index === 0">Previous</x-button>
                    <div class="flex items-center gap-2">
                        <div x-show="reviewed && !isLast" x-cloak><x-button variant="ghost" x-on:click="review()">Review</x-button></div>
                        <x-button x-on:click="next()" icon-right="chevron-right">
                            <span x-text="isLast ? 'Review answers' : (isAnswered(current) ? 'Next' : 'Skip')">Next</span>
                        </x-button>
                    </div>
                </div>
                <p class="mt-4 hidden text-center text-xs text-ink-muted pointer-fine:block">
                    <kbd class="rounded border border-line px-1">1</kbd>–<kbd class="rounded border border-line px-1">4</kbd> choose ·
                    <kbd class="rounded border border-line px-1">Enter</kbd> confirm ·
                    <kbd class="rounded border border-line px-1">←</kbd> <kbd class="rounded border border-line px-1">→</kbd> previous / next
                </p>
                <x-ai-disclaimer class="mt-6 justify-center" />
            </section>

            {{-- 3. Review before submitting --}}
            <section x-show="stage === 'review'" x-cloak class="mx-auto max-w-2xl" aria-labelledby="review-title">
                <div class="flex items-start justify-between gap-4">
                    <h1 id="review-title" data-heading="review" tabindex="-1" class="scroll-mt-24 font-serif text-2xl font-medium text-ink focus:outline-none sm:text-3xl">Review your answers</h1>
                    @if ($limit !== null)
                        <p class="flex shrink-0 items-center gap-1.5 pt-1 text-sm font-medium tabular-nums text-ink" x-bind:class="remaining <= 60 && 'text-error'" role="timer">
                            <x-icon name="timer" class="size-4" /><span class="sr-only">Time left</span><span x-text="clock"></span>
                        </p>
                    @endif
                </div>
                <p class="mt-1.5 text-ink-muted">
                    <span x-show="unansweredCount === 0">You answered every question.</span>
                    <span x-show="unansweredCount > 0" x-text="`${answeredCount} of ${total} answered. ${unansweredCount} ${unansweredCount === 1 ? 'question has' : 'questions have'} no answer yet.`"></span>
                    <span x-show="!expired">Select a question to change it.</span>
                </p>

                <div class="mt-5" x-show="expired && !error" x-cloak>
                    <x-callout tone="info" icon="timer">Time is up. Your answers are being submitted.</x-callout>
                </div>
                <div class="mt-5" x-show="error" x-cloak role="alert">
                    <x-callout tone="error" title="Not submitted yet"><span x-text="error"></span></x-callout>
                </div>

                <x-card :padding="false" class="mt-5 overflow-hidden">
                    <ol class="divide-y divide-line">
                        <template x-for="(question, i) in questions" :key="question.id">
                            <li>
                                <button type="button" x-on:click="go(i)" x-bind:disabled="expired || submitting"
                                        class="flex min-h-12 w-full items-center gap-3 px-5 py-3 text-left transition-colors duration-150 enabled:hover:bg-surface-muted sm:px-6">
                                    <span class="w-6 shrink-0 text-sm tabular-nums text-ink-muted" x-text="i + 1"></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-ink" x-text="question.text"></span>
                                        <span class="block truncate text-sm text-ink-muted" x-show="isAnswered(question)" x-text="question.options[answers[question.id]]"></span>
                                    </span>
                                    <span x-show="!isAnswered(question)" class="shrink-0"><x-badge tone="warning">Not answered</x-badge></span>
                                    <span x-show="isAnswered(question)" class="shrink-0"><x-badge tone="success">Answered</x-badge></span>
                                </button>
                            </li>
                        </template>
                    </ol>
                </x-card>

                <div class="mt-5 flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
                    <x-button variant="secondary" icon="chevron-left" x-on:click="go(total - 1)" x-bind:disabled="expired || submitting">Back to questions</x-button>
                    <x-button icon="send" x-on:click="expired ? submit() : $dispatch('open-modal', 'submit-quiz')" x-bind:disabled="submitting" x-bind:aria-busy="submitting.toString()">
                        <span x-text="submitting ? 'Submitting...' : 'Submit quiz'">Submit quiz</span>
                    </x-button>
                </div>
            </section>

            <x-modal name="submit-quiz" title="Submit this quiz?">
                <p class="text-sm text-ink-muted">
                    <span x-show="unansweredCount > 0" x-text="`${unansweredCount} ${unansweredCount === 1 ? 'question has' : 'questions have'} no answer and will score no points.`"></span>
                    You can't change your answers after submitting, but you can retake the quiz.
                </p>
                <div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'submit-quiz')">Keep working</x-button>
                    <x-button icon="send" x-on:click="$dispatch('close-modal', 'submit-quiz'); submit()">Submit quiz</x-button>
                </div>
            </x-modal>
        </div>
    @endif

    <x-modal name="delete-quiz" title="Delete this quiz?"
        description="“{{ $quiz->title }}”, its questions and all its attempts will be removed permanently. This can't be undone.">
        <form method="POST" action="{{ route('quizzes.destroy', $quiz) }}" class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            @csrf
            @method('DELETE')
            <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'delete-quiz')">Cancel</x-button>
            <x-button type="submit" variant="danger" icon="trash-2">Delete quiz</x-button>
        </form>
    </x-modal>
</x-layout.app>
