<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Proper-case handling for people's names.
 *
 * A name typed entirely in capitals or entirely in lower case ("VYOM PATEL",
 * "asha patel") is converted with Str::title. A name that already mixes cases
 * ("McDonald", "van der Berg", "O'Neil") is left as the person wrote it, because
 * title-casing it would break it ("Mcdonald", "Van Der Berg").
 */
final class PersonName
{
    /**
     * Clean a name for storing: trim, collapse whitespace, fix all-caps / all-lower.
     */
    public static function normalize(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        return self::properCase($name);
    }

    /**
     * The name as it should be shown anywhere in the UI.
     */
    public static function display(?string $name): string
    {
        return self::normalize((string) $name);
    }

    /**
     * First word of the display name, for greetings ("Hi, Vyom").
     */
    public static function first(?string $name): string
    {
        $display = self::display($name);

        return $display === '' ? '' : explode(' ', $display, 2)[0];
    }

    /**
     * One or two initials for the avatar ("Vyom Patel" -> "VP").
     */
    public static function initials(?string $name): string
    {
        $parts = array_values(array_filter(explode(' ', self::display($name))));

        if ($parts === []) {
            return '';
        }

        // First and last name ("Vyom Kumar Patel" → "VP"), the usual avatar convention.
        $picked = count($parts) > 1 ? [$parts[0], $parts[count($parts) - 1]] : [$parts[0]];

        return implode('', array_map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)), $picked));
    }

    private static function properCase(string $name): string
    {
        $isAllUpper = $name === mb_strtoupper($name);
        $isAllLower = $name === mb_strtolower($name);

        return $isAllUpper || $isAllLower ? Str::title(mb_strtolower($name)) : $name;
    }
}
