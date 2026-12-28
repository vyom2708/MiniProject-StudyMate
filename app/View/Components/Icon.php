<?php

namespace App\View\Components;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * Inline Lucide icon: <x-icon name="file-text" class="size-5" />.
 * Decorative by default (aria-hidden); pass label="..." for a meaningful one.
 * Icons are listed in resources/icons/lucide.php.
 */
class Icon extends Component
{
    /** @var array<string, string>|null */
    private static ?array $icons = null;

    public function __construct(
        public string $name,
        public ?string $label = null,
        public string $strokeWidth = '1.75',
    ) {}

    public function svg(): string
    {
        self::$icons ??= require resource_path('icons/lucide.php');

        if (! isset(self::$icons[$this->name])) {
            throw new InvalidArgumentException("Unknown icon [{$this->name}]. Add it to resources/icons/lucide.php.");
        }

        return self::$icons[$this->name];
    }

    public function render(): View|Closure|string
    {
        return <<<'BLADE'
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="{{ $strokeWidth }}" stroke-linecap="round" stroke-linejoin="round"
                 {{ $attributes->class(['shrink-0', 'size-5' => ! str_contains((string) $attributes->get('class'), 'size-')]) }}
                 @if ($label) role="img" aria-label="{{ $label }}" @else aria-hidden="true" focusable="false" @endif>{!! $svg() !!}</svg>
            BLADE;
    }
}
