<?php

namespace App\Platform\Files\Http\Resources;

use App\Platform\Files\Models\StoredFile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property StoredFile $resource */
class StoredFileResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $file = $this->resource;

        return [
            'id' => $file->ulid,
            'name' => $file->original_name,
            'category' => $file->category,
            'type' => $file->mime,
            'size' => $file->size_bytes,
            'uploaded' => $file->isUploaded(),
            'scan_status' => $file->scan_status->value,
            'has_thumbnail' => $file->thumbnail_path !== null,
            'uploaded_at' => $file->uploaded_at?->toIso8601String(),
        ];
    }
}
