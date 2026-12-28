@php
    $status = $material->status;
    $aiReady = $status->value === 'ready';
    $summaryGen = $generations->get('summary');
    $cardsGen = $generations->get('flashcards');
    $chunks = $aiInput?->chunkCount() ?? 1;
    $summaryCalls = $chunks > 1 ? $chunks + 1 : 1;
    $cardCalls = $chunks + ($topics->isEmpty() ? $chunks : 0);
    $aiStatuses = $generations->map(fn ($g) => $g->currentStatus()->value)->all();
    $aiPolling = $generations->contains(fn ($g) => $g->isInProgress());
    $formatSize = fn (?int $bytes) => $bytes === null ? null : ($bytes < 1048576 ? max(1, round($bytes / 1024)).' KB' : number_format($bytes / 1048576, 1).' MB');
    $renameErrors = $errors->has('title') || $errors->has('subject');
    $details = array_filter([
        'Subject' => $material->subject,
        'Type' => $material->source->label(),
        'File name' => $material->original_name,
        'File size' => $material->source->hasFile() ? $formatSize($material->size) : null,
        'Pages' => $material->page_count !== null ? number_format($material->page_count) : null,
        'Words' => $material->word_count !== null ? number_format($material->word_count) : null,
        'Characters' => $material->char_count !== null ? number_format($material->char_count) : null,
        'Added' => $material->created_at->format('j M Y, H:i'),
        'Processed' => $material->processed_at?->format('j M Y, H:i'),
    ], fn ($value) => $value !== null && $value !== '');
@endphp

