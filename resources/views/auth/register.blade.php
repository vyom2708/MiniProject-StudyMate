<x-layout.guest title="Create account" heading="Create your account" subheading="Start turning your notes into a revision plan.">
    <form method="POST" action="{{ route('register') }}" class="space-y-5" novalidate>
        @csrf

        <x-input name="name" label="Full name" autocomplete="name" required autofocus />
        <x-input name="email" type="email" label="Email address" autocomplete="email" required />
        <x-input name="password" type="password" label="Password" autocomplete="new-password" required
            hint="At least 8 characters, with letters and numbers." />
        <x-input name="password_confirmation" type="password" label="Confirm password" autocomplete="new-password" required />

        <x-button type="submit" class="w-full">Create account</x-button>
    </form>

    <x-slot:footer>
        Already have an account?
        <a href="{{ route('login') }}" class="font-medium text-accent-text underline-offset-4 hover:underline">Log in</a>
    </x-slot:footer>
</x-layout.guest>
