{{--
    Labelled text input with hint and error. docs/DESIGN.md#form-inputs
    <x-input name="email" type="email" label="Email address" required />
    Pass client-error="expr" to also show an Alpine-side error message.
--}}
@props([
    'name',
    'label',
    'type' => 'text',
    'hint' => null,
    'value' => null,
    'optional' => false,
    'clientError' => null,
])

@php
    $id = $attributes->get('id', $name);
    $hasError = $errors->has($name);
    $describedBy = trim(($hint ? "{$id}-hint " : '')."{$id}-error");
@endphp

<div {{ $attributes->only('class') }}>
    <label for="{{ $id }}" class="flex items-baseline justify-between text-sm font-medium text-ink">
        {{ $label }}
        @if ($optional)<span class="text-xs font-normal text-ink-muted">Optional</span>@endif
    </label>
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="{{ $type }}"
        @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
        aria-describedby="{{ $describedBy }}"
        @if ($hasError) aria-invalid="true" @endif
        @if ($clientError) x-bind:aria-invalid="({{ $clientError }}) ? 'true' : 'false'" @endif
        {{ $attributes->except(['class', 'id'])->class([
            'mt-1.5 block h-11 w-full rounded-control border bg-surface px-3.5 text-[15px] text-ink placeholder:text-ink-subtle',
            'transition-[border-color,box-shadow] duration-150 ease-calm hover:border-ink-subtle',
            'focus:border-accent focus:outline-none focus:ring-3 focus:ring-accent/20 focus-visible:outline-none',
            'aria-invalid:border-error aria-invalid:focus:ring-error/20',
            'border-line-strong',
        ]) }}
    >
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1.5 text-xs text-ink-muted">{{ $hint }}</p>
    @endif
    <p id="{{ $id }}-error" class="mt-1.5 text-sm text-error empty:hidden" role="alert"
       @if ($clientError) x-text="{{ $clientError }}" @endif>{{ $errors->first($name) }}</p>
</div>
