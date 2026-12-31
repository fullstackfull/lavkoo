<?php

namespace App\Services\Theme\Starters;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Theme\Components\ComponentSamples;
use App\Services\Theme\LinkComposer;
use App\Services\Theme\LocalisedSettings;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\Studio\ReadyPictures;
use Illuminate\Support\Collection;

/**
 * Turns what a ready-made theme is written in into sections of this shop: words in its languages, its own categories, links that open here and the neutral
 * pictures that stand until somebody chooses others.
 *
 * It reads the shop and writes nothing. A section that needs a category the shop does not sell is left out and named, never filled with something invented.
 */
final class StarterContent
{
    /** What a category of this kind is called, in the languages shops name theirs in. */
    private const KINDS = [
        'skin' => ['بشرة', 'skin'],
        'hair' => ['شعر', 'hair'],
        'makeup' => ['مكياج', 'ميكب', 'ميك اب', 'makeup', 'make-up', 'make up', 'cosmetic'],
        'fragrance' => ['عطور', 'عطر', 'perfume', 'fragrance'],
        'wellness' => ['العافية', 'الصحة', 'مكملات', 'wellness', 'wellbeing', 'supplement', 'vitamin'],
        'body' => ['العناية الشخصية', 'الجسم', 'استحمام', 'personal care', 'body', 'bath'],
    ];

    /** A section that stands on one of these is left out where the shop has nothing for it, and so is one with a card that does. */
    private const STANDS_ON = ['category_id', 'source_id', 'brand_id', 'min', 'max'];

    /** How much of what the shop sells costs less than a price a card names. */
    private const SHARES = ['a_third' => 1 / 3, 'two_thirds' => 2 / 3];

    /** The figures a price is said with: 17,350 is "up to 20,000" for whoever chooses by budget. */
    private const ROUND_FIGURES = [1, 1.5, 2, 2.5, 3, 4, 5, 7.5, 10];

    /** @var array<string, array{id: ?int}> */
    private array $found = [];

    /** @var array<int, string> kinds of category a section was left out for */
    private array $missing = [];

    private ?Collection $categories = null;

    /** @var array<string, int|float>|null the price of each share, or none where the prices of the shop do not make three bands */
    private ?array $prices = null;

    public function __construct(private readonly LinkComposer $links, private readonly SectionRegistry $registry)
    {
    }

    /**
     * @param  array<int|string, array<mixed>>  $written  sections as {type, settings, cards}, or the name of a shared part with what it wears here
     * @param  array<string, array<string, mixed>>  $wears  settings a whole page gives every section of a type
     * @return array<int, array<string, mixed>> in the shape of an exported file
     */
    public function sections(array $written, string $page, array $wears = []): array
    {
        $sections = [];

        foreach ($written as $name => $section) {
            [$type, $settings, $cards] = (is_string($name) ? $this->part(name: ltrim($name, '@'), wears: $section) : $section) + [2 => []];
            $settings = $this->bound(array_replace($settings, $wears[$type] ?? []), schema: $this->registry->schemaFor($type));
            $blocks = array_map(fn (array $card, int $position): array => [
                'type' => $card[0], 'sort_order' => $position + 1, 'is_visible' => true, 'settings' => $this->bound($card[1], schema: $this->registry->blockSchemaFor($card[0])),
            ], $cards, array_keys($cards));
            if (array_filter([$settings, ...array_column($blocks, 'settings')], self::hasNothingToStandOn(...)) !== []) {
                continue;
            }

            $sections[] = ['page' => $page, 'type' => $type, 'sort_order' => count($sections) + 1, 'is_visible' => true, 'settings' => $settings, 'blocks' => $blocks];
        }

        return $sections;
    }

    /** @param  array<string, mixed>  $settings */
    private static function hasNothingToStandOn(array $settings): bool
    {
        return in_array(null, array_intersect_key($settings, array_flip(self::STANDS_ON)), true);
    }

    /** @param  array{ar: string, en: string}  $words */
    public function inTheShopsLanguage(array $words): string
    {
        return $this->said(words: $words, locale: LocalisedSettings::defaultLocale());
    }

    /** @param  array{ar: string, en: string}  $words */
    public function said(array $words, string $locale): string
    {
        return $words[self::isArabic($locale) ? 'ar' : 'en'];
    }

    public static function isArabic(string $locale): bool
    {
        return LanguageOfAFolder::isArabic($locale);
    }

    /** @return array<int, string> the kinds of category this shop has none of, for which a section was left out since this was last asked */
    public function takeLeftOut(): array
    {
        [$missing, $this->missing] = [$this->missing, []];

        return array_values(array_unique($missing));
    }

