@php
    $firstName = auth()->user()->firstName();
    $pendingIds = $recentMaterials->filter(fn ($m) => $m->status->isPending())->pluck('id')->values();
@endphp

<x-layout.app title="Dashboard">
    <x-page-header :title="'Hi, '.$firstName" description="Here is where your learning stands today.">
        <x-slot:actions>
            <x-button :href="route('materials.create')" icon="cloud-upload">Add material</x-button>
        </x-slot:actions>
    </x-page-header>

    <section class="mt-8 grid grid-cols-2 gap-4 lg:grid-cols-4" aria-label="Overview">
        <x-stat-card label="Materials" icon="file-text" :value="$overview['materials']" :hint="$overview['ready_materials'].' ready to study'" />
        <x-stat-card label="Quizzes completed" icon="list-checks" :value="$overview['quizzes_completed']" hint="Taken so far" />
        <x-stat-card label="Average accuracy" icon="target" :value="$overview['average_accuracy'] === null ? '–' : round($overview['average_accuracy']).'%'"
            :hint="$overview['average_accuracy'] === null ? 'Take a quiz to see it' : 'Correct answers in all quizzes'" />
        <x-stat-card label="Revisions due" icon="calendar-clock" :value="$overview['revisions_due']" hint="Due today or overdue" />
    </section>

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-2">
    <x-card :padding="false" class="overflow-hidden">
        @if ($overview['materials'] === 0)
            <x-empty-state icon="book-open" title="Your library is empty">
                Add a PDF, a text file or pasted notes, and StudyMate will prepare it for studying.
                <x-slot:action>
                    <x-button :href="route('materials.create')" icon="cloud-upload">Add your first material</x-button>
                </x-slot:action>
            </x-empty-state>
        @else
            <div class="flex items-center justify-between gap-4 border-b border-line px-5 py-4 sm:px-6">
                <h2 class="font-serif text-xl font-medium text-ink">Recent materials</h2>
                <a href="{{ route('materials.index') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-accent-text hover:underline sm:min-h-0">
                    View all <x-icon name="arrow-right" class="size-4" />
                </a>
            </div>
            <ul class="divide-y divide-line" @if ($pendingIds->isNotEmpty()) x-data="statusPoller(@js($pendingIds), @js(route('materials.statuses')))" @endif>
                @foreach ($recentMaterials as $material)
                    <li>
                        <a href="{{ route('materials.show', $material) }}" class="flex items-center gap-4 px-5 py-3.5 transition-colors duration-150 hover:bg-surface-muted sm:px-6">
                            <span class="grid size-9 shrink-0 place-items-center rounded-control bg-surface-muted text-ink-muted">
                                <x-icon :name="$material->source->value === 'paste' ? 'clipboard-paste' : 'file-text'" class="size-[18px]" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium text-ink">{{ $material->title }}</span>
                                <span class="block truncate text-sm text-ink-muted">{{ $material->subject }} · {{ $material->created_at->diffForHumans() }}</span>
                            </span>
                            <x-badge :tone="$material->status->tone()" :pulse="$material->status->isPending()">{{ $material->status->label() }}</x-badge>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>

    <x-card :padding="false" as="section" aria-labelledby="recent-activity" class="overflow-hidden">
        <div class="flex items-center justify-between gap-4 border-b border-line px-5 py-4 sm:px-6">
            <h2 id="recent-activity" class="font-serif text-xl font-medium text-ink">Recent activity</h2>
            @if ($recentAttempts->isNotEmpty())
                <a href="{{ route('quizzes.index', ['tab' => 'history']) }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-accent-text hover:underline sm:min-h-0">
                    View all <x-icon name="arrow-right" class="size-4" />
                </a>
            @endif
        </div>
        @if ($recentAttempts->isEmpty())
            <x-empty-state icon="list-checks" title="No quizzes taken yet">
                Generate a quiz from one of your materials. Your latest results will show up here.
                <x-slot:action>
                    <x-button variant="secondary" :href="route('quizzes.index')" icon="list-checks">Go to quizzes</x-button>
                </x-slot:action>
            </x-empty-state>
        @else
            <ul class="divide-y divide-line">
                @foreach ($recentAttempts as $attempt)
                    <li>@include('quizzes.partials.attempt-row')</li>
                @endforeach
            </ul>
        @endif
    </x-card>
    </div>
</x-layout.app>
