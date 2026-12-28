<?php

namespace Tests\Unit;

use App\Support\PersonName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PersonNameTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function names(): array
    {
        return [
            'all caps' => ['VYOM PATEL', 'Vyom Patel'],
            'all lower' => ['asha patel', 'Asha Patel'],
            'extra whitespace' => ["  vyom \t  patel  ", 'Vyom Patel'],
            'hyphenated caps' => ['MARY-JANE WATSON', 'Mary-Jane Watson'],
            'non-latin caps' => ['ÉLODIE ÇELIK', 'Élodie Çelik'],
            'mixed case kept' => ['Ronan McDonald', 'Ronan McDonald'],
            'particle kept' => ['Anna van der Berg', 'Anna van der Berg'],
            'already proper' => ['Asha Patel', 'Asha Patel'],
        ];
    }

    #[DataProvider('names')]
    public function test_normalizes_to_proper_case(string $input, string $expected): void
    {
        $this->assertSame($expected, PersonName::normalize($input));
        $this->assertSame($expected, PersonName::display($input));
    }

    public function test_first_name_and_initials(): void
    {
        $this->assertSame('Vyom', PersonName::first('VYOM KUMAR PATEL'));
        $this->assertSame('VP', PersonName::initials('vyom kumar patel'));
        $this->assertSame('AR', PersonName::initials('Asha Rao'));
        $this->assertSame('A', PersonName::initials('Asha'));
        $this->assertSame('', PersonName::first(null));
        $this->assertSame('', PersonName::initials(''));
    }
}
