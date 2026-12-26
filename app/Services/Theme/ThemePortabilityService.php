<?php

namespace App\Services\Theme;

use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\Experience\ExperienceResolver;
use App\Models\ExperiencePage;
use App\Models\Theme;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Theme import and export (Phase 1.1).
 *
 * Import is the security-sensitive half: the payload is untrusted (an uploaded file or a pasted
 * blob), so nothing from it is written verbatim. Section and block types must exist in the
 * SectionRegistry, settings go through the same normalizeSettings() the builder uses (unknown keys
 * dropped, values coerced), and ownership/status fields are set by us — never taken from the file.
 *
 * Export produces a plain array so the caller can present it as JSON, a download, or a stored
 * preset without this service knowing about HTTP or storage.
 */
class ThemePortabilityService
{
    public const THEME_NAME = 'LAVKOO Signature Glass';

    /** The words of the brand on the first screen of a design that has only begun, so that it can be published as it stands. */
    private const FIRST_SLIDE = [
        'title' => 'جمال منتقى... عناية أرقى.', 'title_en' => 'Curated Beauty. Elevated Care.',
        'button_text' => 'تسوّق الآن', 'button_text_en' => 'Shop now', 'link' => '/products', 'align' => 'end',
    ];

    /** Bumped when the payload shape changes, so old files can be recognised. */
    public const FORMAT_VERSION = 1;

    /** Hard caps so a malicious payload can't exhaust memory or create thousands of rows. */
    private const MAX_SECTIONS = 200;
    private const MAX_PAGES = 40;
    private const MAX_BLOCKS_PER_SECTION = SectionRegistry::MAX_BLOCKS_PER_SECTION;

    public function __construct(
        private readonly SectionRegistry $registry,
        private readonly ThemeManager    $manager,
        private readonly ExperienceResolver $looks,
        private readonly ExperiencePageService $pages,
    )
    {
    }

    /** Serialize a version (settings + sections + blocks) into a portable array. */
    public function export(ThemeVersion $version): array
    {
        $sections = ThemeSection::with('blocks')
            ->where('theme_version_id', $version->id)
            ->orderBy('page')->orderBy('sort_order')
            ->get();

        return [
            'format_version' => self::FORMAT_VERSION,
            'exported_at'    => now()->toIso8601String(),
            'theme'          => [
                'name'        => $version->theme?->name,
                'description' => $version->theme?->description,
            ],
            'settings' => $version->settings ?? [],
            'pages'    => $this->pagesOf($version, $sections->pluck('page')->unique()->all()),
            'sections' => $this->portable($sections),
        ];
    }

    /**
     * The pages of its own a version has sections on. Their addresses are in the sections; their names, and which surface they are for, are here.
     *
     * @param  array<int, string>  $slugs
     * @return array<int, array{slug: string, title: string, channel: string, is_enabled: bool}>
     */
    private function pagesOf(ThemeVersion $version, array $slugs): array
    {
        if (!$this->pages->isReady()) {
            return [];
        }

        return $this->pages->forTheme($version->theme_id)
            ->filter(static fn (ExperiencePage $page): bool => !$page->isSystem() && in_array($page->slug, $slugs, true))
            ->map(static fn (ExperiencePage $page): array => ['slug' => $page->slug, 'title' => $page->displayTitle(), 'channel' => $page->channel, 'is_enabled' => $page->is_enabled])
            ->values()->all();
    }

