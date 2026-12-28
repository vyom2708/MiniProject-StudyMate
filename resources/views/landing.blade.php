@php
    $features = [
        ['icon' => 'file-text', 'title' => 'Bring your own material', 'body' => 'Upload a PDF or a text file, or paste your notes. StudyMate extracts the text and keeps it organised by subject.'],
        ['icon' => 'sparkles', 'title' => 'Summaries, flashcards, quizzes', 'body' => 'Turn each material into a summary, key points, flashcards and multiple-choice quizzes, generated on our servers.'],
        ['icon' => 'target', 'title' => 'Revision that explains itself', 'body' => 'A transparent, rule-based engine tracks your accuracy per topic and tells you what to revise next, and why.'],
    ];
    $home = auth()->check() ? \App\Support\HomeRoute::for(auth()->user()) : null;
@endphp

<x-layout.base title="Study smarter with your own material">
    <header class="mx-auto flex h-20 max-w-6xl items-center justify-between px-4 sm:px-6 lg:px-8">
        <x-logo />
        <nav class="flex items-center gap-1 sm:gap-2" aria-label="Account">
            <x-theme-toggle />
            @auth
                <x-button :href="$home" icon-right="arrow-right">Open dashboard</x-button>
            @else
                <x-button variant="ghost" :href="route('login')">Log in</x-button>
                <x-button :href="route('register')" class="max-sm:hidden">Get started</x-button>
            @endauth
        </nav>
    </header>

    <main id="main">
        <section class="mx-auto max-w-3xl px-4 pb-20 pt-16 text-center sm:px-6 sm:pb-28 sm:pt-24">
            <x-badge tone="accent">Adaptive learning, explained</x-badge>
            <h1 class="mt-6 font-serif text-[2.6rem] font-medium leading-[1.1] tracking-tight text-ink sm:text-6xl">
                Turn your notes into a revision plan you can trust
            </h1>
            <p class="mx-auto mt-6 max-w-xl text-lg leading-relaxed text-ink-muted">
                Upload what you study. StudyMate helps you understand it, practise it, and tells you exactly which topic to revise next.
            </p>
            <div class="mt-10 flex flex-col items-center justify-center gap-3 sm:flex-row">
                @auth
                    <x-button size="lg" :href="$home" icon-right="arrow-right">Go to your dashboard</x-button>
                @else
                    <x-button size="lg" :href="route('register')" icon-right="arrow-right">Get started, it's free</x-button>
                    <x-button size="lg" variant="secondary" :href="route('login')">I have an account</x-button>
                @endauth
            </div>
        </section>

        <section class="border-t border-line" aria-labelledby="features-heading">
            <div class="mx-auto max-w-6xl px-4 py-20 sm:px-6 lg:px-8">
                <h2 id="features-heading" class="sr-only">Features</h2>
                <div class="grid gap-5 md:grid-cols-3">
                    @foreach ($features as $feature)
                        <x-card class="p-6 sm:p-7">
                            <div class="grid size-10 place-items-center rounded-control bg-accent-soft text-accent-text">
                                <x-icon :name="$feature['icon']" />
                            </div>
                            <h3 class="mt-5 font-serif text-xl font-medium text-ink">{{ $feature['title'] }}</h3>
                            <p class="mt-2 text-ink-muted">{{ $feature['body'] }}</p>
                        </x-card>
                    @endforeach
                </div>
            </div>
        </section>
    </main>

    <footer class="border-t border-line">
        <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-3 px-4 py-8 text-sm text-ink-muted sm:flex-row sm:px-6 lg:px-8">
            <x-logo />
            <p>&copy; {{ date('Y') }} StudyMate</p>
        </div>
    </footer>
</x-layout.base>
