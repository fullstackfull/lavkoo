<?php

namespace App\Services\PlatformAdmin\Management;

use App\Exceptions\PlatformAdminApiException;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\AuditLogger;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\Theme\Starters\StarterContent;
use App\Services\Theme\Starters\StarterThemeLibrary;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Theme\Studio\ThemeStudioWords;
use App\Services\Theme\ThemeCopyToMarket;
use App\Services\Theme\ThemePermissionService;

/**
 * The first draft of a market that has no theme of its own (F-037): a ready-made theme, or a copy of what the customers of another market of this
 * operator see. Both are the panel's own services, and both write a theme that is not in use with one draft: customers go on seeing what they saw.
 */
final class PlatformThemeStarts
{
    public const HAS_ITS_OWN = 'market_has_a_theme_of_its_own';

    public const NOT_APART = 'markets_do_not_have_themes_of_their_own';

    public const COULD_NOT_COPY = 'the_theme_could_not_be_copied';

    private const PICTURES = 'public/assets/lavkoo/starters/';

    public function __construct(
        private readonly PlatformThemes $themes,
        private readonly StorefrontThemeResolver $resolver,
        private readonly StarterThemeLibrary $starters,
        private readonly ThemeCopyToMarket $copies,
        private readonly ThemePermissionService $permissions,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param list<string> $otherMarkets the ones whose themes this operator may work on
     *
     * @return array{has_its_own: bool, starters: list<array<string, mixed>>, themes: list<array<string, mixed>>}
     */
    public function offeredTo(string $market, array $otherMarkets): array
    {
        $this->refuseUnlessApart();

        return [
            'has_its_own' => $this->resolver->themeOf(storefront: $market) !== null,
            'starters' => $this->readyMade(market: $market),
            'themes' => array_values(array_filter(array_map($this->themeOfAnother(...), array_diff($otherMarkets, [$market])))),
        ];
    }

    /** @return list<string> */
    public function starterKeys(): array
    {
        return array_keys($this->starters->all());
    }

    /** @return array<string, mixed> the draft of a ready-made theme, and what of it this shop has nothing for */
    public function fromStarter(PlatformAdminPrincipal $principal, string $market, string $starter): array
    {
        $this->refuseUnlessItMayStart(market: $market);
        $installed = $this->starters->install(starter: $starter, storefront: $market, adminId: $principal->adminId());

        return $this->themes->stamped(draft: $installed['version']) + [
            'left_out' => StarterContent::namesOf(kinds: $installed['left_out']),
            'not_brought' => ['products' => 0, 'pictures' => 0, 'banners' => 0],
        ];
    }

    /** @return array<string, mixed> the draft of a copy of another market's theme, and how much of it could not come along */
    public function fromMarket(PlatformAdminPrincipal $principal, string $market, string $source): array
    {
        $this->refuseUnlessItMayStart(market: $market);
        $published = $this->publishedOwnOf(market: $source) ?? throw PlatformAdminApiException::notPossible(reason: PlatformThemeDrafts::NOTHING_PUBLISHED);
        $copied = $this->copies->copy(source: $published, market: $market, adminId: $principal->adminId());

        if ($copied['refused'] !== null) {
            throw PlatformAdminApiException::notPossible(reason: self::COULD_NOT_COPY);
        }

        $report = $copied['report'];
        $this->audit->record(action: 'theme.copied_to_market', subject: $copied['theme'], after: $report);

        return $this->themes->stamped(draft: $copied['version']) + [
            'left_out' => [],
            'not_brought' => [
                'products' => count($report['catalogue_missing'], COUNT_RECURSIVE) - count($report['catalogue_missing']),
                'pictures' => count($report['assets']['not_copied']),
                'banners' => count($report['banners']['missing']),
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function readyMade(string $market): array
    {
        $starters = $this->starters->all();
        $words = ThemeStudioWords::describing($starters);
        $language = StarterContent::isArabic(getDefaultLanguage()) ? 'ar' : 'en';

        return array_map(function (string $starter, array $about) use ($market, $words, $language): array {
            $plan = $this->starters->plan(starter: $starter, storefront: $market);

            return [
                'key' => $starter,
                'name' => $about['name'],
                'about' => $words[$about['hint']],
                'picture' => dynamicAsset(path: self::PICTURES . $starter . '.webp'),
                'pages' => [translate('Home'), ...array_column($about['pages'], $language)],
                'sections' => array_sum($plan['pages']),
                'left_out' => StarterContent::namesOf(kinds: $plan['left_out']),
            ];
        }, array_keys($starters), $starters);
    }

    /** @return array<string, mixed>|null nothing for a market that is served another one's theme, or has published none */
    private function themeOfAnother(string $market): ?array
    {
        $published = $this->publishedOwnOf(market: $market);

        return $published === null ? null : [
            'market' => $market,
            'name' => (string) $published->theme->name,
            'version' => (string) $published->label,
            'sections' => ThemeSection::query()->where('theme_version_id', $published->id)->count(),
        ];
    }

    private function publishedOwnOf(string $market): ?ThemeVersion
    {
        return $this->resolver->versionToEditFrom(theme: $this->resolver->themeOf(storefront: $market));
    }

    private function refuseUnlessApart(): void
    {
        $this->resolver->keepsThemesByStorefront() || throw PlatformAdminApiException::notPossible(reason: self::NOT_APART);
    }

    private function refuseUnlessItMayStart(string $market): void
    {
        $this->refuseUnlessApart();
        $this->permissions->canEdit(countries: [$market]) || throw PlatformAdminApiException::panelPermissionMissing(module: PlatformPanelHand::THEMES);

        if ($this->resolver->themeOf(storefront: $market) !== null) {
            throw PlatformAdminApiException::notPossible(reason: self::HAS_ITS_OWN);
        }
    }
}
