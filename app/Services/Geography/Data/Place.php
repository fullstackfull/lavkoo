<?php

namespace App\Services\Geography\Data;

/** A place of our directory. `id` is ours and never changes; `path` are its parents from the country down, without itself. */
final readonly class Place
{
    /**
     * @param list<array{id: int, level: string, name: string}> $path
     * @param array<string, string> $names by language
     */
    public function __construct(
        public int $id,
        public string $country,
        public string $level,
        public string $name,
        public array $names = [],
        public ?int $parentId = null,
        public array $path = [],
        public bool $isSelectable = true,
        public bool $hasChildren = false,
    ) {
    }
}
