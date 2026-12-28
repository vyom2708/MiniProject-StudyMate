{{--
    Calm note under every piece of AI output, with a "Report an issue" link.
    docs/DESIGN.md#ai-output
    <x-ai-disclaimer report-type="summary" :report-id="$summary->id" report-label="this summary" />
    For a dynamic id (flashcard deck) pass report-id-expr="current.id" (an Alpine expression).
    Without report-type only the note is shown.
--}}
@props([
    'reportType' => null,
    'reportId' => null,
    'reportIdExpr' => null,
    'reportLabel' => 'this AI output',
])

<div {{ $attributes->class(['flex flex-wrap items-center justify-between gap-x-4 gap-y-1 text-xs text-ink-muted']) }}>
    <p class="flex items-center gap-1.5">
        <x-icon name="sparkles" class="size-3.5 shrink-0" />
        AI can make mistakes. Check important facts against your material.
    </p>
    @if ($reportType)
        <x-ai-report-button :type="$reportType" :id="$reportId" :id-expr="$reportIdExpr" :label="$reportLabel" />
    @endif
</div>