    /**
     * Sections with their cards, their rules and their settings, as a file or another page can take them.
     *
     * @param  Collection<int, ThemeSection>  $sections
     * @return array<int, array<string, mixed>>
     */
    public function portable(Collection $sections): array
    {
        return $sections->map(fn (ThemeSection $s) => [
            'page'       => $s->page,
            'type'       => $s->type,
            'sort_order' => $s->sort_order,
            'is_visible' => (bool) $s->is_visible,
            'settings'   => $s->settings ?? [],
            // Identity and delivery rules travel with the section: an export that dropped
            // them silently un-scheduled every timed section and re-minted every uuid on
            // import — per-section app state and analytics history broke with it.
            'uuid'       => $s->uuid ?? null,
            'starts_at'  => $s->starts_at?->toIso8601String(),
            'ends_at'    => $s->ends_at?->toIso8601String(),
            'platforms'  => $s->platforms ?? null,
            'audience'   => $s->audience ?? null,
            'channels'   => $s->channels ?? null,
            'blocks'     => $s->blocks->map(fn (ThemeBlock $b) => [
                'type'       => $b->type,
                'sort_order' => $b->sort_order,
                'is_visible' => (bool) $b->is_visible,
                'settings'   => $b->settings ?? [],
            ])->values()->all(),
        ])->values()->all();
    }

    /**
     * Validate an untrusted payload without writing anything.
     *
     * @return array{valid:bool, errors:array<int,string>, warnings:array<int,string>, section_count:int}
     */
    public function validate(mixed $payload): array
    {
        $errors = [];
        $warnings = [];

        if (!is_array($payload)) {
            return ['valid' => false, 'errors' => ['payload_is_not_an_object'], 'warnings' => [], 'section_count' => 0];
        }

        $format = $payload['format_version'] ?? null;
        if ($format === null) {
            $errors[] = 'missing_format_version';
        } elseif ((int) $format > self::FORMAT_VERSION) {
            $errors[] = 'format_version_is_newer_than_this_installation_supports';
        }

        $sections = $payload['sections'] ?? [];
        if (!is_array($sections)) {
            $errors[] = 'sections_must_be_a_list';
            $sections = [];
        }

        if (count($sections) > self::MAX_SECTIONS) {
            $errors[] = 'too_many_sections';
        }

        $accepted = 0;
        foreach ($sections as $section) {
            if (!is_array($section) || empty($section['type'])) {
                $warnings[] = 'a_section_without_a_type_was_skipped';
                continue;
            }
            if (!$this->registry->has((string) $section['type'])) {
                // Unknown types are skipped, not fatal: a theme exported from an installation with
                // extra section types should still import the parts this one understands.
                $warnings[] = 'unknown_section_type_skipped: ' . (string) $section['type'];
                continue;
            }
            if (isset($section['blocks']) && is_array($section['blocks'])
                && count($section['blocks']) > self::MAX_BLOCKS_PER_SECTION) {
                $warnings[] = 'block_list_truncated_for: ' . (string) $section['type'];
            }
            $accepted++;
        }

        if ($accepted === 0 && $errors === []) {
            $errors[] = 'no_importable_sections_found';
        }

        return [
            'valid'         => $errors === [],
            'errors'        => $errors,
            'warnings'      => $warnings,
            'section_count' => $accepted,
        ];
    }

    /**
     * Import a validated payload into a NEW theme (never overwrites an existing one) with a single
     * draft version. The caller publishes it explicitly, so importing can't change the live store.
     *
     * @return array{theme:?Theme, version:?ThemeVersion, result:array}
     */
    /**
     * @param string|null $storefront the market the imported theme belongs to; the default storefront's when nothing names one (F-15).
     *                                An import used to create a theme that named no country, i.e. the default storefront's, whichever
     *                                market's list it was started from -- so a file imported on the Emirati screen arrived in Saudi
     *                                Arabia and was invisible where it was imported.
     */
    public function import(mixed $payload, ?string $nameOverride = null, ?int $adminId = null, ?string $storefront = null): array
    {
        $result = $this->validate($payload);
        if (!$result['valid']) {
            return ['theme' => null, 'version' => null, 'result' => $result];
        }

        $name = $nameOverride
            ?: (string) ($payload['theme']['name'] ?? 'Imported theme');
        $name = trim($name) !== '' ? trim($name) : 'Imported theme';

        return DB::transaction(function () use ($payload, $name, $adminId, $result, $storefront) {
            $theme = Theme::create([
                'name'            => $name,
                'slug'            => $this->uniqueSlug($name),
                'description'     => is_string($payload['theme']['description'] ?? null)
                    ? $payload['theme']['description'] : null,
                'is_active'       => false,   // never auto-activate an imported theme
                'is_system'       => false,   // never let a payload claim system status
                'created_by_type' => 'admin',
                'created_by_id'   => $adminId,
                // Never from the payload: a file must not claim a market, only the screen it is imported on may say which.
                ...app(StorefrontThemeResolver::class)->newThemeAttributes(requestedCountry: $storefront),
            ]);

            return ['theme' => $theme->refresh(), 'version' => $this->writeDraft($theme, $payload), 'result' => $result];
        });
    }

