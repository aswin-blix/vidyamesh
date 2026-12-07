<?php

namespace App\Platform\Search;

/** One record found, as the search box shows it, and the screen it opens (a route name and its parameters). */
final readonly class SearchHit
{
    /** @param  array<string, string>  $params */
    public function __construct(
        public string $id,
        public string $title,
        public ?string $subtitle,
        public string $route,
        public array $params,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['id' => $this->id, 'title' => $this->title, 'subtitle' => $this->subtitle, 'route' => ['name' => $this->route, 'params' => $this->params]];
    }
}
