<?php

namespace Tests\Support;

/**
 * The map and the robots file stand in the root of the program and in its public folder, and both are part of the repository. Whoever tests what writes
 * them remembers them first and gives them back, with the rights they had, or the addresses of a test travel to a server with the next commit.
 */
trait GivesTheRootItsFilesBack
{
    /** @var array<string, array{content: string, rights: int}|null> path => what stood there, or null for nothing */
    private array $filesOfTheRoot = [];

    private function rememberTheFilesOfTheRoot(): void
    {
        foreach (['robots.txt', 'sitemap.xml', 'public/robots.txt', 'public/sitemap.xml'] as $name) {
            $path = base_path($name);
            $this->filesOfTheRoot[$path] = is_file($path) ? ['content' => (string) file_get_contents($path), 'rights' => fileperms($path) & 0777] : null;
        }
    }

    private function giveTheRootItsFilesBack(): void
    {
        foreach ($this->filesOfTheRoot as $path => $before) {
            if ($before === null) {
                @unlink($path);
                continue;
            }
            file_put_contents($path, $before['content']);
            chmod($path, $before['rights']);
        }
        $this->filesOfTheRoot = [];
    }
}
