<?php

namespace App\Services\Advertising;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSeo;
use App\Models\Translation;
use App\Services\Checkout\WholeCoins;
use App\Services\Platform\Policy;
use App\Services\Seo\StorefrontSeo;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Theme\LocalisedSettings;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use XMLWriter;

/**
 * The list of the goods that Google Merchant Center, the catalogue of Meta and the houses that read the same form fetch from the shop: one file for each country and
 * each language it is shown in, written by the clock and served as it lies.
 *
 * A price is the one the page of the product states, in the money of its market: these houses open the page and take the product down where the two differ.
 *
 * @phpstan-type State array{at: string, goods: int, left_out: array<string, int>}
 */
final class ProductFeed
{
    public const SWITCH = 'product_feed_is_kept';

    public const KEPT_OUT = 'kept_out_of_adverts';
    public const NO_PICTURE = 'without_a_picture';
    public const NO_PRICE = 'without_a_price';
    public const HIDDEN = 'hidden_from_search_engines';

    private const FOLDER = 'product-feeds/';
    private const STATES = self::FOLDER . 'states.json';
    private const NAMES_OF_GOOGLE = 'http://base.google.com/ns/1.0';
    private const AT_ONCE = 200;
    private const LETTERS_OF_A_TITLE = 150;
    private const LETTERS_OF_A_TEXT = 5000;
    private const MORE_PICTURES = 10;

    public function __construct(
        private readonly Policy $policy,
        private readonly AdvertisedGoods $goods,
        private readonly StorefrontSeo $addresses,
    ) {
    }

    public function isKept(): bool
    {
        return (bool) $this->policy->get(self::SWITCH) && $this->goods->isSettled();
    }

    /** @return list<array{market: string, language: string, name: string}> */
    public function files(): array
    {
        $files = [];
        foreach ($this->addresses->indexableCountries() as $market) {
            foreach (array_keys($this->addresses->addressesInEachLanguage(url: route('home'), country: $market, languageCodes: LocalisedSettings::activeLocales())) as $language) {
                $files[] = ['market' => $market, 'language' => $language, 'name' => strtolower("{$market}-{$language}")];
            }
        }

        return $files;
    }

    /** @return array<string, State> by the name of the file */
    public function states(): array
    {
        return json_decode((string) $this->disk()->get(self::STATES), true) ?: [];
    }

    public function pathOf(string $name): ?string
    {
        $isOneOfThem = $this->isKept() && array_key_exists($name, $this->states()) && in_array($name, array_column($this->files(), 'name'), true);

        return $isOneOfThem && $this->disk()->exists(self::FOLDER . $name . '.xml') ? $this->disk()->path(self::FOLDER . $name . '.xml') : null;
    }

    /** @return array<string, State> what was written */
    public function write(): array
    {
        if (!$this->isKept()) {
            return [];
        }

        $this->disk()->makeDirectory(self::FOLDER);
        $states = [];
        foreach ($this->files() as ['market' => $market, 'language' => $language, 'name' => $name]) {
            $states[$name] = StorefrontResolver::fromConfig()->contextOfRecordedCountry(countryCode: $market)
                ?->serve(callback: fn (): array => $this->writeOne(market: $market, language: $language, name: $name));
        }
        $states = array_filter($states);
        $this->disk()->put(self::STATES, json_encode($states));

        return $states;
    }

    /** @return State */
    private function writeOne(string $market, string $language, string $name): array
    {
        $draft = $this->disk()->path(self::FOLDER . $name . '.part');
        $xml = new XMLWriter();
        $xml->openUri($draft);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->writeAttribute('xmlns:g', self::NAMES_OF_GOOGLE);
        $xml->startElement('channel');
        $xml->writeElement('title', (string) getWebConfig(name: 'company_name'));
        $xml->writeElement('link', $this->addresses->canonical(url: route('home'), country: $market));
        $xml->writeElement('description', $name);

        $hidden = Schema::hasTable('product_seos') ? ProductSeo::query()->hiddenByAChoice()->pluck('product_id')->flip() : collect();
        $written = 0;
        $leftOut = [];

        Product::active()->with(['clearanceSale' => static fn ($sale) => $sale->active()])->chunkById(self::AT_ONCE, function (Collection $products) use ($xml, $market, $language, $hidden, &$written, &$leftOut): void {
            $words = $this->wordsOf(products: $products, language: $language);
            foreach ($products as $product) {
                $picture = data_get($product->thumbnail_full_url, 'path');
                $reason = match (true) {
                    !$this->goods->may(product: $product) => self::KEPT_OUT,
                    $hidden->has($product->id) => self::HIDDEN,
                    !is_string($picture) || $picture === '' => self::NO_PICTURE,
                    (float) $product->unit_price <= 0 => self::NO_PRICE,
                    default => null,
                };
                if ($reason !== null) {
                    $leftOut[$reason] = ($leftOut[$reason] ?? 0) + 1;
                    continue;
                }
                $this->writeProduct(xml: $xml, product: $product, words: $words, picture: $picture, market: $market, language: $language);
                $written++;
            }
            $xml->flush();
        }, 'products.id', 'id');

        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();
        $xml->flush();
        rename($draft, $this->disk()->path(self::FOLDER . $name . '.xml'));

        return ['at' => Carbon::now()->toIso8601String(), 'goods' => $written, 'left_out' => $leftOut];
    }

