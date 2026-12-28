<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Expected extraction failure. The message is written for the student and
 * is stored as the material's error_message.
 */
class TextExtractionException extends RuntimeException
{
    public static function scannedPdf(): self
    {
        return new self('No readable text found (scanned PDF). OCR is not supported yet.');
    }

    public static function encryptedPdf(): self
    {
        return new self('This PDF is password-protected or encrypted. Remove the protection and upload it again.');
    }

    public static function unreadablePdf(): self
    {
        return new self('The PDF could not be read. It may be damaged or use an unsupported format.');
    }

    public static function emptyText(): self
    {
        return new self('No readable text found in this material.');
    }

    public static function missingFile(): self
    {
        return new self('The uploaded file could not be found. Please upload it again.');
    }
}
