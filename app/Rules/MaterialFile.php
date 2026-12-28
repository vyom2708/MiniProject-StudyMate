<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * An uploaded study material must have an allowed extension AND content that
 * really is of that type (MIME sniffed from the bytes, not the client's
 * Content-Type). A renamed .exe or an image called notes.pdf is rejected.
 */
class MaterialFile implements ValidationRule
{
    /**
     * Real MIME types accepted per extension. A trailing "*" matches a family.
     *
     * @var array<string, list<string>>
     */
    private const MIME_TYPES = [
        'pdf' => ['application/pdf', 'application/x-pdf'],
        'txt' => ['text/*'],
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return; // The "file" rule reports this.
        }

        $allowed = array_values(array_intersect(
            config('studymate.materials.allowed_types', ['pdf', 'txt']),
            array_keys(self::MIME_TYPES),
        ));
        $extension = strtolower($value->getClientOriginalExtension());

        if (! in_array($extension, $allowed, true)) {
            $fail('Only '.$this->humanList($allowed).' files are allowed.');

            return;
        }

        if ($value->getSize() === 0) {
            $fail('The file is empty.');

            return;
        }

        $mime = strtolower((string) $value->getMimeType());

        if (! $this->mimeMatches($mime, self::MIME_TYPES[$extension])) {
            $fail('The file content does not match its .'.$extension.' extension.');
        }
    }

    /**
     * @param  list<string>  $patterns
     */
    private function mimeMatches(string $mime, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (str_ends_with($pattern, '*') ? str_starts_with($mime, rtrim($pattern, '*')) : $mime === $pattern) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $types
     */
    private function humanList(array $types): string
    {
        $upper = array_map('strtoupper', $types);

        return count($upper) > 1
            ? implode(', ', array_slice($upper, 0, -1)).' and '.end($upper)
            : ($upper[0] ?? 'supported');
    }
}
