<?php

namespace App\Services\Materials;

use App\Enums\MaterialSource;
use App\Enums\MaterialStatus;
use App\Jobs\ProcessMaterial;
use App\Models\Material;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Study-material use cases shared by the website and the REST API.
 * Every method works on the given user's own materials only.
 */
class MaterialService
{
    private const DISK = 'local';

    /**
     * Newest first, optionally filtered.
     *
     * @param  array{search?: ?string, subject?: ?string, status?: ?string}  $filters
     * @return LengthAwarePaginator<int, Material>
     */
    public function paginate(User $user, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return $user->materials()
            ->select(Material::LIST_COLUMNS)
            ->when($search !== '', function ($query) use ($search) {
                // "!" is the LIKE escape character (works on MySQL and SQLite),
                // so % and _ typed by the user are matched literally.
                $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';

                $query->where(fn ($q) => $q
                    ->whereRaw("title LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("subject LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("original_name LIKE ? ESCAPE '!'", [$pattern]));
            })
            ->when($filters['subject'] ?? null, fn ($query, $subject) => $query->where('subject', $subject))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest()
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return Collection<int, Material>
     */
    public function recent(User $user, int $limit = 5): Collection
    {
        return $user->materials()->select(Material::LIST_COLUMNS)->latest()->orderByDesc('id')->limit($limit)->get();
    }

    /**
     * Distinct subjects of the user's materials, for filters and suggestions.
     *
     * @return list<string>
     */
    public function subjects(User $user): array
    {
        return $user->materials()
            ->distinct()
            ->orderBy('subject')
            ->pluck('subject')
            ->values()
            ->all();
    }

    public function hasReachedLimit(User $user): bool
    {
        $max = config('studymate.materials.max_per_user');

        return $max !== null && $user->materials()->count() >= $max;
    }

    /**
     * Store an uploaded PDF/TXT privately and queue its text extraction.
     * The file name on disk is random; the client's name is kept only for
     * the download header.
     */
    public function createFromUpload(User $user, UploadedFile $file, ?string $title, string $subject): Material
    {
        $source = MaterialSource::fromExtension($file->getClientOriginalExtension());
        $directory = 'materials/'.$user->id;
        $filename = Str::random(40).'.'.$source->extension();

        $path = $file->storeAs($directory, $filename, self::DISK);

        if ($path === false) {
            throw new \RuntimeException('The file could not be stored.');
        }

        $originalName = $this->cleanFileName($file->getClientOriginalName());

        try {
            $material = DB::transaction(fn () => $user->materials()->create([
                'title' => $title ?: $this->titleFromFileName($originalName),
                'subject' => $subject,
                'source' => $source,
                'file_path' => $path,
                'original_name' => $originalName,
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]));
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($path);

            throw $e;
        }

        return $this->process($material);
    }

    /**
     * A material made from pasted text. The raw text is stored on the row and
     * normalised by the same job as file uploads.
     */
    public function createFromText(User $user, string $text, string $title, string $subject): Material
    {
        $material = $user->materials()->create([
            'title' => $title,
            'subject' => $subject,
            'source' => MaterialSource::Paste,
            'mime' => 'text/plain',
            'size' => strlen($text),
            'extracted_text' => $text,
        ]);

        return $this->process($material);
    }

    /**
     * @param  array{title?: string, subject?: string}  $data
     */
    public function update(Material $material, array $data): Material
    {
        $material->update(array_intersect_key($data, array_flip(['title', 'subject'])));

        return $material;
    }

    /**
     * Delete the row first (inside a transaction), then the file. A file
     * left behind by a failed delete is harmless; a row without its file
     * would not be.
     */
    public function delete(Material $material): void
    {
        $path = $material->file_path;

        DB::transaction(fn () => $material->delete());

        if ($path !== null) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /**
     * First characters of the extracted text, for previews.
     */
    public function preview(Material $material, ?int $chars = null): ?string
    {
        if ($material->status === MaterialStatus::Ready && $material->extracted_text !== null) {
            return Str::limit($material->extracted_text, $chars ?? config('studymate.materials.preview_chars', 600));
        }

        return null;
    }

    public function fileExists(Material $material): bool
    {
        return $material->file_path !== null && Storage::disk(self::DISK)->exists($material->file_path);
    }

    /**
     * Stream the private file as an attachment. Call fileExists() first.
     */
    public function download(Material $material): StreamedResponse
    {
        return Storage::disk(self::DISK)->download($material->file_path, $material->downloadName(), [
            'Content-Type' => $material->source === MaterialSource::Pdf ? 'application/pdf' : 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Current status of some of the user's materials (website auto-refresh).
     *
     * @param  list<int>  $ids
     * @return array<int, string> id => status
     */
    public function statuses(User $user, array $ids): array
    {
        return $user->materials()
            ->whereIn('id', array_slice($ids, 0, 100))
            ->pluck('status', 'id')
            ->map(fn ($status) => $status instanceof MaterialStatus ? $status->value : (string) $status)
            ->all();
    }

    private function process(Material $material): Material
    {
        ProcessMaterial::dispatch($material);

        // With the sync queue the job has already run; reload its result.
        return $material->refresh();
    }

    private function cleanFileName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $name);

        return Str::limit(trim($name), 200, '') ?: 'file';
    }

    private function titleFromFileName(string $name): string
    {
        $title = trim((string) preg_replace('/[_\-]+/', ' ', pathinfo($name, PATHINFO_FILENAME)));

        return Str::limit($title !== '' ? $title : 'Untitled material', 150, '');
    }
}
