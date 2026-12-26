<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

use App\Services\Theme\Starters\StarterThemeLibrary;
use App\Services\Theme\ThemeManager;
use RuntimeException;

/** Three designs for a market, out of our own ready-made shops: one that its customers see, and two that are drafts of the designer. No two neighbouring markets wear the same one. */
final class MarketThemes
{
    private const SHOPS = ['beauty_house', 'signature_glass', 'soft_beauty', 'pure_ivory', 'forest', 'celebration', 'classic'];

    private const DESIGNS = 3;

    public function __construct(private readonly StarterThemeLibrary $library, private readonly ThemeManager $manager)
    {
    }

    /** @return int how many designs it was given */
    public function dress(MarketProfile $market, int $designer): int
    {
        $first = array_search($market->code, MarketProfile::codes(), true);
        $given = 0;

        for ($place = 0; $place < self::DESIGNS; $place++) {
            $starter = self::SHOPS[($first + $place * 2) % count(self::SHOPS)];
            if (!$this->library->has($starter)) {
                throw new RuntimeException("There is no ready-made shop called {$starter}.");
            }
            ['theme' => $theme, 'version' => $version, 'created' => $isNew] = $this->library->install(starter: $starter, storefront: $market->code, adminId: $designer);
            $given += (int) $isNew;

            if ($place === 0 && $isNew) {
                $this->manager->publish(version: $version, changeNote: 'Opening design of the test world');
                $this->manager->activate($theme);
            }
        }

        return $given;
    }
}
