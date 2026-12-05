<?php

namespace App\Platform\Files;

use App\Platform\Audit\AuditLogger;
use App\Platform\Files\Enums\ScanStatus;
use App\Platform\Files\Jobs\ScanFile;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Files\Scanning\VirusScanner;
use App\Platform\Plans\Entitlements;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use finfo;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;

/**
 * The only way files are stored and read (document 11, Section 9; document 03, Section 7).
 *
 * 1. startUpload(): a row and a short-lived signed URL; the browser sends the bytes straight to the bucket.
 * 2. confirm(): the server checks what really arrived (size, content type by its bytes, extension).
 * 3. ScanFile job: virus scan, then a thumbnail for images. Until clean, only the uploader can open it.
 * 4. downloadUrl(): a signed URL for a few minutes, after canView().
 *
 * Paths are built here from the tenant context; no caller can choose one.
 */
final class FileStorage
{
    public const DISK = 'files';

    public const UPLOAD_MINUTES = 15;

    public const DOWNLOAD_MINUTES = 5;

    public const THUMBNAIL_PIXELS = 320;

    /** A picture larger than this is not decoded: a small file can expand to gigabytes. */
    public const MAX_IMAGE_PIXELS = 40_000_000;

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly VirusScanner $scanner,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{file: StoredFile, url: string, headers: array<string, string>, expires_at: CarbonImmutable}
     */
    public function startUpload(FileCategory $category, string $name, int $size, string $mime, int $userId): array
    {
        $context = $this->tenancy->require();

        if (! $context->isSchool()) {
            throw new LogicException('Files are uploaded in a school.');
        }

        $this->checkStorageLimit($size);

        $school = School::query()->findOrFail($context->schoolId);
        $organization = Organization::query()->findOrFail($context->organizationId);
        $id = strtolower((string) Str::ulid());
        $now = CarbonImmutable::now('UTC');

        $file = new StoredFile([
            'disk' => self::DISK,
            'path' => "org/{$organization->ulid}/school/{$school->ulid}/{$category->key}/{$now->format('Y/m')}/{$id}",
            'original_name' => $this->safeName($name),
            'category' => $category->key,
            'uploaded_by' => $userId,
        ]);
        $file->save();

        $expires = $now->addMinutes(self::UPLOAD_MINUTES);
        // Signing the type and length makes S3 refuse anything else. Not every S3-compatible
        // store enforces them, so confirm() checks again (decision 60).
        $signed = $this->adapter()->temporaryUploadUrl($file->path, $expires, ['ContentType' => $mime, 'ContentLength' => $size]);

        return [
            'file' => $file,
            'url' => $signed['url'],
            'headers' => ['Content-Type' => $mime],
            'expires_at' => $expires,
        ];
    }

    /**
     * Store a file the server made itself (an issued document's PDF). It needs no virus scan:
     * nothing in it came from a browser as a file.
     */
    public function storeGenerated(FileCategory $category, string $name, string $bytes, string $mime, int $userId): StoredFile
    {
        $context = $this->tenancy->require();

        if (! $context->isSchool() || ! $category->allows($mime) || strlen($bytes) > $category->maxBytes) {
            throw new LogicException('This file cannot be stored in that category.');
        }

        $school = School::query()->findOrFail($context->schoolId);
        $organization = Organization::query()->findOrFail($context->organizationId);
        $now = CarbonImmutable::now('UTC');

        $file = new StoredFile([
            'disk' => self::DISK,
            'path' => "org/{$organization->ulid}/school/{$school->ulid}/{$category->key}/{$now->format('Y/m')}/".strtolower((string) Str::ulid()),
            'original_name' => $this->safeName($name),
            'category' => $category->key,
            'uploaded_by' => $userId,
        ]);

        if (! $this->disk()->put($file->path, $bytes, ['ContentType' => $mime])) {
            throw new RuntimeException('The file could not be stored.');
        }

        $file->forceFill([
            'mime' => $mime,
            'size_bytes' => strlen($bytes),
            'checksum' => hash('sha256', $bytes),
            'uploaded_at' => $now,
            'scan_status' => ScanStatus::Clean,
            'scanned_at' => $now,
        ])->save();

        return $file;
    }

