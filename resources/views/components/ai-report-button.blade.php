{{--
    Quiet "Report an issue" button for one piece of AI output. Opens
    <x-report-ai-modal>, which must be on the page. docs/DESIGN.md#ai-output
    For a dynamic id pass id-expr="current.id" (an Alpine expression).
--}}
@props(['type', 'id' => null, 'idExpr' => null, 'label' => 'this AI output'])

<button type="button"
        {{ $attributes->class(['inline-flex min-h-11 items-center gap-1 text-xs font-medium text-ink-muted underline-offset-2 hover:text-ink hover:underline sm:min-h-0']) }}
        @if ($idExpr)
            x-on:click="$dispatch('report-ai', { type: @js($type), id: {{ $idExpr }}, label: @js($label) })"
        @else
            x-data x-on:click="$dispatch('report-ai', { type: @js($type), id: @js($id), label: @js($label) })"
        @endif>
    <x-icon name="flag" class="size-3.5" /> Report an issue
</button>
