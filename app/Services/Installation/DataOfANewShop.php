<?php

namespace App\Services\Installation;

/** The file a new shop's tables and first settings are filled from. It is not part of every copy of the shop, so it is looked for before a database is emptied for it. */
final readonly class DataOfANewShop
{
    public function __construct(private ?string $path = null)
    {
    }

    public function isThere(): bool
    {
        $path = $this->path();

        return is_file($path) && is_readable($path) && filesize($path) > 0;
    }

    public function read(): string
    {
        return $this->isThere() ? (string) file_get_contents($this->path()) : throw new \RuntimeException('The data of a new shop is missing.');
    }

    private function path(): string
    {
        return $this->path ?? base_path('installation/backup/database.sql');
    }
}