    /**
     * Import a validated payload into a theme that already exists, as its newest draft. What customers see stays as it is until the draft is published, and
     * the draft it takes the place of is kept among the versions that can be restored, unless it is waiting for its own hour to go live.
     *
     * @return array{theme:?Theme, version:?ThemeVersion, result:array}
     */
    public function importInto(Theme $theme, mixed $payload): array
    {
        $result = $this->validate($payload);
        if (!$result['valid']) {
            return ['theme' => null, 'version' => null, 'result' => $result];
        }

        return DB::transaction(function () use ($theme, $payload, $result) {
            ThemeVersion::query()->draft()->where('theme_id', $theme->id)
                ->when(Schema::hasColumn('theme_versions', 'publish_at'), static fn ($drafts) => $drafts->whereNull('publish_at'))
                ->update(['status' => ThemeVersion::STATUS_ARCHIVED]);

            return ['theme' => $theme, 'version' => $this->writeDraft($theme, $payload), 'result' => $result];
        });
    }

    /** One draft from a payload that has passed {@see validate()}: every page, type and value is still read against the registry. */
    private function writeDraft(Theme $theme, array $payload): ThemeVersion
    {
        $version = ThemeVersion::create([
            'theme_id' => $theme->id,
            'label'    => 'Imported',
            'status'   => ThemeVersion::STATUS_DRAFT,   // always a draft
            'settings' => $this->sanitizeGlobalSettings($payload['settings'] ?? []),
        ]);
        $this->makePages(theme: $theme, pages: is_array($payload['pages'] ?? null) ? $payload['pages'] : []);
        $this->place(version: $version, sections: $payload['sections'] ?? []);

        return $version->refresh();
    }

    /** The pages a payload names and its theme does not have yet. A page the theme has keeps its name and its state. */
    private function makePages(Theme $theme, array $pages): void
    {
        if (!$this->pages->isReady() || $pages === []) {
            return;
        }
        $this->pages->ensureSystemPages($theme);

        foreach (array_slice(array_filter($pages, is_array(...)), 0, self::MAX_PAGES) as $page) {
            if (!is_string($page['slug'] ?? null) || in_array($page['slug'], ExperiencePage::SYSTEM_SLUGS, true) || ShopScreens::has(slug: $page['slug'])) {
                continue;
            }
            $made = $this->pages->create(
                theme: $theme,
                title: is_string($page['title'] ?? null) ? Str::limit(strip_tags($page['title']), 80, '') : '',
                slug: $page['slug'],
                channel: is_string($page['channel'] ?? null) ? $page['channel'] : ExperiencePage::CHANNEL_SHARED,
            );
            if ($made !== null && ($page['is_enabled'] ?? true) === false) {
                $this->pages->update(page: $made, enabled: false);
            }
        }
    }