    /** The bytes of a stored file of this school's, for the server's own use (drawing a document again). */
    public function contents(StoredFile $file): string
    {
        if (! $file->isUploaded() || $file->scan_status === ScanStatus::Infected) {
            throw new LogicException('This file has nothing to read.');
        }

        return (string) $this->disk()->get($file->path);
    }

    /**
     * A clean picture of this school's, by its public ID, as a data URI to put inside a document
     * (decision 71). Null for anything else: another school's file, a non-picture, or one too large.
     */
    public function inlineImage(string $ulid): ?string
    {
        $file = StoredFile::query()->where('ulid', $ulid)->first();

        if ($file === null || ! $file->isScannedClean() || $file->mime === null
            || ! in_array($file->mime, ['image/jpeg', 'image/png', 'image/webp'], true) || (int) $file->size_bytes > 2_000_000) {
            return null;
        }

        return 'data:'.$file->mime.';base64,'.base64_encode((string) $this->disk()->get($file->path));
    }

    /** Check what really arrived in the bucket. A file that breaks the rules is removed. */
    public function confirm(StoredFile $file): StoredFile
    {
        if ($file->isUploaded()) {
            return $file;
        }

        $category = FileCategories::get($file->category);
        $disk = $this->disk();

        if (! $disk->exists($file->path)) {
            throw ValidationException::withMessages(['file' => __('files.not_uploaded')]);
        }

        $size = $disk->size($file->path);

        if ($size > $category->maxBytes || $size === 0) {
            $this->discard($file);
            throw ValidationException::withMessages(['file' => __('files.too_large', ['size' => $this->megabytes($category->maxBytes)])]);
        }

        [$mime, $checksum] = $this->inspect($file->path);

        if (! $category->allows($mime) || ! $category->allowsName($mime, $file->original_name)) {
            $this->discard($file);
            throw ValidationException::withMessages(['file' => __('files.wrong_type')]);
        }

        $file->forceFill([
            'mime' => $mime,
            'size_bytes' => $size,
            'checksum' => $checksum,
            'uploaded_at' => CarbonImmutable::now('UTC'),
        ])->save();

        ScanFile::dispatch($file->id);

        return $file->refresh();
    }

