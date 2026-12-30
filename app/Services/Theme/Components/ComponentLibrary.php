<?php

namespace App\Services\Theme\Components;

/**
 * The components a page can be built from, one file each.
 *
 * A file in `definitions` is a section and a file in `definitions/blocks` is a card inside one; the file's name is the type's id. Adding a component is adding
 * its definition and the view of the same name under `theme-sections/types`: the library, the inspector, the storefront, the apps' payload and the tests all
 * read this list.
 *
 * What a section's file says:
 *   order          where it stands in the library
 *   category       one of SectionRegistry::CATEGORIES
 *   label, hint    words for the library, translated
 *   preview        the drawing shown until the component has a picture of itself
 *   pages          the page zones it may stand in
 *   blocks         the cards it accepts, if any
 *   schema         its settings; the ones every section has come from SectionRegistry::commonSchema()
 *   needs          what has to be chosen or written before it draws anything (SectionReadiness)
 *   without        settings every section has and this one cannot show, so the inspector does not offer them
 *   block_labels   what a card is called in it, where its own name says something else there
 *   starts_with    the cards a new one opens with in the builder
 *   app            ['version', 'engine'] the customer app needs to draw it, or the reason why it is not sent there; with 'as', the component
 *                  it is turned into on its way to a build that does not name it among what it draws
 *   website_only   settings, or one choice of them, that the app does not follow, with the reason the inspector gives
 *                  A setting may say `starts_as`, what a new section opens with where that is not its default, and `internal`, that no app is sent it
 *   accessibility  what the person editing has to look after (ACCESSIBILITY)
 *   performance    how much it asks of a phone (PERFORMANCE)
 */
final class ComponentLibrary
{
    public const ACCESSIBILITY = ['describe_pictures', 'text_on_picture', 'moves_by_itself', 'needs_heading', 'keep_it_short'];

    public const PERFORMANCE = ['light', 'medium', 'heavy'];

    /** @var array<string, array<string, array<string, mixed>>> */
    private static array $read = [];

    /** @return array<string, array<string, mixed>> */
    public static function sections(): array
    {
        return self::$read['sections'] ??= self::read(folder: __DIR__ . '/definitions');
    }

    /** @return array<string, array<string, mixed>> */
    public static function blocks(): array
    {
        return self::$read['blocks'] ??= self::read(folder: __DIR__ . '/definitions/blocks');
    }

    /** The component a build of the app that does not name this one is sent in its place, or itself where there is none. */
    public static function inTheApp(string $type): string
    {
        return self::sections()[$type]['app']['as'] ?? $type;
    }

    /** The view that draws a section on the website. */
    public static function viewOf(string $type): string
    {
        return "theme-sections.types.{$type}";
    }

    /** The sections that lead to what is sold, which wear the area `home` of the look. */
    private const SELLS = [
        'hero_banner', 'store_banner', 'product_slider', 'product_tabs', 'category_grid', 'brand_slider', 'flash_deal', 'usp_strip',
    ];

    /** Those that stand on a page more rarely, which wear the area `offers`. */
    private const OFFERS = [
        'deal_of_the_day', 'featured_product', 'price_tiles', 'bundle', 'coupon_strip', 'trending_searches', 'vendor_slider', 'vendor_showcase', 'identity_rail', 'identity_feature', 'brand_directory', 'brand_showcase',
        'category_showcase', 'countdown', 'shipping_cutoff', 'offer_calendar', 'stats_bar',
    ];

    /** The sections that tell with a photograph and a few words on it, which wear the area `story`. */
    private const TELLS = [
        'banner_mosaic', 'banner_strip', 'campaign_takeover', 'editorial_collection', 'interest_tiles', 'promotional_banner', 'split_banner', 'video_banner',
    ];

    /** Those a visitor takes in the hand, which wear the area `hands`. */
    private const HANDS = ['app_download', 'before_after', 'brand_story', 'image_gallery', 'newsletter', 'routine', 'shop_the_look', 'stories'];

    /** Those that are read, which wear the area `words`. */
    private const SAYS = [
        'blog_posts', 'branches', 'button_group', 'compare_products', 'container', 'content_columns', 'content_tabs', 'custom_html', 'divider', 'faq', 'floating_strip', 'quote', 'rich_text',
        'social_links', 'testimonials',
    ];

    /**
     * What the sections of one page wear beside the sheet of the whole shop, so that a page asks for no more than stands on it.
     *
     * @param  array<int, array<string, mixed>>  $sections
     * @return array{sells: bool, offers: bool, tells: bool, hands: bool, says: bool}
     */
    public static function worn(array $sections): array
    {
        $shown = array_filter($sections, static fn (array $section): bool => ($section['settings']['visible'] ?? true) !== false);
        $types = array_column($shown, 'type');
        // Banners of the shop are drawn as an opening or in one of the arrangements of the sections that tell.
        $arranged = array_filter($shown, static fn (array $section): bool => ($section['type'] ?? null) === 'store_banner' && ($section['settings']['layout'] ?? 'carousel') !== 'carousel');

        return [
            'sells' => array_intersect($types, self::SELLS) !== [],
            'offers' => array_intersect($types, self::OFFERS) !== [],
            'tells' => $arranged !== [] || array_intersect($types, self::TELLS) !== [],
            'hands' => array_intersect($types, self::HANDS) !== [],
            'says' => array_intersect($types, self::SAYS) !== [],
        ];
    }

    /** Whether the website has a view for a section, so one it cannot draw is skipped instead of leaving an empty band. */
    public static function draws(?string $type): bool
    {
        return isset(self::sections()[$type ?? '']) && view()->exists(self::viewOf($type));
    }

    /**
     * The components the customer app may be sent, as its repository reads them. A build that names no engine is of the first and is sent nothing newer.
     * A setting that is the merchant's own business is left out: {@see \App\Services\Theme\ThemeDelivery} sends it to no app.
     *
     * @return array{sections: array<string, mixed>, blocks: array<string, mixed>, every_section: array<string, mixed>}
     */
    public static function forTheApp(): array
    {
        $fields = static fn (array $schema): array => array_map(static fn (array $field): array => array_intersect_key(
            $field,
            array_flip(['type', 'default', 'options', 'min', 'max', 'step', 'responsive', 'multiple', 'resource']),
        ), array_filter($schema, static fn (array $field): bool => empty($field['internal'])));
        $sections = array_filter(self::sections(), static fn (array $definition): bool => is_array($definition['app']));

        return [
            'every_section' => $fields(CommonFields::schema()),
            'sections' => array_map(static fn (array $definition): array => array_diff_key($definition['app'], ['as' => true]) + [
                'pages' => $definition['pages'],
                'blocks' => $definition['blocks'] ?? [],
                'settings' => $fields($definition['schema'] ?? []),
            ], $sections),
            'blocks' => array_map(static fn (array $definition): array => $fields($definition['schema'] ?? []), self::blocks()),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function read(string $folder): array
    {
        $definitions = [];

        foreach (glob("{$folder}/*.php") as $file) {
            $definitions[basename($file, '.php')] = require $file;
        }

        uasort($definitions, static fn (array $one, array $other): int => $one['order'] <=> $other['order']);

        return array_map(static fn (array $definition): array => array_diff_key($definition, ['order' => true]), $definitions);
    }
}
