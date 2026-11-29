<?php

namespace Tests\Support;

/**
 * Reads the documents of `docs/gcc` the way a person does: start at the hub and follow Markdown links, as far as they go.
 *
 * A register is only a register if somebody reading the canonical documents arrives at it. Two guards ask that question --
 * {@see \Tests\Unit\Ci\DeferredRiskRegisterIsReachableTest} of the deferred risks and
 * {@see \Tests\Unit\Ci\ReuseClassificationIsTheSixClassesTest} of the reuse classification -- and the walk belongs to neither of them.
 *
 * Note for anything that uses it: a walk that reaches EVERYTHING proves nothing, so a test built on this also asks it for a document that
 * nothing links and expects not to find it.
 */
trait WalksTheDocsHub
{
    protected const DOCS = 'docs/gcc';

    protected const HUB = 'README.md';

    /**
     * Every document under `docs/gcc` a reader gets to from the hub by following links, with the document that led to each.
     *
     * @return array<string, string> document => the document that linked it (the hub itself maps to '')
     */
    protected function documentsReachableFromTheHub(): array
    {
        $reached = [self::HUB => ''];
        $queue = [self::HUB];

        while ($queue !== []) {
            $document = array_shift($queue);

            foreach ($this->linksIn(document: $document) as $link) {
                if (!array_key_exists($link, $reached)) {
                    $reached[$link] = $document;
                    $queue[] = $link;
                }
            }
        }

        return $reached;
    }

    /**
     * The documents under `docs/gcc` that a Markdown link in this document points at, as paths relative to `docs/gcc`. A link out of the
     * directory, to a heading, or to a URL is not a document of this hub and is left out.
     *
     * @return list<string>
     */
    protected function linksIn(string $document): array
    {
        $directory = trim(dirname($document), '.');
        $links = [];

        if (preg_match_all('/\]\(([^)\s#]+)/', $this->contentsOf(document: $document), $matches) === 0) {
            return [];
        }

        foreach ($matches[1] as $target) {
            if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $target) === 1) {
                continue;
            }

            $path = $this->normalise(path: ($directory === '' ? '' : $directory . '/') . $target);
            if ($path !== null && is_file($this->repositoryRoot() . '/' . self::DOCS . '/' . $path)) {
                $links[] = $path;
            }
        }

        return array_values(array_unique($links));
    }

    /** The document names a piece of text points at: a Markdown link target or a bare `NAME.md` in backticks or in prose. */
    protected function documentsNamedIn(string $text): array
    {
        preg_match_all('#[A-Za-z0-9_./-]+\.md#', $text, $matches);

        return array_values(array_unique($matches[0]));
    }

    protected function contentsOf(string $document): string
    {
        $path = $this->repositoryRoot() . '/' . self::DOCS . '/' . $document;
        $this->assertFileExists($path, $document . ' is not under ' . self::DOCS);

        return (string) file_get_contents($path);
    }

    protected function repositoryRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    /** The path with `.` and `..` resolved, or null when it climbs out of `docs/gcc` and so is not a document of this hub. */
    private function normalise(string $path): ?string
    {
        $parts = [];

        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part !== '..') {
                $parts[] = $part;

                continue;
            }
            if ($parts === []) {
                return null;
            }
            array_pop($parts);
        }

        return $parts === [] ? null : implode('/', $parts);
    }
}