    /** Run by the ScanFile job. */
    public function scan(StoredFile $file): void
    {
        if (! $file->isUploaded() || $file->scan_status !== ScanStatus::Pending) {
            return;
        }

        $stream = $this->disk()->readStream($file->path) ?? throw new RuntimeException("File {$file->ulid} cannot be read.");

        try {
            $result = $this->scanner->scan($stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($result->infected) {
            $this->disk()->delete($file->path);
            $file->forceFill(['scan_status' => ScanStatus::Infected, 'scanned_at' => CarbonImmutable::now('UTC')])->save();
            Log::warning('Uploaded file was infected and has been removed.', ['file' => $file->ulid, 'signature' => $result->signature]);
            $this->audit->record('file.infected', $file, new: ['signature' => (string) $result->signature], label: $file->original_name);

            return;
        }

        $file->forceFill(['scan_status' => ScanStatus::Clean, 'scanned_at' => CarbonImmutable::now('UTC')])->save();

        $category = FileCategories::get($file->category);
        if ($category->thumbnails && $file->mime !== null && $category->isImage($file->mime)) {
            $this->makeThumbnail($file);
        }
    }

    /** The uploader sees their own file at once; anyone else only when it is clean and the owning record allows it. */
    public function canView(StoredFile $file, int $userId): bool
    {
        if (! $file->isUploaded() || $file->scan_status === ScanStatus::Infected) {
            return false;
        }

        if ($file->uploaded_by === $userId) {
            return true;
        }

        $owner = $file->owner_type !== null ? $file->owner : null;

        return $file->isScannedClean() && $owner !== null && Gate::allows('view', $owner);
    }

    /** @return array{url: string, expires_at: CarbonImmutable} */
    public function downloadUrl(StoredFile $file, bool $thumbnail = false): array
    {
        $path = $thumbnail ? $file->thumbnail_path : $file->path;

        if ($path === null || ! $file->isUploaded() || $file->scan_status === ScanStatus::Infected) {
            throw new LogicException('This file has nothing to download.');
        }

        $expires = CarbonImmutable::now('UTC')->addMinutes(self::DOWNLOAD_MINUTES);
        $mime = $thumbnail ? 'image/webp' : (string) $file->mime;
        // Pictures and PDFs open in the browser; anything else is saved.
        $inline = str_starts_with($mime, 'image/') || $mime === 'application/pdf';
        $name = rawurlencode($file->original_name);

        $url = $this->adapter()->temporaryUrl($path, $expires, [
            'ResponseContentType' => $mime,
            'ResponseContentDisposition' => ($inline ? 'inline' : 'attachment')."; filename*=UTF-8''{$name}",
        ]);

        return ['url' => $url, 'expires_at' => $expires];
    }

    /** Give the file to the record it belongs to. From then on, that record's policy decides who sees it. */
    public function attach(StoredFile $file, Model $owner): StoredFile
    {
        $file->forceFill(['owner_type' => $owner->getMorphClass(), 'owner_id' => $owner->getKey()])->save();

        return $file;
    }

    /** Bytes stored: the whole organization in organization scope, one school in school scope. */
    public function usedBytes(): int
    {
        return (int) StoredFile::query()->whereNotNull('uploaded_at')->where('scan_status', '<>', ScanStatus::Infected->value)->sum('size_bytes');
    }

    /**
     * The plan's storage limit covers the whole organization, with this file (decision 73).
     * Files the server makes itself (issued documents) are not refused: a school must always
     * be able to issue a receipt.
     */
    private function checkStorageLimit(int $size): void
    {
        $entitlements = app(Entitlements::class);
        $limitGb = $entitlements->limit('storage_gb');

        if ($limitGb === null) {
            return;
        }

        if ($entitlements->organizationStorageBytes() + $size > $limitGb * 1024 ** 3) {
            throw ValidationException::withMessages(['size' => __('files.storage_full', ['limit' => $limitGb])]);
        }
    }

    /*
    | Files that belong to no school: a sign-up's documents, before the organization exists
    | (decision 74). The caller keeps its own row; FileStorage still names the path, signs
    | the upload, checks what arrived, scans it and serves it.
    */

    /**
     * @return array{path: string, url: string, headers: array<string, string>, expires_at: CarbonImmutable}
     */
    public function startLooseUpload(string $area, string $owner, string $mime, int $size): array
    {
        if (preg_match('/^[a-z_]+$/', $area) !== 1 || preg_match('/^[0-9a-z]+$/i', $owner) !== 1) {
            throw new LogicException('A loose file needs a plain area and owner.');
        }

        $now = CarbonImmutable::now('UTC');
        $path = "platform/{$area}/".strtolower($owner).'/'.$now->format('Y/m').'/'.strtolower((string) Str::ulid());
        $expires = $now->addMinutes(self::UPLOAD_MINUTES);
        $signed = $this->adapter()->temporaryUploadUrl($path, $expires, ['ContentType' => $mime, 'ContentLength' => $size]);

        return ['path' => $path, 'url' => $signed['url'], 'headers' => ['Content-Type' => $mime], 'expires_at' => $expires];
    }

    /**
     * Check what arrived for a loose upload against the category's rules. A file that breaks
     * them is removed.
     *
     * @return array{mime: string, size: int, checksum: string}
     */
    public function confirmLoose(FileCategory $category, string $path, string $name): array
    {
        $disk = $this->disk();

        if (! $disk->exists($path)) {
            throw ValidationException::withMessages(['file' => __('files.not_uploaded')]);
        }

        $size = $disk->size($path);

        if ($size > $category->maxBytes || $size === 0) {
            $disk->delete($path);
            throw ValidationException::withMessages(['file' => __('files.too_large', ['size' => $this->megabytes($category->maxBytes)])]);
        }

        [$mime, $checksum] = $this->inspect($path);

        if (! $category->allows($mime) || ! $category->allowsName($mime, $name)) {
            $disk->delete($path);
            throw ValidationException::withMessages(['file' => __('files.wrong_type')]);
        }

        return ['mime' => $mime, 'size' => $size, 'checksum' => $checksum];
    }

    /**
     * Scan a loose file. An infected one is removed from the bucket.
     *
     * @return bool whether the file is clean
     */
    public function scanLoose(string $path): bool
    {
        $stream = $this->disk()->readStream($path) ?? throw new RuntimeException("{$path} cannot be read.");

        try {
            $result = $this->scanner->scan($stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($result->infected) {
            $this->disk()->delete($path);
            Log::warning('An uploaded file outside any school was infected and has been removed.', ['path' => $path, 'signature' => $result->signature]);

            return false;
        }

        return true;
    }

    /** @return array{url: string, expires_at: CarbonImmutable} */
    public function looseDownloadUrl(string $path, string $mime, string $name): array
    {
        $expires = CarbonImmutable::now('UTC')->addMinutes(self::DOWNLOAD_MINUTES);
        $inline = str_starts_with($mime, 'image/') || $mime === 'application/pdf';

        $url = $this->adapter()->temporaryUrl($path, $expires, [
            'ResponseContentType' => $mime,
            'ResponseContentDisposition' => ($inline ? 'inline' : 'attachment')."; filename*=UTF-8''".rawurlencode($this->safeName($name)),
        ]);

        return ['url' => $url, 'expires_at' => $expires];
    }

    public function deleteLoose(string $path): void
    {
        if (! str_starts_with($path, 'platform/')) {
            throw new LogicException('Only loose files are deleted this way.');
        }

        $this->disk()->delete($path);
    }

    /** A file name safe to keep and show. */
    public function cleanName(string $name): string
    {
        return $this->safeName($name);
    }

    /** Remove uploads that were started and never confirmed. */
    public function pruneAbandoned(CarbonImmutable $before): int
    {
        $count = 0;

        StoredFile::query()->whereNull('uploaded_at')->where('created_at', '<', $before)
            ->orderBy('id')->each(function (StoredFile $file) use (&$count): void {
                $this->discard($file);
                $count++;
            });

        return $count;
    }

    private function discard(StoredFile $file): void
    {
        $this->disk()->delete(array_filter([$file->path, $file->thumbnail_path]));
        $file->delete();
    }

    /**
     * Read the stored bytes once: the real content type, from the bytes, and a SHA-256.
     *
     * @return array{0: string, 1: string}
     */
    private function inspect(string $path): array
    {
        $source = $this->disk()->readStream($path) ?? throw new RuntimeException("{$path} cannot be read.");
        $temporary = tempnam(sys_get_temp_dir(), 'vm-upload-') ?: throw new RuntimeException('No temporary file.');
        $copy = fopen($temporary, 'wb') ?: throw new RuntimeException('No temporary file.');

        try {
            $hash = hash_init('sha256');
            while (! feof($source)) {
                $chunk = (string) fread($source, 1 << 16);
                hash_update($hash, $chunk);
                fwrite($copy, $chunk);
            }
            fflush($copy);

            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporary);

            return [is_string($mime) ? $mime : 'application/octet-stream', hash_final($hash)];
        } finally {
            fclose($source);
            fclose($copy);
            @unlink($temporary);
        }
    }

    /** A thumbnail for lists and ID cards. Re-encoding also drops EXIF data such as GPS position. */
    private function makeThumbnail(StoredFile $file): void
    {
        $bytes = $this->disk()->get($file->path) ?? '';
        $info = @getimagesizefromstring($bytes);

        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_IMAGE_PIXELS) {
            return;
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return;
        }

        $scale = min(1, self::THUMBNAIL_PIXELS / max($info[0], $info[1]));
        $thumb = imagescale($image, max(1, (int) round($info[0] * $scale)), max(1, (int) round($info[1] * $scale)));
        imagedestroy($image);

        if ($thumb === false) {
            return;
        }

        ob_start();
        imagewebp($thumb, null, 80);
        $encoded = (string) ob_get_clean();
        imagedestroy($thumb);

        $path = $file->path.'-thumb.webp';
        $this->disk()->put($path, $encoded, ['ContentType' => 'image/webp']);
        $file->forceFill(['thumbnail_path' => $path])->save();
    }

    private function safeName(string $name): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', ' ', basename($name)) ?? '');

        return mb_substr($name === '' ? 'file' : $name, -200);
    }

    private function megabytes(int $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / 1048576, 1), '0'), '.').' MB';
    }

    private function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    private function adapter(): AwsS3V3Adapter
    {
        $disk = $this->disk();

        if (! $disk instanceof AwsS3V3Adapter) {
            throw new LogicException('The files disk must be S3-compatible.');
        }

        return $disk;
    }
}
