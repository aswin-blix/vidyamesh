<?php

namespace App\Platform\Files;

/**
 * A kind of file a module accepts: which types, how large, who may upload it, and
 * whether images get a thumbnail. Modules declare them with FileCategories::define().
 */
final readonly class FileCategory
{
    /**
     * @param  array<string, list<string>>  $types  real content type => allowed file name extensions
     * @param  ?string  $uploadPermission  permission needed to upload; null for any member here
     * @param  bool  $serverOnly  only the server stores files of this kind (issued documents); browsers may not upload them
     */
    public function __construct(
        public string $key,
        public array $types,
        public int $maxBytes,
        public ?string $uploadPermission = null,
        public bool $thumbnails = false,
        public bool $serverOnly = false,
    ) {}

    public function allows(string $mime): bool
    {
        return array_key_exists($mime, $this->types);
    }

    public function allowsName(string $mime, string $name): bool
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return in_array($extension, $this->types[$mime] ?? [], true);
    }

    public function isImage(string $mime): bool
    {
        return in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true);
    }
}
