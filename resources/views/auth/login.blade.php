<x-layout.guest title="Log in" heading="Welcome back" subheading="Log in to continue your learning.">
    <form method="POST" action="{{ route('login') }}" class="space-y-5" novalidate>
        @csrf

        <x-input name="email" type="email" label="Email address" autocomplete="email" required autofocus />
        <x-input name="password" type="password" label="Password" autocomplete="current-password" required />

        <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm text-ink-muted">
            <input type="checkbox" name="remember" value="1" class="size-[18px] rounded-[5px] border-line-strong accent-accent-strong" @checked(old('remember'))>
            Remember me
        </label>

        <x-button type="submit" class="w-full">Log in</x-button>
    </form>

    <x-slot:footer>
        New to StudyMate?
        <a href="{{ route('register') }}" class="font-medium text-accent-text underline-offset-4 hover:underline">Create an account</a>
    </x-slot:footer>
</x-layout.guest>
