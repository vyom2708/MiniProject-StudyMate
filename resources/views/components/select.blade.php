{{--
    Labelled native select. docs/DESIGN.md#form-inputs
    <x-select name="status" label="Status" :options="['ready' => 'Ready']" placeholder="All statuses" />
--}}
@props([
    'name',
    'label',
    'options' => [],
    'selected' => null,
    'placeholder' => null,
    'hideLabel' => false,
])

@php($id = $attributes->get('id', $name))

<div {{ $attributes->only('class') }}>
    <label for="{{ $id }}" @class(['block text-sm font-medium text-ink', 'sr-only' => $hideLabel])>{{ $label }}</label>
    <div @class(['relative', 'mt-1.5' => ! $hideLabel])>
        <select id="{{ $id }}" name="{{ $name }}"
            {{ $attributes->except(['class', 'id'])->class([
                'block h-11 w-full appearance-none rounded-control border border-line-strong bg-surface pl-3.5 pr-10 text-[15px] text-ink',
                'transition-[border-color,box-shadow] duration-150 ease-calm hover:border-ink-subtle',
                'focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent/20 focus-visible:outline-none',
            ]) }}>
            @if ($placeholder !== null)
                <option value="">{{ $placeholder }}</option>
            @endif
            @foreach ($options as $value => $text)
                <option value="{{ $value }}" @selected((string) $selected === (string) $value)>{{ $text }}</option>
            @endforeach
        </select>
        <x-icon name="chevron-down" class="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-ink-muted" />
    </div>
</div>
