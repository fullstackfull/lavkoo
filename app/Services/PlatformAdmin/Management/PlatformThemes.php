<?php

namespace App\Services\PlatformAdmin\Management;

use App\Exceptions\PlatformAdminApiException;
use App\Models\ExperiencePage;
use App\Models\Theme;
use App\Models\ThemeBlock;
use App\Models\ThemeSavedPart;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Media\MediaSpecification;
use App\Services\PlatformAdmin\PlatformAdminPresenter;
use App\Services\PlatformAdmin\PlatformMarkets;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\ExperiencePageService;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\Starters\StarterThemeLibrary;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Theme\Studio\ComponentPicture;
use App\Services\Theme\Studio\ThemeDraftHistory;
use App\Services\Theme\Studio\ThemeLookEditor;
use App\Services\Theme\Studio\ThemeMedia;
use App\Services\Theme\Studio\ThemeParts;
use App\Services\Theme\Studio\ThemeStudioWords;
use App\Services\Theme\ThemeBuilderService;
use App\Services\Theme\ThemeManager;
use App\Services\Theme\ThemePreviewToken;
use Illuminate\Support\Uri;

/**
 * What a phone is shown of a market's theme (F-037): which one customers see, its versions, and its draft page by page.
 *
 * Read through the services of the web editor, so the phone and the web show one draft and one stamp of it. It is asked inside
 * {@see PlatformPanelHand::carry()}, which names the market these services work in.
 */
final class PlatformThemes
{
    /** What of the look a phone may change: the colours of the brand's roles, and a few of the settings of its glass and its motion. */
    public const LOOK = [
        'light' => ExperienceContract::COLOR_ROLES,
        'dark' => ExperienceContract::COLOR_ROLES,
        'glass' => ['enabled', 'opacity', 'blur', 'tint_strength'],
        'motion' => ['level', 'speed', 'reduced_motion'],
    ];

    public const HOME = 'home';

    public function __construct(
        private readonly StorefrontThemeResolver $themes,
        private readonly ThemeManager $manager,
        private readonly ThemeBuilderService $builder,
        private readonly ThemeDraftHistory $history,
        private readonly ThemeLookEditor $look,
        private readonly ThemeMedia $media,
        private readonly ThemePreviewToken $previews,
        private readonly ExperiencePageService $pages,
        private readonly SectionRegistry $registry,
        private readonly PlatformMarkets $markets,
        private readonly ComponentPicture $guides,
        private readonly StarterThemeLibrary $starters,
        private readonly ThemeParts $parts,
    ) {
    }

    /** Whether this market's theme can be told from the others': its own, or it is the market every theme belongs to while they are not kept apart. */
    public function areKeptApartFor(string $market): bool
    {
        return $this->themes->keepsThemesByStorefront() || $market === $this->markets->defaultCountry();
    }

    /** @return array<string, mixed> the theme customers of this market see now, and the draft that waits */
    public function summaryOf(string $market): array
    {
        $theme = $this->themes->themeOf(storefront: $market);
        $served = $this->themes->activeThemeServedBy(storefront: $market);
        $published = $this->themes->versionToEditFrom(theme: $served);
        $draft = $this->draftOf(theme: $theme);

        return [
            'market' => $market,
            'can_be_edited' => $theme !== null && $this->areKeptApartFor(market: $market),
            'theme' => $served === null ? null : [
                'id' => (int) $served->id,
                'name' => (string) $served->name,
                'is_own' => $theme !== null && $theme->id === $served->id,
            ],
            'published' => $published === null ? null : $this->version(version: $published),
            'draft' => $draft === null ? null : $this->version(version: $draft),
        ];
    }

    /** @return list<array<string, mixed>> the versions of this market's theme, newest first */
    public function versionsOf(string $market): array
    {
        return $this->manager->versionHistory(themeId: $this->themeOf(market: $market)->id)->map($this->version(...))->values()->all();
    }

    /** @return array<string, mixed> one page of the draft: its sections in their order, and what of the draft the app has to send back */
    public function draftPage(string $market, ?string $page): array
    {
        $draft = $this->editable(market: $market);
        $pages = $this->pagesOf(themeId: (int) $draft->theme_id);
        $page = in_array($page, array_column($pages, 'slug'), true) ? $page : self::HOME;

        return $this->stamped(draft: $draft) + [
            'draft' => $this->version(version: $draft),
            'pages' => $pages,
            'page' => $page,
            'sections' => array_map(static fn (array $section): array => [
                'id' => (int) $section['id'],
                'label' => translate($section['label']),
                'is_visible' => (bool) $section['is_visible'],
                'is_scheduled' => $section['delivery']['scheduled'] || $section['delivery']['targeted'],
                'cards' => count($section['blocks']),
                'picture' => collect($section['blocks'])->pluck('image')->filter()->first(),
            ], $this->builder->getPageStructure(version: $draft, page: $page)),
        ];
    }

