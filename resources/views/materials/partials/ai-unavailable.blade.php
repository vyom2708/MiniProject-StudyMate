{{-- AI tabs on a material that is not ready (still processing, or extraction failed). --}}
<x-callout :tone="$material->status->value === 'failed' ? 'error' : 'info'" title="Not available for this material yet">
    @if ($material->status->value === 'failed')
        The text of this material could not be extracted, so there is nothing for the AI to work with.
    @else
        The AI can work with this material once its text is ready. This page refreshes by itself.
    @endif
</x-callout>
