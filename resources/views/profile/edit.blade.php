<x-layout.app title="Profile">
    <x-page-header title="Profile" description="Your name, password and the devices you're signed in on." />

    <div class="mt-8 grid items-start gap-6 lg:grid-cols-[20rem_minmax(0,1fr)]">
        {{-- Summary --}}
        <x-card>
            <div class="flex items-center gap-4">
                <span class="grid size-14 shrink-0 place-items-center rounded-full bg-accent-soft font-serif text-xl font-medium text-accent-text" aria-hidden="true">{{ $user->initials() }}</span>
                <div class="min-w-0">
                    <p class="truncate font-serif text-xl font-medium text-ink">{{ $user->displayName() }}</p>
                    <p class="truncate text-sm text-ink-muted">{{ $user->email }}</p>
                </div>
            </div>
            <dl class="mt-6 space-y-3 border-t border-line pt-5 text-sm">
                <div class="flex items-center justify-between gap-4">
                    <dt class="text-ink-muted">Role</dt>
                    <dd><x-badge :tone="$user->isAdmin() ? 'accent' : 'neutral'">{{ $user->role->label() }}</x-badge></dd>
                </div>
                <div class="flex items-center justify-between gap-4">
                    <dt class="text-ink-muted">Member since</dt>
                    <dd class="text-ink">{{ $user->created_at->format('j M Y') }}</dd>
                </div>
                <div class="flex items-center justify-between gap-4">
                    <dt class="text-ink-muted">Last login</dt>
                    <dd class="text-ink">{{ $user->last_login_at?->diffForHumans() ?? 'Not recorded' }}</dd>
                </div>
            </dl>
        </x-card>

        <div class="space-y-6">
            {{-- Details --}}
            <x-card :padding="false" as="section" aria-labelledby="details-heading">
                <div class="border-b border-line px-5 py-4 sm:px-6">
                    <h2 id="details-heading" class="font-serif text-xl font-medium text-ink">Your details</h2>
                    <p class="mt-1 text-sm text-ink-muted">This is how your name appears across StudyMate.</p>
                </div>
                <form method="POST" action="{{ route('profile.update') }}" class="space-y-5 p-5 sm:p-6" novalidate>
                    @csrf
                    @method('PATCH')
                    <x-input name="name" label="Full name" autocomplete="name" required maxlength="100" :value="$user->displayName()" />
                    <div>
                        <p class="text-sm font-medium text-ink">Email address</p>
                        <p class="mt-1.5 text-[15px] text-ink">{{ $user->email }}</p>
                        <p class="mt-1.5 text-xs text-ink-muted">Your email is your login and can't be changed here.</p>
                    </div>
                    <div class="flex justify-end">
                        <x-button type="submit">Save changes</x-button>
                    </div>
                </form>
            </x-card>

            {{-- Password --}}
            <x-card :padding="false" as="section" aria-labelledby="password-heading">
                <div class="border-b border-line px-5 py-4 sm:px-6">
                    <h2 id="password-heading" class="font-serif text-xl font-medium text-ink">Password</h2>
                    <p class="mt-1 text-sm text-ink-muted">Changing it signs you out on every other device.</p>
                </div>
                <form method="POST" action="{{ route('profile.password') }}" class="space-y-5 p-5 sm:p-6" novalidate>
                    @csrf
                    @method('PUT')
                    <x-input name="current_password" type="password" label="Current password" autocomplete="current-password" required />
                    <x-input name="password" type="password" label="New password" autocomplete="new-password" required
                        hint="At least 8 characters, with letters and numbers." />
                    <x-input name="password_confirmation" type="password" label="Confirm new password" autocomplete="new-password" required />
                    <div class="flex justify-end">
                        <x-button type="submit">Change password</x-button>
                    </div>
                </form>
            </x-card>

            {{-- Devices --}}
            <x-card :padding="false" as="section" aria-labelledby="devices-heading">
                <div class="border-b border-line px-5 py-4 sm:px-6">
                    <h2 id="devices-heading" class="font-serif text-xl font-medium text-ink">Signed-in devices</h2>
                    <p class="mt-1 text-sm text-ink-muted">
                        Signed in on {{ $browserSessions }} {{ Str::plural('browser', $browserSessions) }}
                        and {{ $appSessions }} {{ Str::plural('app', $appSessions) }}.
                    </p>
                </div>
                <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                    <p class="text-sm text-ink-muted">Lost a phone or used a shared computer? Sign out everywhere, including here.</p>
                    <x-button variant="danger-ghost" icon="log-out" class="shrink-0" x-data x-on:click="$dispatch('open-modal', 'logout-all')">
                        Log out all devices
                    </x-button>
                </div>
            </x-card>
        </div>
    </div>

    <x-modal name="logout-all" title="Log out of all devices?"
        description="Every browser and every app signed in to your account will be signed out, including this one. You'll need your password to log in again.">
        <form method="POST" action="{{ route('profile.logout-all') }}" class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            @csrf
            <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'logout-all')">Cancel</x-button>
            <x-button type="submit" variant="danger" icon="log-out">Log out everywhere</x-button>
        </form>
    </x-modal>
</x-layout.app>
