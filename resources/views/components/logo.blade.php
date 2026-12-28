{{-- StudyMate wordmark: the mark + "StudyMate". `compact` keeps the name for screen readers only. --}}
@props(['href' => route('home'), 'compact' => false])

<a href="{{ $href }}" {{ $attributes->class(['inline-flex min-h-11 items-center gap-2.5 rounded-control']) }}>
    <x-logo-mark />
    <span @class(['font-serif text-xl font-medium tracking-tight text-ink', 'sr-only' => $compact])>StudyMate</span>
</a>
