<?php

namespace App\Services\Materials;

use App\Enums\MaterialSource;
use App\Exceptions\TextExtractionException;
use App\Models\Material;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Config as PdfConfig;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;

/**
 * Produces the normalised plain text of a material:
 * - PDF: smalot/pdfparser, page by page;
 * - TXT: the file contents;
 * - pasted text: the raw text stored on the material at creation.
 *
 * Throws TextExtractionException with a student-friendly message when there
 * is no usable text (scanned PDF, encrypted, damaged, empty).
 */
class MaterialTextExtractor
{
    public function __construct(private readonly TextNormalizer $normalizer) {}

    public function extract(Material $material): ExtractionResult
    {
        [$raw, $pageCount] = match ($material->source) {
            MaterialSource::Pdf => $this->readPdf($this->absolutePath($material)),
            MaterialSource::Txt => [$this->readFile($this->absolutePath($material)), null],
            MaterialSource::Paste => [(string) $material->extracted_text, null],
        };

        $text = $this->normalizer->normalize($raw);

        $minLetters = (int) config('studymate.materials.min_readable_letters', 20);
        if ($this->normalizer->letterCount($text) < max(1, $minLetters)) {
            throw $material->source === MaterialSource::Pdf
                ? TextExtractionException::scannedPdf()
                : TextExtractionException::emptyText();
        }

        [$text, $truncated] = $this->normalizer->truncate(
            $text,
            (int) config('studymate.materials.max_extracted_chars', 200000),
        );

        return new ExtractionResult(
            text: $text,
            pageCount: $pageCount,
            wordCount: $this->normalizer->wordCount($text),
            charCount: mb_strlen($text),
            truncated: $truncated,
        );
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function readPdf(string $path): array
    {
        $config = new PdfConfig;
        // Images are never needed for text and are the main memory cost.
        $config->setRetainImageContent(false);

        try {
            $document = (new PdfParser([], $config))->parseFile($path);
            $pages = $document->getPages();

            $texts = [];
            foreach ($pages as $page) {
                $texts[] = $page->getText();
            }
        } catch (Throwable $e) {
            if (str_contains(strtolower($e->getMessage()), 'secured pdf')) {
                throw TextExtractionException::encryptedPdf();
            }

            report($e);

            throw TextExtractionException::unreadablePdf();
        }

        return [implode("\n\n", $texts), count($pages)];
    }

    private function readFile(string $path): string
    {
        $contents = @file_get_contents($path);

        if ($contents === false) {
            throw TextExtractionException::missingFile();
        }

        return $contents;
    }

    private function absolutePath(Material $material): string
    {
        $disk = Storage::disk('local');

        if ($material->file_path === null || ! $disk->exists($material->file_path)) {
            throw TextExtractionException::missingFile();
        }

        return $disk->path($material->file_path);
    }
}
