{{-- Labelled textarea with hint and error. docs/DESIGN.md#form-inputs --}}
@props([
    'name',
    'label',
    'hint' => null,
    'value' => null,
    'clientError' => null,
])

@php
    $id = $attributes->get('id', $name);
    $hasError = $errors->has($name);
@endphp

<div {{ $attributes->only('class') }}>
    <label for="{{ $id }}" class="block text-sm font-medium text-ink">{{ $label }}</label>
    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        aria-describedby="{{ $hint ? "{$id}-hint " : '' }}{{ $id }}-error"
        @if ($hasError) aria-invalid="true" @endif
        @if ($clientError) x-bind:aria-invalid="({{ $clientError }}) ? 'true' : 'false'" @endif
        {{ $attributes->except(['class', 'id'])->class([
            'mt-1.5 block min-h-48 w-full rounded-control border border-line-strong bg-surface px-3.5 py-3 text-[15px] leading-relaxed text-ink placeholder:text-ink-subtle',
            'transition-[border-color,box-shadow] duration-150 ease-calm hover:border-ink-subtle',
            'focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent/20 focus-visible:outline-none',
            'aria-invalid:border-error aria-invalid:focus:ring-error/20',
        ]) }}
    >{{ old($name, $value) }}</textarea>
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1.5 text-xs text-ink-muted">{{ $hint }}</p>
    @endif
    <p id="{{ $id }}-error" class="mt-1.5 text-sm text-error empty:hidden" role="alert"
       @if ($clientError) x-text="{{ $clientError }}" @endif>{{ $errors->first($name) }}</p>
</div>
