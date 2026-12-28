{{--
    Toast region. Server flashes: session('toast') = ['type' => 'success'|'error'|'info', 'message' => '...']
    (session('status') is shown as a success toast). From JS: window.toast('Saved.', 'success').
--}}
@php
    $flashed = array_values(array_filter([
        session('toast'),
        session('status') ? ['type' => 'success', 'message' => session('status')] : null,
    ]));
    $icons = ['success' => 'circle-check', 'error' => 'circle-alert', 'info' => 'info'];
    $tones = ['success' => 'text-success', 'error' => 'text-error', 'info' => 'text-info'];
@endphp

<div x-data class="pointer-events-none fixed inset-x-0 bottom-0 z-[60] flex flex-col items-center gap-2 p-4 sm:items-end sm:p-6" aria-live="polite" aria-atomic="false">
    @foreach ($flashed as $toast)
        @php($type = in_array($toast['type'] ?? '', ['success', 'error', 'info'], true) ? $toast['type'] : 'info')
        <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 6000)" x-show="show"
             x-transition:leave="transition duration-150 ease-calm" x-transition:leave-end="translate-y-1 opacity-0"
             class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-card border border-line bg-surface px-4 py-3 shadow-popover"
             role="{{ $type === 'error' ? 'alert' : 'status' }}">
            <x-icon :name="$icons[$type]" @class(['mt-0.5 size-[18px]', $tones[$type]]) />
            <p class="flex-1 text-sm text-ink">{{ $toast['message'] }}</p>
            <button type="button" x-on:click="show = false" class="-m-2 grid size-9 place-items-center rounded-md text-ink-muted hover:text-ink pointer-coarse:size-11">
                <span class="sr-only">Dismiss</span><x-icon name="x" class="size-4" />
            </button>
        </div>
    @endforeach

    <template x-for="toast in $store.toasts.items" :key="toast.id">
        <div x-transition:enter="transition duration-200 ease-calm" x-transition:enter-start="translate-y-1 opacity-0"
             class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-card border border-line bg-surface px-4 py-3 shadow-popover"
             :role="toast.type === 'error' ? 'alert' : 'status'">
            <span class="mt-0.5">
                <x-icon name="circle-check" class="size-[18px] text-success" x-show="toast.type === 'success'" />
                <x-icon name="circle-alert" class="size-[18px] text-error" x-show="toast.type === 'error'" />
                <x-icon name="info" class="size-[18px] text-info" x-show="toast.type !== 'success' && toast.type !== 'error'" />
            </span>
            <p class="flex-1 text-sm text-ink" x-text="toast.message"></p>
            <button type="button" x-on:click="$store.toasts.dismiss(toast.id)" class="-m-2 grid size-9 place-items-center rounded-md text-ink-muted hover:text-ink pointer-coarse:size-11">
                <span class="sr-only">Dismiss</span><x-icon name="x" class="size-4" />
            </button>
        </div>
    </template>
</div>
