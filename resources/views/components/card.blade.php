{{-- Surface with a hairline border. docs/DESIGN.md#cards --}}
@props(['padding' => true, 'as' => 'div'])

<{{ $as }} {{ $attributes->class(['rounded-card border border-line bg-surface', 'p-5 sm:p-6' => $padding]) }}>
    {{ $slot }}
</{{ $as }}>
