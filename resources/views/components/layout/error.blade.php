@props(['code', 'title', 'message'])

<x-layout.base :title="$title">
    <main id="main" class="grid min-h-screen place-items-center px-6 py-24">
        <div class="text-center">
            <p class="font-serif text-6xl font-medium text-accent">{{ $code }}</p>
            <h1 class="mt-4 font-serif text-3xl font-medium tracking-tight text-ink">{{ $title }}</h1>
            <p class="mx-auto mt-3 max-w-md text-ink-muted">{{ $message }}</p>
            <div class="mt-8 flex items-center justify-center gap-3">
                <x-button variant="secondary" icon="arrow-left" :href="url()->previous() !== url()->current() ? url()->previous() : route('home')">Go back</x-button>
                <x-button :href="route('home')">Home</x-button>
            </div>
        </div>
    </main>
</x-layout.base>
