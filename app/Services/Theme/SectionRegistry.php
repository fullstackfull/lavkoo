<?php

namespace App\Services\Theme;

use App\Services\Fulfillment\Support\HtmlSanitizer;
use App\Services\Theme\Components\CommonFields;
use App\Services\Theme\Components\ComponentLibrary;
use App\Services\Theme\Components\MarketsAsked;
use App\Services\Theme\Components\SettingVersions;
use Illuminate\Support\Facades\Storage;

/**
 * Catalogue of the section types the storefront can render, and the settings each one exposes
 * (Phase 1.2 — Theme Builder).
 *
 * The registry is the contract between the builder UI (which renders a settings form from the
 * schema) and the storefront (which renders the section). The types themselves are one file each in
 * {@see ComponentLibrary}: adding one is adding its definition and its blade partial.
 */
class SectionRegistry
{
    /** Field types the builder UI knows how to render. */
    public const FIELD_TYPES = ['text', 'textarea', 'number', 'boolean', 'select', 'color', 'image', 'link', 'source', 'banner', 'resource', 'focal', 'richtext', 'markets', 'datetime', 'video'];

    /** The ones a visitor reads, which may therefore be written once per language. */
    public const LOCALISED_TYPES = ['text', 'textarea', 'richtext'];

    /** How many records one hand-picked list may hold, so a section cannot be made to query the whole catalogue. */
    public const MAX_PICKED_RESOURCES = 24;

    /** Block types whose cards can be backed by a row in Promotion -> Banners (see ThemeBannerLink). */
    public const BANNER_BACKED_BLOCK_TYPES = ['slide', 'banner', 'mosaic_tile', 'split'];

    /** Hard cap on repeatable child blocks per section, so a runaway UI cannot bloat a page. */
    public const MAX_BLOCKS_PER_SECTION = 24;

    /**
     * Banner types the storefront can pull straight from the dashboard's Banners CRUD.
     *
     * Kept as a static list rather than calling BannerService: the registry is a pure schema
     * catalogue used by import/validation paths that must not depend on the active folder theme.
     * "Popup Banner" is deliberately absent — it is chrome, not a page section.
     */
    public const STORE_BANNER_TYPES = [
        'Main Banner', 'Main Section Banner', 'Footer Banner',
        'Header Banner', 'Sidebar Banner', 'Top Side Banner',
        // The grid types: placing one of these as a section lets the merchant put the
        // promo grid wherever they want in the page order, instead of its default slot.
        'Home Promo Banner', 'Category Section Banner', 'Category Banner',
        // Banners minted by (or for) the Theme Builder itself — no built-in slot renders these,
        // so a section here is the only place they appear.
        'Theme Banner',
    ];

    /** Settings shared by every section, so spacing, width, movement and visibility behave the same in all of them. */
    public function commonSchema(): array
    {
        return CommonFields::schema();
    }

    /**
     * The families a merchant browses the library by.
     *
     * Order matters: this is the order the picker shows, and it runs from what a page opens with
     * to what it closes with.
     */
    public const CATEGORIES = [
        'hero'       => 'hero_and_promotional',
        'products'   => 'products',
        'categories' => 'categories',
        'brands'     => 'brands',
        'vendors'    => 'vendors',
        'content'    => 'content',
        'discovery'  => 'discovery',
        'commerce'   => 'commerce',
        'layout'     => 'layout',
    ];

    /**
     * The schema field that carries a type's display variant, where it has one.
     *
     * Most types call it `style`; the dashboard-banner section calls it `layout` because the word
     * already meant something else there. Naming it here lets every consumer ask one question —
     * "what are this type's variants" — without knowing which word a given section chose.
     */
    private const VARIANT_KEYS = ['style', 'layout'];

    /**
     * Legacy type names that resolve to another type plus a variant.
     *
     * Empty today, and the mechanism ships before its first use on purpose: collapsing the six
     * banner types into one type with six variants is a library change, and it must not be the
     * same change as the compatibility path that lets already-published sections keep their names.
     * A section stored as an alias keeps rendering, because every reader resolves through here.
     *
     * @var array<string, array{type: string, variant: string}>
     */
    private const TYPE_ALIASES = [];

