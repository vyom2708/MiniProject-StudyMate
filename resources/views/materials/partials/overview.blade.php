{{-- Material page, Overview tab: text preview, details, topics. --}}
<div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
    <x-card :padding="false">
        <div class="flex items-center justify-between gap-4 border-b border-line px-5 py-4 sm:px-6">
            <h2 class="font-serif text-xl font-medium text-ink">Text preview</h2>
            @if ($status->value === 'ready')
                <a href="{{ route('materials.text', $material) }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-accent-text hover:underline sm:min-h-0">
                    Read full text <x-icon name="arrow-right" class="size-4" />
                </a>
            @endif
        </div>
        @if ($preview !== null)
            <div class="whitespace-pre-line break-words px-5 py-5 font-serif text-[17px] leading-8 text-ink sm:px-6">{{ $preview }}</div>
        @elseif ($status->isPending())
            <div class="space-y-3 px-5 py-6 sm:px-6" aria-hidden="true">
                <x-skeleton class="h-4 w-11/12" />
                <x-skeleton class="h-4 w-full" />
                <x-skeleton class="h-4 w-4/5" />
                <x-skeleton class="h-4 w-9/12" />
            </div>
        @else
            <x-empty-state icon="file-x" title="No text to show">
                Text extraction did not produce any readable text for this material.
            </x-empty-state>
        @endif
    </x-card>

    <div class="space-y-6">
    <x-card as="aside" aria-label="Details">
        <h2 class="font-serif text-xl font-medium text-ink">Details</h2>
        <dl class="mt-4 divide-y divide-line text-sm">
            @foreach ($details as $label => $value)
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="shrink-0 text-ink-muted">{{ $label }}</dt>
                    <dd class="min-w-0 break-words text-right text-ink">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    </x-card>

    @if ($topics->isNotEmpty())
        <x-card as="section" aria-labelledby="topics-title">
            <h2 id="topics-title" class="font-serif text-xl font-medium text-ink">Topics</h2>
            <p class="mt-1 text-xs text-ink-muted">Found by AI. Used later for quizzes and progress.</p>
            <ul class="mt-4 flex flex-wrap gap-2">
                @foreach ($topics as $topic)
                    <li><x-badge tone="accent">{{ $topic->name }}</x-badge></li>
                @endforeach
            </ul>
        </x-card>
    @endif
    </div>
</div>
