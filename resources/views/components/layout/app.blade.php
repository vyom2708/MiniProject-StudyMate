{{--
    Signed-in shell: collapsible sidebar (drawer on mobile) + top bar.
    <x-layout.app title="Materials"> ... </x-layout.app>
--}}
@props(['title' => null])

@php
    $user = auth()->user();
    $main = [
        ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'route' => 'dashboard', 'active' => 'dashboard'],
        ['label' => 'Materials', 'icon' => 'file-text', 'route' => 'materials.index', 'active' => 'materials.*'],
        ['label' => 'Study Lab', 'icon' => 'flask-conical', 'route' => 'study-lab', 'active' => 'study-lab'],
        ['label' => 'Quizzes', 'icon' => 'list-checks', 'route' => 'quizzes.index', 'active' => 'quizzes.*'],
        ['label' => 'Progress', 'icon' => 'chart-line', 'soon' => true],
        ['label' => 'Revision', 'icon' => 'calendar-clock', 'soon' => true],
        ['label' => 'Profile', 'icon' => 'user', 'route' => 'profile.edit', 'active' => 'profile.*'],
    ];
    $admin = $user->isAdmin() ? [
        ['label' => 'Overview', 'icon' => 'shield', 'route' => 'admin.dashboard', 'active' => 'admin.dashboard'],
        ['label' => 'Users', 'icon' => 'users', 'soon' => true],
        ['label' => 'AI usage', 'icon' => 'cpu', 'soon' => true],
    ] : [];
    $home = route($user->isAdmin() ? 'admin.dashboard' : 'dashboard');
    // Names are always shown in proper case (never as typed in ALL CAPS).
    $displayName = $user->displayName();
    $initials = $user->initials();
@endphp