    /** @return array<string, mixed> the form of one section, and of each of its cards */
    public function section(string $market, int $sectionId): array
    {
        $section = $this->sectionOf(draft: $this->editable(market: $market), sectionId: $sectionId);
        $labelled = $this->builder->getBlocks(section: $section);

        $settings = $this->registry->normalizeSettings($section->type, $section->settings ?? []);
        $look = $this->look->read(version: $section->version)['web']['layout'] ?? [];
        $namedByItsType = fn (array $card): bool => $card['label'] === $this->registry->blockLabel($card['type']);

        return $this->stamped(draft: $section->version) + [
            'id' => (int) $section->id,
            'page' => (string) $section->page,
            'label' => translate($this->registry->types()[$section->type]['label'] ?? $section->type),
            'is_visible' => (bool) $section->is_visible,
        ] + PlatformThemeForm::of(
            schema: $this->registry->ownSchemaFor($section->type),
            settings: $settings,
            guides: $this->guidesOf(type: $section->type, section: $settings, look: $look),
        ) + [
            'cards' => array_map(fn (array $card): array => [
                'id' => (int) $card['id'],
                'label' => $namedByItsType($card) ? translate($card['label']) : $card['label'],
                'picture' => $card['image'],
                'is_visible' => (bool) $card['is_visible'],
                'is_drawn_from_a_banner' => !empty($card['settings']['banner_id']),
            ] + $this->formOfCard(card: $card, type: $section->type, section: $settings, look: $look), $labelled),
        ];
    }

    /**
     * The ready-made sections of the studio's library that can stand on a page, each with the picture it comes with.
     *
     * @return list<array{key: string, name: string, about: string, picture: ?string, cards: int}>
     */
    public function partsFor(string $market, string $page): array
    {
        $draft = $this->editable(market: $market);
        $this->isPageOf(draft: $draft, page: $page) || throw PlatformAdminApiException::invalidField(field: 'page', expected: 'a page of this theme');
        $types = $this->registry->types();
        $words = ThemeStudioWords::describing($types);
        $shelf = array_filter(
            $this->starters->shelf(locale: getDefaultLanguage()),
            fn (array $ready): bool => $ready['kind'] === ThemeSavedPart::SECTION && $this->parts->fits(type: $ready['types'][0], page: $page),
        );

        return array_values(array_map(function (array $ready) use ($types, $words): array {
            $cards = $this->starters->fromShelf(ready: $ready['ready'])[0]['blocks'] ?? [];

            return [
                'key' => $ready['ready'],
                'name' => $ready['name'],
                'about' => $words[$types[$ready['types'][0]]['hint']],
                'picture' => collect($cards)->pluck('settings.image')->filter()->first(),
                'cards' => count($cards),
            ];
        }, $shelf));
    }

    /** @return array<string, mixed> the settings of the look a phone may change, each with its value now, and what of them can be read by nobody */
    public function look(string $market): array
    {
        $draft = $this->editable(market: $market);
        $read = $this->look->read(version: $draft);
        $schema = ExperienceContract::groups();

        return $this->stamped(draft: $draft) + [
            'groups' => array_map(static fn (string $group): array => [
                'key' => $group,
                'label' => translate("look_group_{$group}"),
                'fields' => array_map(static fn (string $key): array => [
                    'key' => $key,
                    'label' => translate("look_{$key}"),
                    'type' => $schema[$group][$key]['type'],
                    'value' => $read['web'][$group][$key],
                    'options' => array_map(static fn (string $option): array => ['value' => $option, 'label' => translate("look_option_{$option}")], $schema[$group][$key]['options'] ?? []),
                    'min' => $schema[$group][$key]['min'] ?? null,
                    'max' => $schema[$group][$key]['max'] ?? null,
                    'step' => $schema[$group][$key]['step'] ?? null,
                ], self::LOOK[$group]),
            ], array_keys(self::LOOK)),
            'contrast' => $read['contrast'],
            'glass_needs_opacity' => (object) $read['clear_glass'],
        ];
    }

    /** @return array{items: list<array<string, mixed>>, more: bool} */
    public function pictures(string $market, int $page): array
    {
        $found = $this->media->library(theme: $this->themeOf(market: $market), page: $page);

        return ['items' => array_map($this->picture(...), $found['items']), 'more' => $found['more']];
    }

    /**
     * @param array<string, mixed> $described
     *
     * @return array<string, mixed>
     */
    public function picture(array $described): array
    {
        return array_intersect_key($described, ['id' => true, 'url' => true, 'label' => true, 'width' => true, 'height' => true]);
    }

