<x-layout.app :title="$material->title.' (full text)'">
    <article class="mx-auto max-w-3xl">
        <x-page-header :title="$material->title" :back="route('materials.show', $material)" back-label="Material details"
            :description="$material->subject.' · '.number_format((int) $material->word_count).' words'" />

        @if ($material->is_truncated)
            <x-callout tone="warning" class="mt-6">Only the first {{ number_format((int) $material->char_count) }} characters were kept.</x-callout>
        @endif

        <x-card class="mt-6 sm:px-10 sm:py-9">
            <div class="whitespace-pre-line break-words font-serif text-[17px] leading-8 text-ink sm:text-lg sm:leading-9">{{ $material->extracted_text }}</div>
        </x-card>
    </article>
</x-layout.app>