<x-layout.app :title="$material->title">
    <div @if ($status->isPending()) x-data="statusPoller(@js([$material->id]), @js(route('materials.statuses')))" @endif>
        <x-page-header :title="$material->title" :back="route('materials.index')" back-label="Materials">
            <x-slot:actions>
                @if ($fileExists)
                    <x-button variant="secondary" icon="download" :href="route('materials.download', $material)">Download</x-button>
                @endif
                <x-button variant="secondary" icon="pencil" x-data x-on:click="$dispatch('open-modal', 'rename-material')">Rename</x-button>
                <x-button variant="danger-ghost" icon="trash-2" x-data x-on:click="$dispatch('open-modal', 'delete-material')">Delete</x-button>
            </x-slot:actions>
        </x-page-header>

        <div class="mt-3 flex flex-wrap items-center gap-2">
            <x-badge :tone="$status->tone()" :pulse="$status->isPending()">{{ $status->label() }}</x-badge>
            <x-badge>{{ $material->subject }}</x-badge>
            <x-badge>{{ $material->source->label() }}</x-badge>
        </div>

        <div class="mt-6 space-y-4">
            @if ($status->isPending())
                <x-callout tone="info" icon="loader-circle" title="Extracting text">
                    This usually takes a few seconds. The page refreshes by itself when it's done.
                </x-callout>
            @elseif ($status->value === 'failed')
                <x-callout tone="error" title="We couldn't read this material">
                    {{ $material->error_message }}
                    @if ($material->source->value === 'pdf')
                        You can paste the text instead, or upload a PDF that contains selectable text.
                    @endif
                </x-callout>
            @elseif ($material->is_truncated)
                <x-callout tone="warning" title="Text was shortened">
                    This material is longer than {{ number_format(config('studymate.materials.max_extracted_chars')) }} characters,
                    so only the first part was kept. Split it into smaller files to keep everything.
                </x-callout>
            @endif
        </div>

        <x-tabs class="mt-8" label="Material sections" :active="$tab" :tabs="[
            ['key' => 'overview', 'label' => 'Overview', 'icon' => 'file-text', 'href' => route('materials.show', $material)],
            ['key' => 'summary', 'label' => 'Summary', 'icon' => 'notebook-text', 'href' => route('materials.show', [$material, 'tab' => 'summary'])],
            ['key' => 'key-points', 'label' => 'Key points and terms', 'icon' => 'list-checks', 'href' => route('materials.show', [$material, 'tab' => 'key-points'])],
            ['key' => 'flashcards', 'label' => 'Flashcards', 'icon' => 'square-stack', 'href' => route('materials.show', [$material, 'tab' => 'flashcards']), 'count' => $flashcards->isNotEmpty() ? $flashcards->count() : null],
            ['key' => 'quiz', 'label' => 'Quiz', 'icon' => 'circle-check', 'href' => route('materials.show', [$material, 'tab' => 'quiz']), 'count' => $quizzes->isNotEmpty() ? $quizzes->count() : null],
        ]" />

        <div class="mt-6" @if ($aiPolling) x-data="aiStatusPoller(@js(route('materials.ai-status', $material)), @js($aiStatuses))" @endif>
            @include('materials.partials.'.$tab)
        </div>
    </div>

    {{-- Rename --}}
    <x-modal name="rename-material" title="Rename material" :show="$renameErrors">
        <form method="POST" action="{{ route('materials.update', $material) }}" class="space-y-5" novalidate>
            @csrf
            @method('PATCH')
            <x-input name="title" label="Title" required maxlength="150" :value="$material->title" />
            <x-input name="subject" label="Subject" required maxlength="100" :value="$material->subject" list="rename-subjects" autocomplete="off" />
            <datalist id="rename-subjects">
                @foreach ($subjects as $subject)
                    <option value="{{ $subject }}"></option>
                @endforeach
            </datalist>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'rename-material')">Cancel</x-button>
                <x-button type="submit">Save changes</x-button>
            </div>
        </form>
    </x-modal>

    {{-- Delete --}}
    <x-modal name="delete-material" title="Delete this material?"
        description="“{{ $material->title }}” and everything made from it (summary, flashcards) will be removed permanently. Quizzes and their results are kept. This can't be undone.">
        <form method="POST" action="{{ route('materials.destroy', $material) }}" class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            @csrf
            @method('DELETE')
            <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'delete-material')">Cancel</x-button>
            <x-button type="submit" variant="danger" icon="trash-2">Delete material</x-button>
        </form>
    </x-modal>
    {{-- Regenerate summary --}}
    @if ($summary)
        <x-modal name="regenerate-summary" title="Regenerate the summary?"
            description="This replaces the current summary, key points and key terms with a new version. If it fails, the current one is kept.">
            <form method="POST" action="{{ route('materials.summary.generate', $material) }}" x-data="{ busy: false }" x-on:submit="busy = true">
                @csrf
                <input type="hidden" name="regenerate" value="1">
                <p class="text-sm text-ink-muted">Uses {{ $summaryCalls }} AI {{ Str::plural('request', $summaryCalls) }} · {{ $quota['remaining_today'] }} left today.</p>
                <div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'regenerate-summary')">Cancel</x-button>
                    <x-ai-generate-button icon="refresh-cw" :disabled="$quota['remaining_today'] < $summaryCalls">Regenerate</x-ai-generate-button>
                </div>
            </form>
        </x-modal>
    @endif

    {{-- Regenerate flashcards --}}
    @if ($flashcards->isNotEmpty())
        <x-modal name="regenerate-flashcards" title="Regenerate flashcards?"
            description="All {{ $flashcards->count() }} current cards are replaced by a new set. If it fails, the current cards are kept.">
            <form method="POST" action="{{ route('materials.flashcards.generate', $material) }}" class="space-y-5" x-data="{ busy: false }" x-on:submit="busy = true">
                @csrf
                <input type="hidden" name="regenerate" value="1">
                <x-select name="count" label="Number of cards"
                    :options="collect(range($flashcardLimits['min'], $flashcardLimits['max'], 5))->mapWithKeys(fn ($n) => [$n => $n.' cards'])->all()"
                    :selected="old('count', $cardsGen?->requestedCount() ?? $flashcardLimits['default'])" />
                <p class="text-sm text-ink-muted">Uses {{ $cardCalls }} AI {{ Str::plural('request', $cardCalls) }} · {{ $quota['remaining_today'] }} left today.</p>
                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'regenerate-flashcards')">Cancel</x-button>
                    <x-ai-generate-button icon="refresh-cw" :disabled="$quota['remaining_today'] < $cardCalls">Regenerate</x-ai-generate-button>
                </div>
            </form>
        </x-modal>
    @endif

    <x-report-ai-modal />
</x-layout.app>
