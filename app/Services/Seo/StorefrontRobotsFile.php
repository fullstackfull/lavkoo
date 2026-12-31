<?php

namespace App\Services\Seo;

use App\Services\Storefront\StorefrontPathPrefix;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontUrl;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\File;

/**
 * The one `/robots.txt` this host serves, and the markets it has to speak for (A1-V2).
 *
 * By the robots standard ONE HOST serves ONE `/robots.txt`, and the six markets are path prefixes on one host, so a robots file per market
 * is not a thing that can exist here. What can is one file that names every market's paths -- which is what this composes.
 *
 * **It owns two kinds of line and nothing else.**
 *
 * `Sitemap:`. The panel publishes a platform sitemap and, with storefronts on, one file per live market; the per-market names carry the
 * generation stamp (`sitemap-<stamp>-kw.xml`), which is known only inside the generating call and recorded nowhere. An operator therefore
 * cannot maintain these lines by hand and the file's existing ones are stale by construction -- the file this repository ships ends
 * `Sitemap: http://127.0.0.1:8000/sitemap.xml`, a localhost address no crawler can fetch. So the generator takes the directive over
 * completely: every `Sitemap:` line is dropped and the ones for the files actually published are written. That is a deliberate choice to
 * overwrite an operator's own line, and it is the only directive treated that way.
 *
 * `Disallow:` under a market's path. The path prefix middleware takes a market's segment off the front and lets the router match the rest
 * against the routes it already has, with no inbound list of what may be reached -- so once `gcc.storefronts.paths` is on, everything the
 * root serves is served under every active market's path as well, the panel's own login included. A file that disallows `/login/admin/`
 * therefore leaves that same screen crawlable at `/ae/login/admin/`. Each market's path mirrors whatever the root disallows, read off the
 * file rather than listed here, so a line the operator adds tomorrow is mirrored without this class being told about it.
 *
 * Everything else in the file is the operator's and is passed through untouched. The generated lines live inside a marked block, so
 * regenerating replaces them instead of stacking a second copy, and an operator reading the file can see which lines are not theirs.
 *
 * While the markets are switched off, or their paths are, there are no mirrors and no per-market sitemaps, so the file says exactly what it
 * says today.
 */
#[Singleton]
final class StorefrontRobotsFile
{
    public const BLOCK_OPENS = '# >>> generated for the markets this installation serves - do not edit inside this block';

    public const BLOCK_CLOSES = '# <<< generated';

    /** The file every writer of it uses: the panel's editor, the installer, and this. One definition, because three copies is how three writers come to edit two files. */
    public static function path(): string
    {
        return DOMAIN_POINTED_DIRECTORY == 'public' ? public_path('robots.txt') : base_path('robots.txt');
    }

    /**
     * Rewrites the file in place, keeping the operator's own directives. False when there is no file to rewrite, which is not an error: an
     * installation whose operator has never opened the screen and never run the installer has no robots file, and inventing one here would
     * start serving directives nobody asked for.
     *
     * The other copy, in the folder the domain does not point at, is told the same: it is the served one of the next installation that copies this one.
     *
     * @param list<string> $sitemapFileNames the sitemaps published at the web root, in the order they should be advertised
     */
    public function publish(array $sitemapFileNames): bool
    {
        $path = self::path();

        if (!File::exists($path)) {
            return false;
        }

        foreach (array_filter(array_unique([$path, public_path('robots.txt'), base_path('robots.txt')]), File::exists(...)) as $copy) {
            if ($copy === $path || File::isWritable($copy)) {
                File::put($copy, $this->advertising(content: (string) File::get($copy), sitemapFileNames: $sitemapFileNames));
            }
        }

        return true;
    }

    /**
     * The file's text with the generated block rebuilt: the operator's lines, then one `Disallow:` per market path per disallowed path, then
     * one `Sitemap:` per published file.
     *
     * @param list<string> $sitemapFileNames
     */
    public function advertising(string $content, array $sitemapFileNames): string
    {
        $operators = [];
        $disallowed = [];

        foreach (preg_split('/\R/', $this->withoutTheGeneratedBlock($content)) ?: [] as $line) {
            if ($this->valueOf(line: $line, directive: 'sitemap') !== null) {
                continue;
            }

            $operators[] = $line;
            $path = $this->valueOf(line: $line, directive: 'disallow');

            if ($path !== null && str_starts_with($path, '/') && !$this->alreadyUnderAMarket($path)) {
                $disallowed[] = $path;
            }
        }

        $generated = [];

        foreach ($this->marketPaths() as $marketPath) {
            foreach ($disallowed as $path) {
                $generated[] = 'Disallow: /' . $marketPath . $path;
            }
        }

        // A published sitemap is a file at the web root and no page, so its address carries no market, whatever address the panel is open at.
        foreach ($sitemapFileNames as $fileName) {
            $generated[] = 'Sitemap: ' . app(StorefrontUrl::class)->root() . '/' . ltrim($fileName, '/');
        }

        $kept = rtrim(implode("\n", $operators));

        if ($generated === []) {
            return $kept . "\n";
        }

        return $kept . "\n\n" . self::BLOCK_OPENS . "\n" . implode("\n", $generated) . "\n" . self::BLOCK_CLOSES . "\n";
    }

    /**
     * The paths a crawler can reach a market under: every ACTIVE market's own segment, the default storefront's included, because its path
     * is served even though nothing generates a link to it. Empty while the prefix switch or storefronts are off, when those paths are 404.
     *
     * @return list<string>
     */
    private function marketPaths(): array
    {
        if (!app(StorefrontPathPrefix::class)->isEnabled()) {
            return [];
        }

        return array_values(array_unique(array_column(StorefrontResolver::fromConfig()->activeStorefronts(), 'path')));
    }

    /** The file without its generated block, whether or not it has one. An unterminated opener takes the rest of the file with it, because a half-written block is this class's to replace. */
    private function withoutTheGeneratedBlock(string $content): string
    {
        $opens = strpos($content, self::BLOCK_OPENS);

        if ($opens === false) {
            return $content;
        }

        $closes = strpos($content, self::BLOCK_CLOSES, $opens);

        return substr($content, 0, $opens) . ($closes === false ? '' : substr($content, $closes + strlen(self::BLOCK_CLOSES)));
    }

    /** The value of one directive on one line, or null when the line is not that directive. A robots directive's name is case-insensitive, so `SITEMAP:` is the same line as `Sitemap:`. */
    private function valueOf(string $line, string $directive): ?string
    {
        if (preg_match('/^\s*' . preg_quote($directive, '/') . '\s*:\s*(.*)$/i', $line, $matches) !== 1) {
            return null;
        }

        return trim($matches[1]);
    }

    /** A path that already begins with a market's segment is not mirrored again, so a file written by an older version of this block cannot grow `/ae/ae/`. */
    private function alreadyUnderAMarket(string $path): bool
    {
        $firstSegment = strtolower((string) strtok(trim($path, '/'), '/'));

        return in_array($firstSegment, array_column((array) config('gcc.storefronts.countries'), 'path'), true);
    }
}
