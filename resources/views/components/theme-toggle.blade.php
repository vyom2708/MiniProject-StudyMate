{{-- Light / dark switch; the choice is remembered (localStorage "sm-theme"). --}}
<x-button variant="ghost" square {{ $attributes }}
    x-data
    x-on:click="$store.theme.toggle()"
    x-bind:aria-pressed="$store.theme.dark.toString()"
    x-bind:title="$store.theme.dark ? 'Switch to light theme' : 'Switch to dark theme'">
    <span class="sr-only">Dark theme</span>
    <x-icon name="moon" class="size-[18px] dark:hidden" />
    <x-icon name="sun" class="hidden size-[18px] dark:block" />
</x-button>