    /**
     * A type name as the engine knows it, plus the variant the alias implies.
     *
     * @return array{type: string, variant: ?string}
     */
    public function resolveAlias(string $type): array
    {
        $alias = self::TYPE_ALIASES[$type] ?? null;

        return $alias === null
            ? ['type' => $type, 'variant' => null]
            : ['type' => $alias['type'], 'variant' => $alias['variant']];
    }

    /** Every alias, for the compatibility tests and the portability importer. */
    public function aliases(): array
    {
        return self::TYPE_ALIASES;
    }

    /**
     * The library, grouped the way it is browsed.
     *
     * @return array<string, array{label: string, types: array<string, array>}>
     */
    public function catalogue(?string $page = null): array
    {
        $types = $page === null ? $this->types() : $this->forPage($page);
        $grouped = [];

        foreach (self::CATEGORIES as $key => $label) {
            $inCategory = array_filter($types, fn (array $definition) => ($definition['category'] ?? null) === $key);

            if ($inCategory !== []) {
                $grouped[$key] = ['label' => $label, 'types' => $inCategory];
            }
        }

        return $grouped;
    }

    /**
     * The display variants a type offers, read from the select that actually drives it.
     *
     * Derived rather than declared: a variant list written by hand beside the schema is a list
     * that will one day disagree with the field the storefront branches on.
     *
     * @return array<int, string>
     */
    public function variantsFor(string $type): array
    {
        $schema = $this->definitions()[$type]['schema'] ?? [];

        foreach (self::VARIANT_KEYS as $key) {
            if (isset($schema[$key]['options']) && is_array($schema[$key]['options'])) {
                return array_values($schema[$key]['options']);
            }
        }

        return [];
    }

