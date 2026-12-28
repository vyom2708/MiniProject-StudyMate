{{--
    One quiz as a list row (material tab, and /quizzes on phones).
    Vars: $quiz (with topic + attempt stats), $showMaterial
--}}
@php($quizStatus = $quiz->currentStatus())

<div class="px-5 py-4 sm:px-6">
    <div class="flex items-start justify-between gap-4">
        <div class="min-w-0 flex-1">
            <a href="{{ route('quizzes.show', $quiz) }}" class="block break-words font-medium text-ink underline-offset-2 hover:underline max-sm:py-1">
                {{ $quiz->title }}
            </a>
            <p class="mt-0.5 text-sm text-ink-muted">
                {{ $quiz->difficulty->label() }}
                · {{ $quiz->question_count ?: $quiz->requested_count }} {{ Str::plural('question', $quiz->question_count ?: $quiz->requested_count) }}
                · <time datetime="{{ $quiz->created_at->toIso8601String() }}">{{ $quiz->created_at->format('j M Y, H:i') }}</time>
            </p>
            @if ($showMaterial && $quiz->material && $quiz->material->title !== $quiz->title)
                <p class="mt-0.5 truncate text-sm text-ink-muted">{{ $quiz->material->title }}</p>
            @endif
            @if ($quizStatus->value === 'ready')
                <p class="mt-1 text-sm text-ink-muted">
                    @if ($quiz->attempts_count > 0)
                        Best {{ $quiz->best_score }} / {{ $quiz->question_count }} ({{ round($quiz->best_percentage) }}%) · {{ $quiz->attempts_count }} {{ Str::plural('attempt', $quiz->attempts_count) }}
                    @else
                        Not taken yet
                    @endif
                </p>
            @elseif ($quizStatus->value === 'failed')
                <p class="mt-1 text-sm text-error">{{ $quiz->currentErrorMessage() }}</p>
            @endif
        </div>

        <div class="shrink-0">
            @if ($quizStatus->value === 'ready')
                <x-button size="sm" variant="secondary" :href="route('quizzes.show', $quiz)" :aria-label="($quiz->attempts_count > 0 ? 'Retake ' : 'Start ').$quiz->title">{{ $quiz->attempts_count > 0 ? 'Retake' : 'Start' }}</x-button>
            @elseif ($quizStatus->value === 'failed')
                <x-badge tone="error">Failed</x-badge>
            @else
                <x-badge tone="info" pulse>{{ $quizStatus->label() }}</x-badge>
            @endif
        </div>
    </div>

    @if ($quizStatus->value === 'failed')
        <div class="mt-3 flex flex-wrap items-center gap-2">
            @if ($quiz->material_id !== null)
                <form method="POST" action="{{ route('quizzes.retry', $quiz) }}" x-data="{ busy: false }" x-on:submit="busy = true">
                    @csrf
                    <x-ai-generate-button variant="secondary" size="sm" icon="refresh-cw">Try again</x-ai-generate-button>
                </form>
            @endif
            <form method="POST" action="{{ route('quizzes.destroy', $quiz) }}">
                @csrf
                @method('DELETE')
                <x-button type="submit" variant="danger-ghost" size="sm" icon="trash-2">Remove</x-button>
            </form>
        </div>
    @endif
</div>
