<?php

namespace App\Services\Theme\Studio;

use App\Models\Theme;
use App\Models\ThemeVersion;
use App\Services\Theme\Channel;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\StorefrontThemeResolver;
use Illuminate\Support\Uri;

/**
 * The shop itself, to be looked at beside its versions: what customers see today, and the draft that waits. Each version has its address as the website
 * and as the app. Looking is not previewing: the shop somebody of the staff opens by its ordinary address stays the one customers see.
 */
class ShopInItsFrames
{
    public const LIVE = 'live';

    public const DRAFT = 'draft';

    public function __construct(
        private readonly StorefrontThemeResolver $themes,
        private readonly StorefrontThemeRenderer $renderer,
    ) {
    }

    /** @return array<string, array{version: int, web: string, app: string}> by state, and only the states the theme has */
    public function of(Theme $theme): array
    {
        $versions = $theme->versions->sortByDesc('id');

        return array_map($this->addressesOf(...), array_filter([
            self::LIVE => $theme->is_active ? $versions->firstWhere('status', 'published') : null,
            self::DRAFT => $versions->firstWhere('status', 'draft'),
        ]));
    }

    /** @return array{version: int, web: string, app: string} */
    private function addressesOf(ThemeVersion $version): array
    {
        $this->renderer->letBeLookedAt(version: $version);
        $address = Uri::of($this->themes->previewAddressOf(version: $version));
        $asked = [StorefrontThemeRenderer::PREVIEW_VERSION_KEY => $version->id];

        return [
            'version' => $version->id,
            'web' => $address->withQuery($asked)->value(),
            'app' => $address->withQuery($asked + [StorefrontThemeRenderer::PREVIEW_SURFACE_KEY => Channel::CUSTOMER_APP])->value(),
        ];
    }
}
