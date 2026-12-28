{{-- One submitted attempt as a list row, linking to its result. Var: $attempt (with quiz.material) --}}
<a href="{{ route('quizzes.result', $attempt) }}" class="flex items-center gap-4 px-5 py-3.5 transition-colors duration-150 hover:bg-surface-muted sm:px-6">
    <span class="grid size-9 shrink-0 place-items-center rounded-control bg-surface-muted text-ink-muted">
        <x-icon name="list-checks" class="size-[18px]" />
    </span>
    <span class="min-w-0 flex-1">
        <span class="block truncate font-medium text-ink">{{ $attempt->quiz->title }}</span>
        <span class="block truncate text-sm text-ink-muted">
            {{ $attempt->submitted_at->diffForHumans() }}@if ($attempt->durationLabel()) · {{ $attempt->durationLabel() }}@endif
        </span>
    </span>
    <span class="shrink-0 text-right tabular-nums">
        <span class="block font-medium text-ink">{{ $attempt->score }} / {{ $attempt->total }}</span>
        <span class="block text-sm text-ink-muted">{{ round($attempt->percentage) }}%</span>
    </span>
</a>