    /** The settings key a type stores its variant under, or null when it has one look only. */
    public function variantKeyFor(string $type): ?string
    {
        $schema = $this->definitions()[$type]['schema'] ?? [];

        foreach (self::VARIANT_KEYS as $key) {
            if (isset($schema[$key]['options'])) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Section definitions, each carrying what a builder needs to place it: its family, its
     * variants, the surfaces that can draw it, and the contract version clients negotiate on.
     *
     * @return array<string, array>
     */
    public function types(): array
    {
        if ($this->decorated !== null) {
            return $this->decorated;
        }

        $capabilities = app(ComponentCapabilityRegistry::class);
        $types = [];

        foreach ($this->definitions() as $key => $definition) {
            $types[$key] = $definition + [
                'icon'        => $definition['preview'] ?? 'bar',
                'description' => $definition['hint'] ?? null,
                'variant_key' => $this->variantKeyFor($key),
                'variants'    => $this->variantsFor($key),
                'channels'    => $capabilities->channelsFor($key),
                // The contract generation a client negotiates on. One today for every type; a bump
                // is how a settings change that an older renderer would draw wrongly stops
                // reaching that renderer.
                'version'     => $capabilities->requirementFor($key)['version'] ?? 1,
            ];
        }

        return $this->decorated = $types;
    }

    /** Memoised: types() is asked for on every builder render and every delivery assembly. */
    private ?array $decorated = null;

    /**
     * Section type definitions: page it belongs to, label, and its own settings schema.
     *
     * Which surfaces can draw a type and which layout variants it offers are derived in {@see types()}
     * from the definition itself, so a variant list can never disagree with the select that produces it.
     *
     * @return array<string, array>
     */
    private function definitions(): array
    {
        return ComponentLibrary::sections();
    }

    /**
     * Repeatable child elements a section can hold (a hero slide, a promo tile, a footer column…).
     *
     * A section declares which of these it accepts via its `blocks` key; the schema lives here so
     * one block type can be reused by several sections and the builder renders its form the same
     * way it renders a section's.
     *
     * @return array<string, array{label:string, schema:array, title_key?:string, image_key?:string}>
     */
    public function blockTypes(): array
    {
        return ComponentLibrary::blocks();
    }

    public function has(string $type): bool
    {
        return array_key_exists($type, $this->types());
    }

    /** Block types the given section accepts, in the order the builder should offer them. */
    public function blockTypesFor(string $sectionType): array
    {
        $allowed = $this->types()[$sectionType]['blocks'] ?? [];

        return array_values(array_filter($allowed, fn ($type) => isset($this->blockTypes()[$type])));
    }

    public function allowsBlocks(string $sectionType): bool
    {
        return $this->blockTypesFor($sectionType) !== [];
    }

    public function hasBlockType(string $sectionType, string $blockType): bool
    {
        return in_array($blockType, $this->blockTypesFor($sectionType), true);
    }

    /** The block type a "+ Add" button should create when a section accepts only one kind. */
    public function defaultBlockType(string $sectionType): ?string
    {
        return $this->blockTypesFor($sectionType)[0] ?? null;
    }

    public function blockSchemaFor(string $blockType): array
    {
        $definition = $this->blockTypes()[$blockType] ?? [];

        return $this->sayingWhatTheAppLeaves($definition['schema'] ?? [], $definition);
    }

    /**
     * @param  array<string, array<string, mixed>>  $schema
     * @param  array<string, mixed>  $definition
     * @return array<string, array<string, mixed>>
     */
    private function sayingWhatTheAppLeaves(array $schema, array $definition): array
    {
        foreach (array_intersect_key($definition['website_only'] ?? [], $schema) as $key => $reason) {
            $schema[$key]['website_only'] = $reason;
        }

        return $schema;
    }

    /** Same contract as normalizeSettings(), for a block: unknown keys dropped, values coerced. */
    public function normalizeBlockSettings(string $blockType, array $settings): array
    {
        $schema = $this->blockSchemaFor($blockType);
        $clean = [];

        foreach ($schema as $key => $field) {
            $clean[$key] = $this->coerce($settings[$key] ?? $field['default'] ?? null, $field);
            $this->keepVersions($clean, $settings, $key, $field);
            $this->keepLocaleOverrides($clean, $settings, $key, $field);
        }

        return $clean;
    }

    /** A short human label for one saved block — what the builder's block list shows. */
    public function blockLabel(string $blockType, array $settings = []): string
    {
        $definition = $this->blockTypes()[$blockType] ?? null;
        $titleKey = $definition['title_key'] ?? null;
        $title = $titleKey ? trim((string) ($settings[$titleKey] ?? '')) : '';

        return $title !== '' ? $title : ($definition['label'] ?? $blockType);
    }

    /** The settings key holding a block's preview image, when it has one. */
    public function blockImageKey(string $blockType): ?string
    {
        return $this->blockTypes()[$blockType]['image_key'] ?? null;
    }

    /** Section types available for a given page: the header's, the footer's, for a page the shop already has the ones that fit it, and for the home page and every page the merchant composed the same ones. */
    public function forPage(string $page): array
    {
        if (ShopScreens::has(slug: $page)) {
            return array_filter($this->types(), static fn (string $type): bool => ShopScreens::takes(slug: $page, type: $type), ARRAY_FILTER_USE_KEY);
        }

        $zone = in_array($page, ['header', 'footer'], true) ? $page : 'home';

        return array_filter($this->types(), fn ($def) => in_array($zone, $def['pages'] ?? [], true));
    }

    /** Only the type's own fields — the builder's "Content" tab, without the shared style fields. */
    public function ownSchemaFor(string $type): array
    {
        return $this->types()[$type]['schema'] ?? [];
    }

    /**
     * Which drawer of the inspector each setting belongs in.
     *
     * The inspector showed one long list per section: a product rail put its title, its data
     * source, its column count, its card style and its "view all" link in one column of twenty
     * fields, and finding the one you wanted meant reading all of them.
     *
     * Grouped by key rather than per type on purpose. Every type calls its source `source`, its
     * arrangement `style` or `layout`, its destination `link` — that shared vocabulary is what the
     * whole registry is built on, and a group written into each of thirty-nine definitions would
     * be thirty-nine chances to disagree with it. A key in none of these lists is content, which
     * is the right default: content is what a merchant types.
     */
    public const FIELD_GROUPS = [
        // What the section shows, as opposed to how it shows it.
        'source' => [
            'source', 'source_id', 'product_ids', 'collection_id', 'category_id', 'category_ids', 'subject_from',
            'brand_id', 'shop_id', 'shop_ids', 'deal_id', 'banner_type', 'terms_from', 'limit', 'days',
            'min_rating', 'discount', 'cutoff',
        ],
        // The arrangement, and the geometry of it.
        'layout' => [
            'style', 'layout', 'display', 'row_colors', 'row_columns', 'columns', 'gap', 'ratio', 'height', 'arrows',
            'pagination', 'autoplay', 'interval', 'view_all', 'sub_categories', 'banner', 'logo',
            'words_place', 'overlay', 'image_fit', 'focal_point', 'mirror', 'add_to_cart', 'rotate_ms', 'animate', 'ken_burns', 'parallax',
            'layout_lock', 'text_color', 'cover', 'countdown', 'dismissible', 'qr',
            'hero_style', 'content_position', 'media_side', 'show_points', 'show_brand', 'show_rating', 'show_numbers', 'show_seconds', 'loop', 'corner', 'caption', 'vertical',
            'text_columns', 'text_size', 'fold_after', 'size', 'ornament', 'arrangement', 'thickness', 'length', 'tone',
        ],
        // Where it leads.
        'action' => ['link', 'button_text'],
    ];

    /**
     * The section's own settings, split into the drawers the inspector opens.
     *
     * @return array<string, array<int, string>>  group => keys, in schema order, empty groups dropped
     */
    public function fieldGroupsFor(string $type): array
    {
        $groups = ['content' => [], 'source' => [], 'layout' => [], 'action' => []];

        foreach (array_keys($this->ownSchemaFor($type)) as $key) {
            $group = 'content';

            foreach (self::FIELD_GROUPS as $candidate => $keys) {
                if (in_array($key, $keys, true)) {
                    $group = $candidate;
                    break;
                }
            }

            $groups[$group][] = $key;
        }

        return array_filter($groups, static fn (array $keys) => $keys !== []);
    }

    /** Full schema for a type: its own fields plus the common ones. */
    public function schemaFor(string $type): array
    {
        $types = $this->types();
        if (!isset($types[$type])) {
            return [];
        }
        return array_merge($types[$type]['schema'] ?? [], $this->commonSchema());
    }

    /**
     * The settings the inspector offers for a type on one page: its own, and of the shared ones those that change something there. `on_pages` names the pages a field is
     * offered on, where it is not all of them.
     *
     * @param  array<string, mixed>  $settings  what the section holds: a market it names stays on the form of a shop that is asked about none ({@see MarketsAsked})
     * @return array<string, array<string, mixed>>
     */
    public function editableSchemaFor(string $type, string $page = 'home', bool $hasLook = true, array $settings = []): array
    {
        $common = array_diff_key($this->commonSchema(), array_flip($this->types()[$type]['without'] ?? []));
        $common = match ($page) {
            'header' => array_intersect_key($common, array_flip(CommonFields::IN_THE_HEADER)),
            'footer' => array_intersect_key($common, array_flip(CommonFields::IN_THE_FOOTER)),
            default => $common,
        };

        $arrangement = $this->fieldGroupsFor($type)['layout'] ?? [];
        $schema = $common;
        $own = $this->ownSchemaFor($type);
        if ($type === ShopScreens::THE_PAGE) {
            $own = array_intersect_key($own, array_flip(ShopScreens::arrangedBy(slug: $page)));
            if (isset($own['page_heading']) && !ShopScreens::hasAHeadBesideAPicture(slug: $page)) {
                $own['page_heading']['options'] = array_values(array_diff($own['page_heading']['options'], ['beside']));
            }
        }
        foreach (array_reverse($own) as $key => $field) {
            $schema = [$key => $field + ['group' => in_array($key, $arrangement, true) ? CommonFields::DESIGN : 'content']] + $schema;
        }

        $schema = array_filter($schema, static fn (array $field): bool => !isset($field['on_pages']) || in_array($page, $field['on_pages'], true));
        foreach ($schema as $key => $field) {
            $schema[$key] = isset($field['depends_on'][PageSubject::FROM]) && !isset($schema[PageSubject::FROM])
                ? ['depends_on' => array_diff_key($field['depends_on'], [PageSubject::FROM => true])] + $field
                : $field;
        }
        $schema = $this->sayingWhatTheAppLeaves($schema, $this->types()[$type]);
        if (isset($schema['markets'])) {
            $schema['markets']['options'] = MarketsAsked::toShowASectionIn(ticked: $settings['markets'] ?? null);
            $schema = array_filter($schema, static fn (array $field): bool => $field['type'] !== 'markets' || $field['options'] !== []);
        }

        return $hasLook ? $schema : array_filter($schema, static fn (array $field): bool => empty($field['look']));
    }

    /** @return array<string, mixed> what a section put on a page now opens with, where that is not the default of the sections that stand there already */
    public function startingSettings(string $type): array
    {
        return array_column(self::named($this->schemaFor($type), 'starts_as'), 'starts_as', 'key');
    }

    /** @return list<string> the settings that are the merchant's own business, which no app is sent */
    public function internalKeys(string $type): array
    {
        return array_column(self::named($this->schemaFor($type), 'internal'), 'key');
    }

    /**
     * @param array<string, array<string, mixed>> $schema
     * @return list<array<string, mixed>> the fields that say something of this kind, each with its key
     */
    private static function named(array $schema, string $kind): array
    {
        $fields = array_filter($schema, static fn (array $field): bool => isset($field[$kind]));

        return array_map(static fn (string $key, array $field): array => ['key' => $key] + $field, array_keys($fields), $fields);
    }

    /**
     * Validate and normalize a settings payload against the type's schema: unknown keys are
     * dropped (so the builder can never write arbitrary data), missing keys get defaults, and
     * values are coerced to the declared type.
     */
    public function normalizeSettings(string $type, array $settings): array
    {
        $schema = $this->schemaFor($type);
        $clean = [];

        foreach ($schema as $key => $field) {
            $clean[$key] = $this->coerce($settings[$key] ?? $field['default'] ?? null, $field);

            // Responsive overrides: settings may carry key_tablet / key_mobile variants.
            //
            // These get the SAME coercion as the base value. They used to be copied through raw,
            // which meant an override reached the storefront unvalidated while the base value was
            // sanitised — the one path an attacker-controlled or corrupted value could take.
            //
            // An absent override is left absent rather than defaulted: the renderer treats a
            // missing breakpoint key as "inherit the base value", so writing a default here would
            // silently pin every section to its desktop value on tablet and mobile.
            if (!empty($field['responsive'])) {
                foreach (['tablet', 'mobile'] as $breakpoint) {
                    $rKey = $key . '_' . $breakpoint;
                    if (!array_key_exists($rKey, $settings)) {
                        continue;
                    }
                    if ($settings[$rKey] === null || $settings[$rKey] === '') {
                        continue; // explicit "inherit"
                    }
                    $clean[$rKey] = $this->coerce($settings[$rKey], $field);
                }
            }

            $this->keepVersions($clean, $settings, $key, $field);
            $this->keepLocaleOverrides($clean, $settings, $key, $field);
        }

        return $clean;
    }

    /**
     * Locale overrides ride beside the base value the way breakpoint overrides do: `title_ar`
     * survives normalisation for a text field, with the same coercion as `title` — and only for a
     * text field, because a translated number is not a thing and an unexpected key on a numeric
     * setting is exactly the shape corruption normalisation exists to stop. Absent and blank both
     * mean "inherit the base", so nothing is defaulted.
     *
     * @param array<string, mixed> $clean
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $field
     */
    /**
     * The locale-override keys this type's schema can legitimately carry, mapped to what each
     * folds into: ['title_ar' => ['title', 'ar'], ...]. This map is what makes the collapse
     * schema-aware — without it, a shop adding a language whose code collides with a real
     * settings suffix (Indonesian's `id` against `source_id`) would have genuine settings
     * deleted from every payload as "someone else's override".
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public function localeOverrideKeys(string $type): array
    {
        return $this->overrideKeyMap($this->schemaFor($type));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public function blockLocaleOverrideKeys(string $blockType): array
    {
        return $this->overrideKeyMap($this->blockSchemaFor($blockType));
    }

    /** @return array<string, array{0: string, 1: string}> */
    private function overrideKeyMap(array $schema): array
    {
        $map = [];

        foreach ($schema as $key => $field) {
            // Same rule keepLocaleOverrides applies at save time: plain fields carry no language.
            if (!in_array($field['type'] ?? '', self::LOCALISED_TYPES, true) || !empty($field['plain'])) {
                continue;
            }
            foreach (LocalisedSettings::activeLocales() as $code) {
                $map[$key . '_' . $code] = [$key, $code];
            }
        }

        return $map;
    }

    /** The values one setting holds for the app, a phone, the dark palette or one market, under the same rules as its own. An empty one is "as the setting itself". */
    private function keepVersions(array &$clean, array $settings, string $key, array $field): void
    {
        foreach (SettingVersions::of($field) as $version) {
            $value = $settings["{$key}_{$version}"] ?? null;
            $value = $value === null || $value === '' ? null : $this->coerce($value, $field);

            if ($value !== null) {
                $clean["{$key}_{$version}"] = $value;
            }
        }
    }

    private function keepLocaleOverrides(array &$clean, array $settings, string $key, array $field): void
    {
        if (!in_array($field['type'] ?? '', self::LOCALISED_TYPES, true) || !empty($field['plain'])) {
            return;
        }

        foreach (LocalisedSettings::activeLocales() as $code) {
            $lKey = $key . '_' . $code;
            if (!array_key_exists($lKey, $settings)
                || $settings[$lKey] === null || $settings[$lKey] === '') {
                continue;
            }
            $clean[$lKey] = $this->coerce($settings[$lKey], $field);
        }
    }

    /** Coerce one value to the type its schema field declares. */
    private function coerce(mixed $value, array $field): mixed
    {
        return match ($field['type']) {
            'number'  => is_numeric($value) ? $value + 0 : ($field['default'] ?? null),
            'banner'  => (is_numeric($value) && (int) $value > 0) ? (int) $value : null,
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) ($field['default'] ?? false),
            'select', 'source' => in_array($value, $field['options'] ?? [], true) ? $value : ($field['default'] ?? null),
            'resource' => $this->coerceResource($value, !empty($field['multiple'])),
            // A link or image lands in an href/src on the storefront and in the app. A value whose
            // scheme is not a web one — javascript:, data:, vbscript: — is the classic stored-XSS
            // shape, and nothing legitimate a merchant pastes ever carries one.
            'link', 'image' => $this->safeUrl($value),
            'focal' => $this->coerceFocalPoint($value),
            'video' => empty($field['any_address']) ? $this->coerceVideo($value) : $this->safeUrl($value),
            'datetime' => $this->coerceDateTime($value),
            'markets' => $this->coerceMarkets($value, $field['options']),
            // A color lands in inline CSS on the storefront; anything that is not a plausible
            // CSS color literal is dropped rather than echoed into a style attribute.
            'color' => is_scalar($value)
                && preg_match('/^(#[0-9a-f]{3,8}|(rgb|rgba|hsl|hsla)\([0-9.,%\s\/]{1,40}\)|[a-z-]{1,30}|(linear|radial)-gradient\([^;{}<>]{1,200}\))$/i', trim((string) $value))
                ? trim((string) $value) : ($field['default'] ?? null),
            'text'     => is_scalar($value) ? mb_substr((string) $value, 0, 1000) : ($field['default'] ?? null),
            'textarea' => is_scalar($value) ? mb_substr((string) $value, 0, 20000) : ($field['default'] ?? null),
            // Formatted text. What can run, load or restyle is taken out before it is stored, and again where the website prints it.
            'richtext' => is_scalar($value) ? HtmlSanitizer::clean(mb_substr((string) $value, 0, 20000)) : ($field['default'] ?? null),
            default   => is_scalar($value) ? (string) $value : ($field['default'] ?? null),
        };
    }

    /**
     * What somebody has just set, brought inside the bounds its field declares. A value that was there before the bounds were is left as it is: opening an old
     * section and saving one word of it must not restyle the rest of it.
     *
     * @param  array<string, array<string, mixed>>  $schema
     */
    public function withinBounds(array $schema, array $settings, array $before = []): array
    {
        foreach ($schema as $key => $field) {
            if ($field['type'] !== 'number') {
                continue;
            }

            foreach ([$key, "{$key}_tablet", "{$key}_mobile", ...array_map(static fn (string $version): string => "{$key}_{$version}", SettingVersions::of($field))] as $name) {
                if (is_numeric($settings[$name] ?? null) && $settings[$name] != ($before[$name] ?? null)) {
                    $settings[$name] = min(max($settings[$name] + 0, $field['min'] ?? -INF), $field['max'] ?? INF);
                }
            }
        }

        return $settings;
    }

    /**
     * A URL safe to place in an href/src: relative paths, anchors, and http(s)/mailto/tel
     * absolute URLs. Anything else — above all executable schemes — becomes null, which every
     * renderer already treats as "no link".
     */
    private function safeUrl(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $url = trim((string) $value);
        if ($url === '') {
            return null;
        }
        if (mb_strlen($url) > 2000 || preg_match('/[<>"\x00-\x1F]/', $url) === 1) {
            return null;
        }

        // No scheme at all: a storefront path, an anchor, a query — all fine as-is.
        if (!preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url)) {
            return $url;
        }

        return preg_match('#^(https?:|mailto:|tel:)#i', $url) ? $url : null;
    }