    /** @return array{url: string, expires_in: int} the preview link the web editor gives, for a version of this market's theme */
    public function preview(string $market, ?int $versionId): array
    {
        $theme = $this->themeOf(market: $market);
        $version = $versionId === null
            ? $this->draftOf(theme: $theme) ?? $this->themes->versionToEditFrom(theme: $theme)
            : ThemeVersion::query()->where('theme_id', $theme->id)->find($versionId);

        if ($version === null) {
            throw PlatformAdminApiException::notFound(what: 'theme_version');
        }

        return [
            'url' => Uri::of($this->themes->previewAddressOf(version: $version))
                ->withQuery([StorefrontThemeRenderer::PREVIEW_TOKEN_KEY => $this->previews->mint(version: $version)])
                ->value(),
            'expires_in' => $this->previews->expiresIn(),
        ];
    }

    /** @throws PlatformAdminApiException when this market has no theme of its own that can be worked on */
    public function themeOf(string $market): Theme
    {
        if (!$this->areKeptApartFor(market: $market)) {
            throw PlatformAdminApiException::notPossible(reason: 'markets_do_not_have_themes_of_their_own');
        }

        return $this->themes->themeOf(storefront: $market) ?? throw PlatformAdminApiException::notFound(what: 'theme');
    }

    public function draftOf(?Theme $theme): ?ThemeVersion
    {
        return $theme === null ? null : ThemeVersion::query()->where('theme_id', $theme->id)->draft()->latest('id')->first();
    }

    /** @throws PlatformAdminApiException when nobody started a draft of this market's theme */
    public function editable(string $market, bool $forWriting = false): ThemeVersion
    {
        $draft = $this->draftOf(theme: $this->themeOf(market: $market)) ?? throw PlatformAdminApiException::notFound(what: 'theme_draft');

        return $forWriting ? ThemeVersion::query()->draft()->lockForUpdate()->findOrFail($draft->id) : $draft;
    }

    /** @throws PlatformAdminApiException when the draft has no such section */
    public function sectionOf(ThemeVersion $draft, int $sectionId): ThemeSection
    {
        return ThemeSection::query()->where('theme_version_id', $draft->id)->find($sectionId) ?? throw PlatformAdminApiException::notFound(what: 'theme_section');
    }

    /** @throws PlatformAdminApiException when the section has no such card */
    public function cardOf(ThemeSection $section, int $cardId): ThemeBlock
    {
        return $section->blocks()->find($cardId) ?? throw PlatformAdminApiException::notFound(what: 'theme_card');
    }

    /** @return array{draft_id: int, stamp: string, steps: array{undo: int, redo: int}} what a change has to be made on, and how far back it can be taken */
    public function stamped(ThemeVersion $draft): array
    {
        return ['draft_id' => (int) $draft->id, 'stamp' => $this->history->stampOf(version: $draft), 'steps' => $this->history->depth(version: $draft)];
    }

    public function isPageOf(ThemeVersion $draft, string $page): bool
    {
        return in_array($page, array_column($this->pagesOf(themeId: (int) $draft->theme_id), 'slug'), true);
    }

    /**
     * @param array<string, mixed> $card
     * @param array<string, mixed> $section
     * @param array<string, mixed> $look
     *
     * @return array{fields: list<array<string, mixed>>, only_on_the_web: int}
     */
    private function formOfCard(array $card, string $type, array $section, array $look): array
    {
        $settings = $this->registry->normalizeBlockSettings($card['type'], $card['settings']);

        return PlatformThemeForm::of(
            schema: $this->registry->blockSchemaFor($card['type']),
            settings: $settings,
            guides: $this->guidesOf(type: $type, section: $section, look: $look, blockType: $card['type'], block: $settings),
        );
    }

    /** @return array<string, array<string, mixed>> what fits each picture of a form as its section is set now, as the web editor says it */
    private function guidesOf(string $type, array $section, array $look, ?string $blockType = null, ?array $block = null): array
    {
        return array_map(
            static fn (MediaSpecification $fits): array => $fits->toArray(),
            $this->guides->ofForm(type: $type, section: $section, blockType: $blockType, block: $block, look: $look),
        );
    }

    /** @return list<array{slug: string, title: string}> */
    private function pagesOf(int $themeId): array
    {
        $words = ThemeStudioWords::pages();
        $named = static fn (string $slug, ?string $title = null): array => ['slug' => $slug, 'title' => $words[$slug] ?? ($title ?: $slug)];
        $pages = $this->pages->forTheme(themeId: $themeId, onlyEnabled: true)->unique('slug')
            ->map(static fn (ExperiencePage $page): array => $named(slug: (string) $page->slug, title: $page->title))->values()->all();

        return $pages === [] ? array_map($named, ExperiencePage::SYSTEM_SLUGS) : $pages;
    }

    /** @return array<string, mixed> */
    private function version(ThemeVersion $version): array
    {
        return [
            'id' => (int) $version->id,
            'label' => (string) $version->label,
            'state' => (string) $version->status,
            'created_at' => $version->created_at === null ? null : PlatformAdminPresenter::timestamp(moment: $version->created_at),
            'published_at' => $version->published_at === null ? null : PlatformAdminPresenter::timestamp(moment: $version->published_at),
        ];
    }
}
