<?php

namespace App\Services\Theme;

use Illuminate\Contracts\View\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Throwable;

/**
 * What a theme stands above and below one of the shop's own pages, and how the page itself is arranged between them.
 */
final class ShopScreenFrame
{
    /** What a section asks the page around it for: its first picture early, and the sheet and the script it wears. */
    private const PUSHED = ['first_pictures', 'look', 'script'];

    public function __construct(
        private readonly StorefrontThemeRenderer $renderer,
        private readonly Factory $views,
    ) {
    }

    /** @return array{above: string, below: string, page: array<string, scalar|null>, row: ?int, slug: ?string} */
    public function of(Request $request): array
    {
        $slug = ShopScreens::ofRequest(request: $request);
        $nothing = ['above' => '', 'below' => '', 'page' => [], 'row' => null, 'slug' => $slug];
        $sections = $slug === null ? null : $this->renderer->sectionsFor($slug);
        if (!$sections) {
            return $nothing;
        }

        $place = array_key_first(array_filter($sections, static fn (array $section): bool => $section['type'] === ShopScreens::THE_PAGE));
        $fitting = static fn (array $some): array => array_values(array_filter($some, static fn (array $section): bool => ShopScreens::takes(slug: $slug, type: $section['type'])));

        return [
            'above' => $this->drawn(slug: $slug, sections: $fitting($place === null ? [] : array_slice($sections, 0, $place))),
            'below' => $this->drawn(slug: $slug, sections: $fitting($place === null ? $sections : array_slice($sections, $place + 1)), opens: false),
            'page' => $place === null ? [] : array_intersect_key($sections[$place]['settings'], array_flip(array_intersect(ShopScreens::WORN, ShopScreens::arrangedBy(slug: $slug)))),
            // The row of the editor's list that stands for it, so that a click on the page in the preview opens its settings.
            'row' => $place !== null && $this->renderer->isPreviewing() ? ($sections[$place]['id'] ?? null) : null,
            'slug' => $slug,
        ];
    }

    /** Whether the theme stands a section of this kind around the page, so that the page does not say the same a second time. */
    public function stands(string $type, string $slug): bool
    {
        return in_array($type, array_column($this->renderer->sectionsFor($slug) ?? [], 'type'), true);
    }

    /** @return array<string, mixed> how the page itself is arranged, for what writes it; nothing where the theme arranges nothing around it */
    public function arrangementOf(Request $request): array
    {
        $slug = ShopScreens::ofRequest(request: $request);
        $page = Arr::first($slug === null ? [] : $this->renderer->sectionsFor($slug) ?? [], static fn (array $section): bool => $section['type'] === ShopScreens::THE_PAGE);

        return $page === null ? [] : array_intersect_key($page['settings'], array_flip(ShopScreens::arrangedBy(slug: $slug)));
    }

    /**
     * Drawn by a view factory of its own. The page around it is already half written when this is asked for, and a view that throws empties the factory it is in:
     * the shop's page would come out blank because of a banner above it.
     */
    private function drawn(string $slug, array $sections, bool $opens = true): string
    {
        if ($sections === []) {
            return '';
        }

        $apart = clone $this->views;
        $apart->flushState();
        $apart->share('__env', $apart);
        // A factory whose last view is drawn throws away what that view asked the page for; this one is asked for it afterwards.
        $apart->incrementRender();

        try {
            $drawn = trim($apart->make('theme-sections.home', ['__pageSlug' => $slug, '__sections' => $sections, '__opens' => $opens])->render());
        } catch (Throwable $fault) {
            report($fault);

            return '';
        }
        foreach (self::PUSHED as $stack) {
            $already = $this->views->yieldPushContent($stack);
            // What stands above and what stands below may wear the same: a sheet is asked for once.
            foreach (array_filter(array_map(trim(...), explode("\n", $apart->yieldPushContent($stack)))) as $line) {
                if (!str_contains($already, $line)) {
                    $this->views->startPush($stack, $line . "\n");
                }
            }
        }

        return $drawn;
    }
}
