{{-- Notices about the saved AI result: last regeneration failed, only part of a long material used. --}}
@if ($generation?->currentStatus()->value === 'failed')
    <x-callout tone="error" title="Regenerating didn't work">
        {{ $generation->currentErrorMessage() }} Your previous {{ $what }} is still shown below.
    </x-callout>
@endif
@if ($generation?->is_partial)
    <x-callout tone="warning" title="Only part of this material was used">
        This material is long, so the AI read the first {{ number_format($generation->input_chars) }} of
        {{ number_format($generation->source_chars) }} characters. Split it into smaller materials to cover everything.
    </x-callout>
@endif
