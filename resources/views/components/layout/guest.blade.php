{{--
    Signed-out pages with a single centred card (login, register).
    <x-layout.guest title="Log in" heading="Welcome back" subheading="..."> form </x-layout.guest>
--}}
@props(['title' => null, 'heading', 'subheading' => null])

<x-layout.base :title="$title">
    <div class="flex min-h-screen flex-col">
        <header class="flex h-16 items-center justify-between px-4 sm:px-6">
            <x-logo />
            <x-theme-toggle />
        </header>

        <main id="main" class="flex flex-1 items-start justify-center px-4 pb-16 pt-6 sm:items-center sm:pt-0">
            <div class="w-full max-w-sm">
                <div class="text-center">
                    <h1 class="font-serif text-3xl font-medium tracking-tight text-ink">{{ $heading }}</h1>
                    @if ($subheading)
                        <p class="mt-2 text-ink-muted">{{ $subheading }}</p>
                    @endif
                </div>

                <x-card class="mt-8">
                    {{ $slot }}
                </x-card>

                @isset($footer)
                    <p class="mt-6 text-center text-sm text-ink-muted">{{ $footer }}</p>
                @endisset
            </div>
        </main>
    </div>
</x-layout.base>