    /**
     * Writes portable sections to a draft, after what each page of it already holds. Every page, type, setting and card is read against the registry, so whatever
     * the list came from can add nothing the builder could not.
     *
     * @param  array<int, mixed>  $sections
     * @return array<int, int> the new sections
     */
    public function place(ThemeVersion $version, array $sections): array
    {
        $order = ThemeSection::query()->where('theme_version_id', $version->id)->groupBy('page')->selectRaw('page, MAX(sort_order) AS last')->pluck('last', 'page')->map(static fn (mixed $last): int => (int) $last)->all();
        $placed = [];
        $rowOf = [];

        foreach ($sections as $raw) {
            if (!is_array($raw) || empty($raw['type']) || !$this->registry->has((string) $raw['type'])) {
                continue;
            }
            $page = is_string($raw['page'] ?? null) ? strtolower(trim($raw['page'])) : 'home';
            if (!preg_match('/^[a-z0-9\-]{1,60}$/', $page)) {
                $page = 'home';
            }
            // A type may only land on a page its definition names — a file must not graft a
            // footer column into the home page or invent pages a typo at a time.
            $allowedPages = $this->registry->types()[(string) $raw['type']]['pages'] ?? ['home'];
            $isThePageItself = $raw['type'] === ShopScreens::THE_PAGE;
            if ($isThePageItself) {
                $allowedPages = [$page];
            }
            if (!in_array($page, $allowedPages, true) && !in_array('home', $allowedPages, true)) {
                $page = $allowedPages[0] ?? 'home';
            } elseif (!in_array($page, $allowedPages, true)) {
                // Custom pages are legal homes for home-capable types; anything else falls
                // back to the type's first legal page.
                $page = in_array('home', $allowedPages, true) ? $page : ($allowedPages[0] ?? 'home');
            }
            if (ShopScreens::has(slug: $page) ? !$isThePageItself && !ShopScreens::takes(slug: $page, type: (string) $raw['type']) : $isThePageItself) {
                continue;
            }
            $order[$page] = ($order[$page] ?? 0) + 1;

            $uuid = is_string($raw['uuid'] ?? null)
                && preg_match('/^[0-9a-f\-]{36}$/i', $raw['uuid'])
                ? strtolower($raw['uuid']) : null;

            $attributes = [
                'theme_version_id' => $version->id,
                'page'             => $page,
                'experience_page_id' => $rowOf[$page] ??= $this->pages->idFor(themeId: $version->theme_id, slug: $page),
                'type'             => (string) $raw['type'],
                'sort_order'       => $order[$page],   // re-sequenced; the file's order is not trusted
                'is_visible'       => (bool) ($raw['is_visible'] ?? true),
                'uuid'             => $uuid,
                'starts_at'        => $this->moment($raw['starts_at'] ?? null),
                'ends_at'          => $this->moment($raw['ends_at'] ?? null),
                'platforms'        => $this->tokenList($raw['platforms'] ?? null),
                'audience'         => $this->tokenList($raw['audience'] ?? null),
                'channels'         => $this->tokenList($raw['channels'] ?? null),
                'settings'         => $this->registry->normalizeSettings(
                    (string) $raw['type'],
                    is_array($raw['settings'] ?? null) ? $raw['settings'] : []
                ),
            ];

            // Identity and delivery-rule columns are additive migrations; an install that
            // predates them must still import the parts its schema holds.
            foreach (['uuid', 'experience_page_id', 'starts_at', 'ends_at', 'platforms', 'audience', 'channels'] as $additive) {
                if (!$this->sectionColumn($additive)) {
                    unset($attributes[$additive]);
                }
            }

            $section = ThemeSection::create($attributes);
            $placed[] = $section->id;

            $blocks = is_array($raw['blocks'] ?? null) ? array_slice($raw['blocks'], 0, self::MAX_BLOCKS_PER_SECTION) : [];
            $blockOrder = 0;
            foreach ($blocks as $block) {
                if (!is_array($block) || empty($block['type'])) {
                    continue;
                }
                $blockType = (string) $block['type'];
                // Only block types the parent section actually declares, with settings
                // normalized against their schema — an imported file is untrusted input, so it
                // may not graft an arbitrary block type or arbitrary keys into a section.
                if (!$this->registry->hasBlockType((string) $raw['type'], $blockType)) {
                    continue;
                }

                ThemeBlock::create([
                    'theme_section_id' => $section->id,
                    'type'             => $blockType,
                    'sort_order'       => ++$blockOrder,
                    'is_visible'       => (bool) ($block['is_visible'] ?? true),
                    'settings'         => $this->registry->normalizeBlockSettings(
                        $blockType,
                        is_array($block['settings'] ?? null) ? $block['settings'] : []
                    ),
                ]);
            }
        }

        return $placed;
    }

