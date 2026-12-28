<?php

namespace App\Enums;

/**
 * Where a material's text comes from.
 */
enum MaterialSource: string
{
    case Pdf = 'pdf';
    case Txt = 'txt';
    case Paste = 'paste';

    public function label(): string
    {
        return match ($this) {
            self::Pdf => 'PDF',
            self::Txt => 'Text file',
            self::Paste => 'Pasted text',
        };
    }

    public function hasFile(): bool
    {
        return $this !== self::Paste;
    }

    /**
     * The extension a stored file gets. Always server-chosen, never the
     * client's file name.
     */
    public function extension(): ?string
    {
        return match ($this) {
            self::Pdf => 'pdf',
            self::Txt => 'txt',
            self::Paste => null,
        };
    }

    public static function fromExtension(string $extension): self
    {
        return match (strtolower($extension)) {
            'pdf' => self::Pdf,
            'txt' => self::Txt,
        };
    }
}
