<?php

namespace App\Jobs;

use App\Enums\MaterialStatus;
use App\Exceptions\TextExtractionException;
use App\Models\Material;
use App\Services\Materials\MaterialTextExtractor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Extracts and stores the text of one material:
 * uploaded -> processing -> ready | failed.
 *
 * Runs inline with QUEUE_CONNECTION=sync (the default, no worker needed) and
 * in the background with a real queue (`php artisan queue:work`). It never
 * throws: every failure ends as status "failed" with a readable message, so
 * a sync dispatch can never break the upload request.
 */
class ProcessMaterial implements ShouldQueue
{
    use Queueable;

    /** Extraction is deterministic: retrying would fail the same way. */
    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public Material $material) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('material-'.$this->material->id))->dontRelease()];
    }

    public function handle(MaterialTextExtractor $extractor): void
    {
        $material = $this->material;

        if (! $material->status->isPending()) {
            return; // Already processed (e.g. duplicate dispatch).
        }

        $material->forceFill(['status' => MaterialStatus::Processing, 'error_message' => null])->save();

        try {
            $result = $extractor->extract($material);
        } catch (TextExtractionException $e) {
            $this->markFailed($e->getMessage());

            return;
        } catch (Throwable $e) {
            report($e);
            $this->markFailed('Something went wrong while reading this material. Please try uploading it again.');

            return;
        }

        $material->forceFill([
            'extracted_text' => $result->text,
            'page_count' => $result->pageCount,
            'word_count' => $result->wordCount,
            'char_count' => $result->charCount,
            'is_truncated' => $result->truncated,
            'status' => MaterialStatus::Ready,
            'error_message' => null,
            'processed_at' => now(),
        ])->save();
    }

    /**
     * Called by the queue worker if the job dies outside handle() (timeout,
     * memory). Keeps the material from staying "processing" forever.
     */
    public function failed(?Throwable $e): void
    {
        $this->markFailed('Processing took too long or ran out of memory. Try a smaller file.');
    }

    private function markFailed(string $message): void
    {
        $material = $this->material->fresh();

        if ($material === null) {
            return; // Deleted while processing.
        }

        $material->forceFill([
            'status' => MaterialStatus::Failed,
            'error_message' => $message,
            // Pasted text is kept so nothing the student typed is lost.
            'processed_at' => now(),
        ])->save();
    }
}