    /** A film the browser plays itself: a file on this site or behind https. A page of a video service is not one. */
    private function coerceVideo(mixed $value): ?string
    {
        $url = $this->safeUrl($value);

        if ($url === null || preg_match('#^(https?://|/|storage/)[^\s"\'<>]+\.(mp4|webm)(\?[^\s"\'<>]*)?$#i', $url) !== 1) {
            return null;
        }

        return !str_starts_with(strtolower($url), 'http://') || str_starts_with($url, Storage::disk('public')->url('theme-assets/')) ? $url : null;
    }

    /** A moment of the shop's own clock, to the minute. */
    private function coerceDateTime(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})[T ]([01]\d|2[0-3]):([0-5]\d)/', $value, $at) !== 1 || !checkdate((int) $at[2], (int) $at[3], (int) $at[1])) {
            return null;
        }

        return "{$at[1]}-{$at[2]}-{$at[3]}T{$at[4]}:{$at[5]}";
    }

    /** The markets named, in the platform's own order, or null for all of them. */
    private function coerceMarkets(mixed $value, array $offered): ?string
    {
        $named = array_intersect($offered, is_array($value) ? $value : explode(',', is_scalar($value) ? (string) $value : ''));

        return $named === [] || count($named) === count($offered) ? null : implode(',', $named);
    }

    /** Where a picture is looked at: "x,y", in whole percents from its left and its top. Null leaves the choice to the renderer. */
    private function coerceFocalPoint(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{1,3}),(\d{1,3})$/D', $value, $at) === 1 && $at[1] <= 100 && $at[2] <= 100
            ? (int) $at[1] . ',' . (int) $at[2] : null;
    }

    /**
     * A picked catalogue record (a category, brand, product or flash deal).
     *
     * Stored as an id, or as a comma-separated list of ids for a multi-picker — a list keeps the
     * merchant's own order, which is the point of hand-picking. Everything that is not a positive
     * integer is dropped, so a settings payload can never carry anything else into a query.
     */
    private function coerceResource(mixed $value, bool $multiple): int|string|null
    {
        $ids = is_array($value) ? $value : explode(',', (string) (is_scalar($value) ? $value : ''));
        $ids = array_values(array_filter(array_map('intval', $ids), fn ($id) => $id > 0));

        if (!$multiple) {
            return $ids[0] ?? null;
        }

        return implode(',', array_slice(array_unique($ids), 0, self::MAX_PICKED_RESOURCES));
    }
}
