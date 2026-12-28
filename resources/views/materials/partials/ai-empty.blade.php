{{--
    Nothing generated yet (or the first try failed): explanation + generate form.
    Vars: $action, $icon, $title, $description, $button, $calls, $quota, $generation, $countSelect (flashcards)
--}}
@php
    $failed = $generation?->currentStatus()->value === 'failed';
    $tooFew = $quota['remaining_today'] < $calls;
@endphp

@if ($failed)
    <x-callout tone="error" title="Generation failed" class="mb-4">{{ $generation->currentErrorMessage() }}</x-callout>
@endif

<form method="POST" action="{{ $action }}" x-data="{ busy: false }" x-on:submit="busy = true">
    @csrf
    <x-card :padding="false">
        <div x-show="!busy">
            <x-empty-state :icon="$icon" :title="$failed ? 'Try again' : $title">
                {{ $description }}
                <x-slot:action>
                    <div class="flex flex-col items-center gap-3">
                        <div class="flex flex-col items-stretch gap-3 sm:flex-row sm:items-end">
                            @if ($countSelect ?? false)
                                <x-select name="count" label="Number of cards" class="text-left sm:w-40"
                                    :options="collect(range($flashcardLimits['min'], $flashcardLimits['max'], 5))->mapWithKeys(fn ($n) => [$n => $n.' cards'])->all()"
                                    :selected="old('count', $flashcardLimits['default'])" />
                            @endif
                            <x-ai-generate-button :disabled="$tooFew">{{ $failed ? 'Try again' : $button }}</x-ai-generate-button>
                        </div>
                        <p class="text-xs text-ink-muted">
                            @if ($tooFew)
                                This needs {{ $calls }} AI {{ Str::plural('request', $calls) }} and you have {{ $quota['remaining_today'] }} left today. They reset at midnight.
                            @else
                                Uses {{ $calls }} AI {{ Str::plural('request', $calls) }} · {{ $quota['remaining_today'] }} of {{ $quota['daily_limit'] }} left today
                            @endif
                        </p>
                    </div>
                </x-slot:action>
            </x-empty-state>
        </div>
        <div x-show="busy" x-cloak class="px-5 py-6 sm:px-6" role="status" aria-live="polite">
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
