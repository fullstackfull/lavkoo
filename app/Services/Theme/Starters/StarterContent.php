<?php

namespace App\Services\Theme\Starters;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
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
    private const ARABIC = ['sa', 'ae', 'ar'];

    /** What a category of this kind is called, in the languages shops name theirs in. */
    private const KINDS = [
        'skin' => ['بشرة', 'skin'],
        'hair' => ['شعر', 'hair'],
        'makeup' => ['مكياج', 'ميكب', 'ميك اب', 'makeup', 'make-up', 'make up', 'cosmetic'],
        'fragrance' => ['عطور', 'عطر', 'perfume', 'fragrance'],
        'wellness' => ['العافية', 'الصحة', 'مكملات', 'wellness', 'wellbeing', 'supplement', 'vitamin'],
        'body' => ['العناية الشخصية', 'الجسم', 'استحمام', 'personal care', 'body', 'bath'],
    ];

    /** A section that stands on one of these is left out where the shop has nothing for it. */
    private const STANDS_ON = ['category_id', 'source_id', 'brand_id'];

    /** @var array<string, array{id: ?int}> */
    private array $found = [];

    /** @var array<int, string> kinds of category a section was left out for */
    private array $missing = [];

    private ?Collection $categories = null;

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
            if (in_array(null, array_intersect_key($settings, array_flip(self::STANDS_ON)), true)) {
                continue;
            }

            $sections[] = [
                'page' => $page, 'type' => $type, 'sort_order' => count($sections) + 1, 'is_visible' => true, 'settings' => $settings,
                'blocks' => array_map(fn (array $card, int $position): array => [
                    'type' => $card[0], 'sort_order' => $position + 1, 'is_visible' => true, 'settings' => $this->bound($card[1], schema: $this->registry->blockSchemaFor($card[0])),
                ], $cards, array_keys($cards)),
            ];
        }

        return $sections;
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
        return in_array($locale, self::ARABIC, true);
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
        $names = ['skin' => translate('skin_care'), 'hair' => translate('hair_care'), 'makeup' => translate('makeup'), 'fragrance' => translate('fragrance'), 'body' => translate('personal_care')];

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
                $bound = array_replace($bound, ReadyPictures::filling(key: $key, scene: $value['photo'], cut: $value['cut'] ?? 'desktop', field: $schema[$key]));
            } elseif (isset($value['brand'])) {
                $bound[$key] = $this->firstBrand();
            } elseif (isset($value['category'])) {
                $bound[$key] = $this->categoryOf($value['category']);
                if ($bound[$key] === null) {
                    $this->missing[] = $value['category'];
                }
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

    private function mainCategories(): Collection
    {
        return $this->categories ??= Category::query()->with('translations')->where('position', 0)
            ->whereIn('id', Product::query()->active()->select('category_id'))->orderBy('priority')->orderBy('id')->get();
    }
}
