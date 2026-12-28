<?php

namespace App\Services\Ai\Prompts;

use App\Exceptions\Ai\AiMalformedOutputException;

/**
 * Small helpers to validate decoded AI JSON. Every failure throws
 * AiMalformedOutputException with a short reason (never the content).
 */
final class Output
{
    /**
     * @param  array<mixed>  $data
     * @return list<mixed>
     */
    public static function list(array $data, string $key, int $min, int $max): array
    {
        $value = $data[$key] ?? null;

        if (! is_array($value) || ! array_is_list($value)) {
            throw new AiMalformedOutputException(detail: "\"{$key}\" is missing or not a list.");
        }

        if (count($value) < $min) {
            throw new AiMalformedOutputException(detail: "\"{$key}\" has ".count($value)." items, expected at least {$min}.");
        }

        if (count($value) > $max) {
            throw new AiMalformedOutputException(detail: "\"{$key}\" has ".count($value)." items, expected at most {$max}.");
        }

        return $value;
    }

    /**
     * Trimmed, whitespace-collapsed single-line string within [1, $max] chars.
     */
    public static function line(mixed $value, string $field, int $max): string
    {
        return self::text($value, $field, $max, singleLine: true);
    }

    public static function text(mixed $value, string $field, int $max, bool $singleLine = false): string
    {
        if (! is_string($value)) {
            throw new AiMalformedOutputException(detail: "\"{$field}\" is not a string.");
        }

        $value = $singleLine
            ? trim((string) preg_replace('/\s+/u', ' ', $value))
            : trim((string) preg_replace('/[ \t]+/u', ' ', $value));

        if ($value === '') {
            throw new AiMalformedOutputException(detail: "\"{$field}\" is empty.");
        }

        if (mb_strlen($value) > $max) {
            throw new AiMalformedOutputException(detail: "\"{$field}\" is longer than {$max} characters.");
        }

        return $value;
    }

    /**
     * Remove case-insensitive duplicates, keeping the first occurrence.
     *
     * @template T
     *
     * @param  list<T>  $items
     * @param  callable(T): string  $key
     * @return list<T>
     */
    public static function unique(array $items, callable $key): array
    {
        $seen = [];
        $out = [];

        foreach ($items as $item) {
            $k = mb_strtolower($key($item));
            if (! isset($seen[$k])) {
                $seen[$k] = true;
                $out[] = $item;
            }
        }

        return $out;
    }
}
