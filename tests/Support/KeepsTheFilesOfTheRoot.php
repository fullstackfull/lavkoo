<?php

namespace Tests\Support;

/**
 * The map of the shop and the rules for robots are written beside the program itself, in both folders a domain may point at, and those files are
 * tracked. What a test wrote there goes when the test is over, or the next commit carries the address of a made-up shop to a server.
 */
trait KeepsTheFilesOfTheRoot
{
    /** @var array<string, array{content: string, mode: int}|null> what stood at each path, null where nothing did */
    private array $filesOfTheRoot = [];

    protected function setUpKeepsTheFilesOfTheRoot(): void
    {
        foreach (['robots.txt', 'sitemap.xml'] as $name) {
            foreach ([base_path($name), public_path($name)] as $path) {
                clearstatcache(true, $path);
                $this->filesOfTheRoot[$path] = is_file($path) ? ['content' => (string) file_get_contents($path), 'mode' => fileperms($path) & 07777] : null;
            }
        }
    }

    protected function tearDownKeepsTheFilesOfTheRoot(): void
    {
        foreach ($this->filesOfTheRoot as $path => $stood) {
            if ($stood === null) {
                @unlink($path);

                continue;
            }
            file_put_contents($path, $stood['content']);
            chmod($path, $stood['mode']);
        }
    }
}