<x-layout.base :title="$title">
    <div x-data="{ drawer: false }" x-on:keydown.escape.window="drawer = false" class="min-h-screen lg:flex">

        {{-- Mobile drawer backdrop --}}
        <div x-show="drawer" x-cloak x-on:click="drawer = false" class="fixed inset-0 z-40 bg-overlay lg:hidden"
             x-transition:enter="transition-opacity duration-200 ease-calm" x-transition:enter-start="opacity-0"
             x-transition:leave="transition-opacity duration-150 ease-calm" x-transition:leave-end="opacity-0"></div>

        {{-- Sidebar: static on desktop (collapsible), off-canvas drawer below lg --}}
        <aside id="sidebar"
               x-bind:data-open="drawer"
               x-trap.inert="drawer && window.innerWidth < 1024"
               class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-line bg-page transition-[translate,width,visibility] duration-200 ease-calm max-lg:invisible max-lg:-translate-x-full max-lg:data-open:visible max-lg:data-open:translate-x-0 lg:sticky lg:top-0 lg:z-40 lg:h-screen lg:w-64 lg:sidebar-collapsed:w-[76px]"
               aria-label="Sidebar">
            {{--
                Header. Expanded: logo + collapse toggle (top right). Collapsed (desktop): only the
                logo mark, which is the expand toggle (shows the panel icon on hover/focus).
                Mobile drawer: logo + close. Display classes sit on plain wrappers so they never
                fight a component's own inline-flex/grid.
            --}}
            <div class="flex h-16 shrink-0 items-center justify-between gap-2 px-4 lg:sidebar-collapsed:justify-center lg:sidebar-collapsed:px-0">
                <div class="lg:sidebar-collapsed:hidden">
                    <x-logo :href="$home" />
                </div>

                <div class="hidden lg:sidebar-collapsed:block">
                    <x-tooltip text="Expand sidebar" side="right">
                        <button type="button" id="sidebar-expand" x-data
                                x-on:click="$store.sidebar.toggle(); $nextTick(() => document.getElementById('sidebar-collapse')?.focus())"
                                aria-controls="sidebar" aria-expanded="false"
                                class="group/expand grid size-11 place-items-center rounded-control text-ink-muted transition-colors duration-150 ease-calm hover:bg-surface-muted hover:text-ink">
                            <x-logo-mark class="group-hover/expand:hidden group-focus-visible/expand:hidden" />
                            <x-icon name="panel-left-open" class="hidden size-5 group-hover/expand:block group-focus-visible/expand:block" />
                            <span class="sr-only">Expand sidebar</span>
                        </button>
                    </x-tooltip>
                </div>

                <div class="hidden lg:block">
                    <div class="lg:sidebar-collapsed:hidden">
                        <x-tooltip text="Collapse sidebar" side="bottom-end">
                            <x-button variant="ghost" square icon="panel-left-close" id="sidebar-collapse" x-data
                                x-on:click="$store.sidebar.toggle(); $nextTick(() => document.getElementById('sidebar-expand')?.focus())"
                                aria-controls="sidebar" aria-expanded="true">
                                <span class="sr-only">Collapse sidebar</span>
                            </x-button>
                        </x-tooltip>
                    </div>
                </div>

                <div class="lg:hidden">
                    <x-button variant="ghost" square icon="x" x-on:click="drawer = false">
                        <span class="sr-only">Close menu</span>
                    </x-button>
                </div>
            </div>

            <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-2" aria-label="Main">
                <div class="space-y-0.5">
                    @foreach ($main as $item)
                        <x-nav-item :icon="$item['icon']" :label="$item['label']" :soon="$item['soon'] ?? false"
                            :href="isset($item['route']) ? route($item['route']) : null"
                            :active="isset($item['active']) && request()->routeIs($item['active'])" />
                    @endforeach
                </div>

                @if ($admin)
                    <div class="space-y-0.5">
                        <p class="px-3 pb-1 text-xs font-medium uppercase tracking-wider text-ink-muted lg:sidebar-collapsed:sr-only">Admin</p>
                        @foreach ($admin as $item)
                            <x-nav-item :icon="$item['icon']" :label="$item['label']" :soon="$item['soon'] ?? false"
                                :href="isset($item['route']) ? route($item['route']) : null"
                                :active="isset($item['active']) && request()->routeIs($item['active'])" />
                        @endforeach
                    </div>
                @endif
            </nav>

            <div class="shrink-0 border-t border-line p-3 lg:hidden">
                <div class="flex items-center gap-3 px-1">
                    <span class="grid size-9 place-items-center rounded-full bg-surface-muted text-sm font-medium text-ink">{{ $initials }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-ink">{{ $displayName }}</p>
                        <p class="truncate text-xs text-ink-muted">{{ $user->email }}</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('logout') }}" class="mt-3">
                    @csrf
                    <x-button type="submit" variant="secondary" icon="log-out" class="w-full">Log out</x-button>
                </form>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            {{-- Top bar --}}
            <header class="sticky top-0 z-30 border-b border-line bg-page/90 backdrop-blur supports-[backdrop-filter]:bg-page/75">
                <div class="flex h-16 items-center gap-2 px-4 sm:px-6 lg:px-8">
                    <x-button variant="ghost" square icon="menu" class="-ml-2 lg:hidden" x-on:click="drawer = true" aria-controls="sidebar" x-bind:aria-expanded="drawer.toString()">
                        <span class="sr-only">Open menu</span>
                    </x-button>
                    <div class="lg:hidden"><x-logo :href="$home" /></div>

                    <div class="ml-auto flex items-center gap-1">
                        <x-theme-toggle />

                        <div x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false" class="relative">
                            <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-haspopup="menu"
                                    class="flex h-11 items-center gap-2 rounded-control pl-1.5 pr-2 text-sm text-ink transition-colors duration-150 hover:bg-surface-muted">
                                <span class="grid size-8 place-items-center rounded-full bg-surface-muted text-xs font-medium">{{ $initials }}</span>
                                <span class="hidden max-w-40 truncate font-medium sm:block">{{ $displayName }}</span>
                                <x-icon name="chevron-down" class="hidden size-4 text-ink-muted sm:block" />
                                <span class="sr-only">Account menu</span>
                            </button>
                            <div x-show="open" x-cloak role="menu"
                                 x-transition:enter="transition duration-150 ease-calm" x-transition:enter-start="-translate-y-1 opacity-0"
                                 x-transition:leave="transition duration-100 ease-calm" x-transition:leave-end="opacity-0"
                                 class="absolute right-0 mt-2 w-64 rounded-card border border-line bg-surface p-1.5 shadow-popover">
                                <div class="px-3 py-2.5">
                                    <p class="truncate text-sm font-medium text-ink">{{ $displayName }}</p>
                                    <p class="truncate text-xs text-ink-muted">{{ $user->email }}</p>
                                    <x-badge :tone="$user->isAdmin() ? 'accent' : 'neutral'" class="mt-2">{{ $user->role->label() }}</x-badge>
                                </div>
                                <div class="my-1 border-t border-line"></div>
                                <a href="{{ route('profile.edit') }}" role="menuitem" class="flex h-10 w-full items-center gap-2.5 rounded-control px-3 text-sm text-ink transition-colors duration-150 hover:bg-surface-muted">
                                    <x-icon name="user" class="size-4 text-ink-muted" /> Profile
                                </a>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" role="menuitem" class="flex h-10 w-full items-center gap-2.5 rounded-control px-3 text-sm text-ink transition-colors duration-150 hover:bg-surface-muted">
                                        <x-icon name="log-out" class="size-4 text-ink-muted" /> Log out
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <main id="main" class="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
                {{ $slot }}
            </main>
        </div>
    </div>
</x-layout.base>
