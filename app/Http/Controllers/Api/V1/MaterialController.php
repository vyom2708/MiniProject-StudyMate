<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MaterialStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Materials\ListMaterialsRequest;
use App\Http\Requests\Materials\StoreMaterialRequest;
use App\Http\Requests\Materials\UpdateMaterialRequest;
use App\Http\Resources\MaterialResource;
use App\Models\Material;
use App\Services\Materials\MaterialService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * /api/v1/materials. Ownership is enforced on every {material} route by
 * MaterialPolicy (`can:` middleware): other users' materials are 404.
 */
class MaterialController extends Controller
{
    public function __construct(private readonly MaterialService $materials) {}

    public function index(ListMaterialsRequest $request): JsonResponse
    {
        $page = $this->materials->paginate($request->user(), $request->filters(), $request->perPage());

        return ApiResponse::paginated($page, MaterialResource::class);
    }

    public function store(StoreMaterialRequest $request): JsonResponse
    {
        $material = $request->isUpload()
            ? $this->materials->createFromUpload(
                $request->user(),
                $request->file('file'),
                $request->validated('title'),
                $request->validated('subject'),
            )
            : $this->materials->createFromText(
                $request->user(),
                $request->validated('text'),
                $request->validated('title'),
                $request->validated('subject'),
            );

        $message = match ($material->status) {
            MaterialStatus::Ready => 'Material added.',
            MaterialStatus::Failed => 'Material saved, but its text could not be extracted.',
            default => 'Material added. Text extraction is in progress.',
        };

        return ApiResponse::success($this->detail($material), $message, 201);
    }

    public function show(Material $material): JsonResponse
    {
        return ApiResponse::success($this->detail($material));
    }

    public function text(Material $material): JsonResponse
    {
        if ($material->status !== MaterialStatus::Ready) {
            $message = $material->status === MaterialStatus::Failed
                ? 'Text extraction failed: '.$material->error_message
                : 'The text is not available yet. Try again in a few seconds.';

            return ApiResponse::error($message, 409);
        }

        return ApiResponse::success([
            'material_id' => $material->id,
            'text' => $material->extracted_text,
            'word_count' => $material->word_count,
            'char_count' => $material->char_count,
            'is_truncated' => $material->is_truncated,
        ]);
    }

    public function update(UpdateMaterialRequest $request, Material $material): JsonResponse
    {
        $material = $this->materials->update($material, $request->validated());

        return ApiResponse::success($this->detail($material), 'Material updated.');
    }

    public function destroy(Material $material): JsonResponse
    {
        $this->materials->delete($material);

        return ApiResponse::success(message: 'Material deleted.');
    }

    public function download(Material $material): StreamedResponse|JsonResponse
    {
        if (! $this->materials->fileExists($material)) {
            return ApiResponse::error('This material has no file to download.', 404);
        }

        return $this->materials->download($material);
    }

    /**
     * @return array{material: MaterialResource}
     */
    private function detail(Material $material): array
    {
        return ['material' => (new MaterialResource($material))->withPreview($this->materials->preview($material))];
    }
}