    /** @var array<string, bool> memo: which additive theme_sections columns this install has */
    private array $sectionColumns = [];

    private function sectionColumn(string $column): bool
    {
        return $this->sectionColumns[$column] ??= Schema::hasColumn('theme_sections', $column);
    }

    /** A moment from an untrusted file, or null. */
    private function moment(mixed $value): ?\Illuminate\Support\Carbon
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * A list of short tokens from an untrusted file, or null. Values are strings the delivery
     * rules read back (platform names, audience/segment keys, channels) — anything else is noise.
     *
     * @return array<int, string>|null
     */
    private function tokenList(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $tokens = array_values(array_filter(array_map(
            static fn ($token) => is_string($token) ? substr(trim($token), 0, 40) : '',
            $value,
        ), static fn (string $token) => $token !== '' && preg_match('/^[a-z0-9_\-]+$/i', $token)));

        return $tokens === [] ? null : array_slice($tokens, 0, 12);
    }

    /**
     * The home page a market starts its design from, in the shape of an exported file: what the first draft of a market holds, and the example a merchant
     * can download to read the format.
     *
     * @return array<string, mixed>
     */
    public function startingPoint(): array
    {
        $sections = [
            ['hero_banner', ['height' => 560, 'height_mobile' => 480], [['type' => 'slide', 'settings' => self::FIRST_SLIDE]]],
            ['category_grid', ['style' => 'tiles', 'limit' => 8, 'columns' => 4]],
            ['product_slider', ['source' => 'featured', 'style' => 'rail', 'limit' => 10]],
            ['product_slider', ['source' => 'new_arrival', 'style' => 'grid', 'limit' => 8, 'columns' => 4]],
            ['brand_slider', ['style' => 'grid', 'limit' => 8]],
            ['newsletter', ['style' => 'panel']],
        ];

        return [
            'format_version' => self::FORMAT_VERSION,
            'theme' => ['name' => self::THEME_NAME],
            'settings' => [],
            'sections' => array_map(static fn (array $section, int $position): array => [
                'page' => 'home', 'type' => $section[0], 'sort_order' => $position + 1, 'is_visible' => true, 'settings' => $section[1], 'blocks' => $section[2] ?? [],
            ], $sections, array_keys($sections)),
        ];
    }

    /** Keep only known global-settings groups/keys, coerced to the default's type. */
    private function sanitizeGlobalSettings(mixed $settings): array
    {
        if (!is_array($settings)) {
            return [];
        }

        $schema = $this->manager->defaultSettings();
        $clean = [];

        foreach ($schema as $group => $fields) {
            if (!is_array($fields) || !isset($settings[$group]) || !is_array($settings[$group])) {
                continue;
            }
            foreach ($fields as $key => $default) {
                if (!array_key_exists($key, $settings[$group])) {
                    continue;
                }
                $value = $settings[$group][$key];
                if (is_int($default)) {
                    $clean[$group][$key] = is_numeric($value) ? (int) $value : $default;
                } elseif (is_float($default)) {
                    $clean[$group][$key] = is_numeric($value) ? (float) $value : $default;
                } else {
                    $clean[$group][$key] = is_scalar($value) ? trim((string) $value) : $default;
                }
            }
        }

        $look = is_array($settings['experience'] ?? null) ? $this->looks->accept(input: $settings['experience']) : [];

        return $look === [] ? $clean : $clean + ['experience' => $look];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'theme';
        $slug = $base;
        $i = 2;
        while (Theme::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }
}