    /** @param array{names: array<int, string>, texts: array<int, string>, brands: array<int, string>, categories: array<int, string>} $words */
    private function writeProduct(XMLWriter $xml, Product $product, array $words, string $picture, string $market, string $language): void
    {
        $address = $this->addresses->addressesInEachLanguage(url: route('product', ['slug' => $product->slug]), country: $market, languageCodes: LocalisedSettings::activeLocales())[$language];
        $name = $words['names'][$product->id] ?? (string) $product->getRawOriginal('name');
        $text = $this->plain(written: $words['texts'][$product->id] ?? (string) $product->getRawOriginal('details'));
        $brand = $words['brands'][(int) $product->brand_id] ?? null;
        $barcode = $this->barcode(typed: (string) $product->barcode);
        $discount = WholeCoins::of(amount: (float) getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $product->unit_price, isPublic: true));
        $pictures = array_filter(array_map(static fn (mixed $one): mixed => data_get($one, 'path'), (array) $product->images_full_url), static fn (mixed $path): bool => is_string($path) && $path !== '' && $path !== $picture);
        $standsIn = array_filter(array_map(static fn (mixed $id): ?string => $words['categories'][(int) $id] ?? null, [$product->category_id, $product->sub_category_id, $product->sub_sub_category_id]));
        $isThere = $product->product_type === 'digital' || (int) $product->current_stock > 0;

        $xml->startElement('item');
        $this->say(xml: $xml, what: [
            'id' => (string) $product->id,
            'title' => Str::limit(Str::squish($name), self::LETTERS_OF_A_TITLE, ''),
            'description' => $text === '' ? Str::squish($name) : $text,
            'link' => $address,
            'image_link' => $picture,
            'availability' => $isThere ? 'in_stock' : 'out_of_stock',
            'price' => $this->money(amount: (float) $product->unit_price),
            'sale_price' => $discount > 0 ? $this->money(amount: (float) $product->unit_price - $discount) : null,
            'brand' => $brand,
            'gtin' => $barcode,
            'identifier_exists' => $barcode === null ? 'no' : null,
            'condition' => 'new',
            'product_type' => implode(' > ', $standsIn),
        ]);
        foreach (array_slice(array_values(array_unique($pictures)), 0, self::MORE_PICTURES) as $more) {
            $this->say(xml: $xml, what: ['additional_image_link' => $more]);
        }
        $xml->endElement();
    }

    /** @param array<string, string|null> $what */
    private function say(XMLWriter $xml, array $what): void
    {
        foreach ($what as $name => $value) {
            if ($value !== null && $value !== '') {
                // A letter that XML does not know, pasted into a description, would make the whole file unreadable.
                $xml->writeElement('g:' . $name, (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value));
            }
        }
    }

    /** The two figures the page itself states to a search engine, written as these houses read them. */
    private function money(float $amount): string
    {
        $offer = $this->addresses->offer(amount: $amount);

        return number_format((float) $offer['price'], (int) $offer['decimals'], '.', '') . ' ' . $offer['currency'];
    }

    /** @return array{names: array<int, string>, texts: array<int, string>, brands: array<int, string>, categories: array<int, string>} */
    private function wordsOf(Collection $products, string $language): array
    {
        $written = fn (string $of, Collection $ids, string $key): array => Translation::query()
            ->where(['translationable_type' => $of, 'locale' => $language, 'key' => $key])->whereIn('translationable_id', $ids)
            ->pluck('value', 'translationable_id')->filter()->all();

        $ids = $products->pluck('id');
        $brands = $products->pluck('brand_id')->filter()->unique()->values();
        $categories = $products->flatMap(static fn (Product $product): array => [$product->category_id, $product->sub_category_id, $product->sub_sub_category_id])->filter()->unique()->values();

        return [
            'names' => $written(Product::class, $ids, 'name'),
            'texts' => $written(Product::class, $ids, 'description'),
            'brands' => $written(Brand::class, $brands, 'name') + Brand::query()->toBase()->whereIn('id', $brands)->pluck('name', 'id')->all(),
            'categories' => $written(Category::class, $categories, 'name') + Category::query()->toBase()->whereIn('id', $categories)->pluck('name', 'id')->all(),
        ];
    }

    private function plain(string $written): string
    {
        $apart = (string) preg_replace(['#<(style|script)\b.*?</\1\s*>#is', '#<[^>]+>#'], ' ', $written);

        return Str::limit(Str::squish(html_entity_decode($apart, ENT_QUOTES | ENT_HTML5)), self::LETTERS_OF_A_TEXT, '');
    }

    /** A barcode whose last figure does not come out of the others is a mistake of typing, and the product is taken down for it. */
    private function barcode(string $typed): ?string
    {
        $figures = trim($typed);
        if (preg_match('/^(\d{8}|\d{12,14})$/D', $figures) !== 1) {
            return null;
        }
        $sum = 0;
        foreach (array_reverse(str_split(substr($figures, 0, -1))) as $place => $figure) {
            $sum += (int) $figure * ($place % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === (int) substr($figures, -1) ? $figures : null;
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