    /**
     * @param  array<int, string>  $kinds
     * @return array<int, string> the names of these kinds of category, as they are said to whoever builds the theme
     */
    public static function namesOf(array $kinds): array
    {
        $names = ['skin' => translate('skin_care'), 'hair' => translate('hair_care'), 'makeup' => translate('makeup'), 'fragrance' => translate('fragrance'), 'wellness' => translate('wellness'), 'body' => translate('personal_care')];

        return array_values(array_intersect_key($names, array_flip($kinds)));
    }

    /** @return array{0: string, 1: array<string, mixed>, 2: array<int, array<mixed>>} */
    private function part(string $name, array $wears): array
    {
        [$type, $settings, $cards] = StarterDefinitions::parts()[$name]['section'] + [1 => [], 2 => []];

        return [$type, array_replace($settings, $wears), $cards];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, array<string, mixed>>  $schema
     * @return array<string, mixed>
     */
    private function bound(array $settings, array $schema): array
    {
        $bound = [];
        foreach ($settings as $key => $value) {
            if (isset($value['photo'], $schema["{$key}_alt"])) {
                $settings["{$key}_alt"] ??= ReadyPictures::scenes()[$value['photo']];
            }
        }

        foreach ($settings as $key => $value) {
            if (!is_array($value)) {
                $bound[$key] = $value;
            } elseif (isset($value['ar'])) {
                $bound[$key] = $this->inTheShopsLanguage($value);
                foreach (empty($schema[$key]['plain']) ? array_keys(LocalisedSettings::overridable()) : [] as $locale) {
                    $bound["{$key}_{$locale}"] = $this->said(words: $value, locale: $locale);
                }
            } elseif (isset($value['picture'])) {
                $bound[$key] = ComponentSamples::picture($value['picture']);
            } elseif (isset($value['photo'])) {
                $bound = array_replace($bound, ReadyPictures::filling(key: $key, scene: $value['photo'], cut: $value['cut'] ?? 'desktop', field: $schema[$key] ?? []));
            } elseif (isset($value['brand'])) {
                $bound[$key] = $this->firstBrand();
            } elseif (isset($value['category'])) {
                $bound[$key] = $this->categoryOf($value['category']);
                if ($bound[$key] === null) {
                    $this->missing[] = $value['category'];
                }
            } elseif (isset($value['price_of'])) {
                $bound[$key] = $this->pricesOfTheShop()[$value['price_of']] ?? null;
            } elseif (isset($value['to'])) {
                $bound[$key] = $this->addressOf($value);
            }
        }

        return $bound;
    }

    /** Where a link goes. One to a kind of category this shop has none of opens all its products, and a department opens its own page. */
    private function addressOf(array $link): string
    {
        if ($link['to'] === 'department') {
            $link = $this->categoryOf($link['of']) === null ? ['to' => 'collection', 'of' => 'all'] : ['to' => 'page', 'of' => $link['page']];
        }
        $reference = $link['to'] === 'category' ? $this->categoryOf($link['of']) : $link['of'];
        $address = $reference === null ? null : $this->links->compose($link['to'], $reference);

        return parse_url($address ?? '/products', PHP_URL_PATH) . (($query = parse_url((string) $address, PHP_URL_QUERY)) ? "?{$query}" : '');
    }

    private function categoryOf(string $kind): ?int
    {
        return ($this->found[$kind] ??= ['id' => $this->mainCategories()->first(
            static fn (Category $category): bool => str($category->getRawOriginal('name') . ' ' . $category->translations->where('key', 'name')->implode('value', ' '))->lower()->contains(self::KINDS[$kind]),
        )?->id])['id'];
    }

    private function firstBrand(): ?int
    {
        return Brand::query()->where('status', 1)->whereIn('id', Product::query()->active()->select('brand_id'))->orderBy('id')->value('id');
    }

    /**
     * The prices that part what this shop sells into three bands. They are of its own shelves: 50 and 150 say something in riyals, and in dinars or pounds they
     * would send everybody to an empty list.
     *
     * @return array<string, int|float>
     */
    private function pricesOfTheShop(): array
    {
        if ($this->prices !== null) {
            return $this->prices;
        }

        $priced = Product::query()->active()->where('unit_price', '>', 0);
        $count = (clone $priced)->count();
        $prices = array_map(static fn (float $share): int|float => self::roundPrice((float) (clone $priced)->orderBy('unit_price')->offset((int) floor($count * $share))->value('unit_price')), self::SHARES);

        return $this->prices = $prices['a_third'] < $prices['two_thirds'] ? $prices : [];
    }

    private static function roundPrice(float $price): int|float
    {
        if ($price <= 0) {
            return 0;
        }
        $size = 10 ** floor(log10($price));
        foreach (self::ROUND_FIGURES as $figure) {
            if ($figure * $size >= $price) {
                return $figure * $size;
            }
        }

        return 10 * $size;
    }

    private function mainCategories(): Collection
    {
        return $this->categories ??= Category::query()->with('translations')->where('position', 0)
            ->whereIn('id', Product::query()->active()->select('category_id'))->orderBy('priority')->orderBy('id')->get();
    }
}
