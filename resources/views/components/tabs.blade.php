{{--
    Page sections as tabs (links, so each tab has its own URL and works
    without JavaScript). docs/DESIGN.md#tabs
    <x-tabs label="Material sections" :active="$tab" :tabs="[
        ['key' => 'overview', 'label' => 'Overview', 'href' => '...', 'icon' => 'file-text'],
    ]" />
--}}
@props(['tabs', 'active', 'label' => 'Sections'])

<nav aria-label="{{ $label }}" {{ $attributes->class(['border-b border-line']) }}>
    {{-- On narrow screens the row scrolls sideways; start with the active tab in view. --}}
    <ul class="relative -mb-px flex gap-1 overflow-x-auto [scrollbar-width:none]"
        x-data
        x-init="const a = $el.querySelector('[aria-current]'); if (a && $el.scrollWidth > $el.clientWidth) $el.scrollLeft = a.offsetLeft - ($el.clientWidth - a.offsetWidth) / 2">
        @foreach ($tabs as $item)
            @php($isActive = $item['key'] === $active)
            <li class="shrink-0">
                <a href="{{ $item['href'] }}"
                   @if ($isActive) aria-current="page" @endif
                   @class([
                       'inline-flex min-h-11 items-center gap-2 border-b-2 px-3 text-sm font-medium transition-colors duration-150 ease-calm',
                       'border-accent text-ink' => $isActive,
                       'border-transparent text-ink-muted hover:border-line-strong hover:text-ink' => ! $isActive,
                   ])>
                    @isset($item['icon'])
                        <x-icon :name="$item['icon']" @class(['size-4', 'text-accent-text' => $isActive]) />
                    @endisset
                    {{ $item['label'] }}
                    @if (($item['count'] ?? null) !== null)
                        <span class="rounded-full bg-surface-muted px-1.5 text-xs tabular-nums text-ink-muted">{{ $item['count'] }}</span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>
</nav>
