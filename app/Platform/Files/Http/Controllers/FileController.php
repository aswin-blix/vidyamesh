<?php

namespace App\Platform\Files\Http\Controllers;

use App\Platform\Files\FileStorage;
use App\Platform\Files\Http\Requests\StartUploadRequest;
use App\Platform\Files\Http\Resources\StoredFileResource;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Upload: POST /files (signed URL), the browser PUTs the bytes, POST /files/{id}/confirm.
 * Read: GET /files/{id}, GET /files/{id}/download.
 */
class FileController
{
    public function __construct(private readonly FileStorage $storage, private readonly Tenancy $tenancy) {}

    public function store(StartUploadRequest $request): JsonResponse
    {
        abort_unless($this->tenancy->require()->isSchool(), 404);

        $upload = $this->storage->startUpload(
            $request->category(),
            (string) $request->input('name'),
            $request->integer('size'),
            (string) $request->input('type'),
            $this->userId(),
        );

        return (new StoredFileResource($upload['file']))->additional(['upload' => [
            'url' => $upload['url'],
            'method' => 'PUT',
            'headers' => $upload['headers'],
            'expires_at' => $upload['expires_at']->toIso8601String(),
        ]])->response()->setStatusCode(201);
    }

    public function confirm(StoredFile $file): StoredFileResource
    {
        // Only the uploader finishes an upload; for anyone else it does not exist.
        abort_unless($file->uploaded_by === $this->userId(), 404);

        return new StoredFileResource($this->storage->confirm($file));
    }

    public function show(StoredFile $file): StoredFileResource
    {
        abort_unless($this->storage->canView($file, $this->userId()), 404);

        return new StoredFileResource($file);
    }

    public function download(Request $request, StoredFile $file): JsonResponse
    {
        abort_unless($this->storage->canView($file, $this->userId()), 404);

        $thumbnail = $request->query('variant') === 'thumbnail';
        abort_if($thumbnail && $file->thumbnail_path === null, 404);

        $signed = $this->storage->downloadUrl($file, $thumbnail);

        return response()->json(['data' => ['url' => $signed['url'], 'expires_at' => $signed['expires_at']->toIso8601String()]]);
    }

    private function userId(): int
    {
        return (int) $this->tenancy->require()->userId;
    }
}
