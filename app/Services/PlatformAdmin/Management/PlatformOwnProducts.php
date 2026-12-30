<?php

namespace App\Services\PlatformAdmin\Management;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\ProductSeoRepositoryInterface;
use App\Contracts\Repositories\TranslationRepositoryInterface;
use App\Exceptions\PlatformAdminApiException;
use App\Models\Category;
use App\Models\Product;
use App\Services\Marketplace\ProductSuspension;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Media\MediaSpecifications;
use App\Services\PlatformAdmin\PlatformAdminPresenter;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformMarkets;
use App\Services\ProductService;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontCatalog;
use App\Traits\FileManagerTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The platform's OWN products of one market, looked after from the phone (F-036): their words, their pictures, whether customers see them, and a new
 * one as a draft nobody sees.
 *
 * **Neither the price, the stock, the tax nor the discount is read into an answer or written here**, and a seller's product is not found at all. What a
 * product costs and how many there are is {@see PlatformProductFigures}, behind capabilities of its own. A product without a price cannot be shown to
 * customers, which is what keeps a draft a draft until somebody priced it.
 */
final class PlatformOwnProducts
{
    use FileManagerTrait;

    public const NAME_LIMIT = 191;

    public const DESCRIPTION_LIMIT = 20000;

    public const MOST_PICTURES = 12;

    public const STATES = ['visible', 'hidden'];

    public const NO_PRICE = 'product_has_no_price';

    public const NOT_APPROVED = 'product_is_not_approved';

    public const HAS_NO_UNIT = 'product_has_no_unit';

    public const TOO_MANY_PICTURES = 'product_has_all_its_pictures';

    /** The language whose words are the product's own columns; the others are translations beside it. */
    private const OWN_LANGUAGE = 'en';

    private const OWN = 'admin';

    public function __construct(
        private readonly ProductRepositoryInterface $productRepo,
        private readonly TranslationRepositoryInterface $translationRepo,
        private readonly ProductSeoRepositoryInterface $seoRepo,
        private readonly ProductService $productService,
        private readonly ProductCodeScope $codeScope,
        private readonly PlatformMarkets $markets,
        private readonly MediaSpecifications $specifications,
    ) {
    }

    /**
     * One market's own products, newest first.
     *
     * @return array{products: list<array<string, mixed>>, total: int}
     */
    public function ofMarket(string $market, ?string $state, ?string $search, int $offset, int $limit): array
    {
        $products = $this->inMarket(market: $market)
            ->when($state !== null, static fn (Builder $query) => $query->where('status', $state === 'visible' ? 1 : 0))
            ->when($search !== null, static fn (Builder $query) => $query->where(static fn (Builder $either) => $either
                ->where('name', 'like', '%' . addcslashes((string) $search, '%_\\') . '%')
                ->orWhere('code', $search)));

        return [
            'total' => (clone $products)->count(),
            'products' => $products->orderByDesc('id')->offset($offset)->limit($limit)->get()->map(fn (Product $product): array => $this->listed(product: $product))->all(),
        ];
    }

    /** @return list<array{id: int, name: string}> the main categories a new product can be put in */
    public function categories(): array
    {
        return Category::query()->where('position', 0)->orderBy('priority')->orderBy('id')->get(['id', 'name'])
            ->map(static fn (Category $category): array => ['id' => (int) $category->id, 'name' => (string) $category->name])->all();
    }

    /** @return array<string, mixed> what fits a picture of a product */
    public function guide(): array
    {
        return $this->specifications->for(purpose: 'product')->toArray();
    }

    /** @return array<string, mixed> one product with what may be edited of it from here */
    public function read(PlatformAdminPrincipal $principal, int $productId): array
    {
        $product = $this->seenBy(principal: $principal, productId: $productId);
        $translated = $product->translations()->withoutGlobalScopes()->whereIn('key', ['name', 'description'])->get()->groupBy('locale');

        return $this->listed(product: $product) + [
            'market' => $this->marketOf(product: $product),
            'words' => array_map(static fn (string $locale): array => [
                'locale' => $locale,
                'name' => $locale === self::OWN_LANGUAGE ? (string) $product->getRawOriginal('name') : $translated->get($locale)?->firstWhere('key', 'name')?->value,
                'description' => $locale === self::OWN_LANGUAGE ? $product->getRawOriginal('details') : $translated->get($locale)?->firstWhere('key', 'description')?->value,
            ], $this->locales()),
            'pictures' => array_map(static fn (mixed $picture): string => getStorageImages(path: $picture, type: 'backend-product'), $product->images_full_url),
            'most_pictures' => self::MOST_PICTURES,
            'guide' => $this->guide(),
            'has_price' => (float) $product->unit_price > 0,
            'details' => $this->detailsOf(product: $product),
            'units' => units(),
        ];
    }

    /**
     * Rewrites what a product is called and how it is described in one language.
     *
     * @return array{market: string, product: array<string, mixed>, fields: list<string>}
     */
    public function rewrite(PlatformAdminPrincipal $principal, int $productId, string $locale, ?string $name, ?string $description): array
    {
        $product = $this->seenBy(principal: $principal, productId: $productId, forWriting: true);
        $words = array_filter(['name' => $name, 'description' => $description], static fn (?string $value): bool => $value !== null);

        if ($locale === self::OWN_LANGUAGE) {
            $this->productRepo->update(id: (string) $productId, data: array_combine(
                array_map(static fn (string $field): string => $field === 'description' ? 'details' : $field, array_keys($words)),
                array_values($words),
            ));
        } else {
            foreach ($words as $field => $value) {
                $this->translationRepo->updateData(model: Product::class, id: (string) $productId, lang: $locale, key: $field, value: $value);
            }
        }

        cacheRemoveByType(type: 'products');

        return ['market' => $this->marketOf(product: $product), 'product' => $this->read(principal: $principal, productId: $productId), 'fields' => array_keys($words)];
    }

    /** @return array<string, mixed> what the filing of a product has to say, by the rules of the panel's own form */
    public function rulesOfTheDetails(PlatformAdminPrincipal $principal, int $productId): array
    {
        $product = $this->seenBy(principal: $principal, productId: $productId);

        return [
            'code' => ['sometimes', 'required', 'regex:/^[a-zA-Z0-9]+$/', 'max:20', $this->codeScope->uniqueRuleForCode(country: $this->codeScope->countryOfProduct($product), ignoreProductId: $productId)],
            'category_id' => ['sometimes', 'required', 'integer', Rule::exists('categories', 'id')->where('position', 0)],
            'unit' => ['sometimes', 'required', 'string', Rule::in(units())],
            'minimum_order_qty' => ['sometimes', 'required', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /**
     * Files a product: its code, its main category, the unit it is sold in and the least a customer may order. What is not named stays as it is, and a new
     * main category takes the place of the smaller ones under the old one, as the panel's form leaves it when nothing is chosen under a new one.
     *
     * @param array<string, mixed> $details the validated answer of {@see rulesOfTheDetails()}
     *
     * @return array{market: string, product: array<string, mixed>, before: array<string, int|string|null>, after: array<string, int|string|null>}
     */
    public function file(PlatformAdminPrincipal $principal, int $productId, array $details): array
    {
        $product = $this->seenBy(principal: $principal, productId: $productId, forWriting: true);

        if (isset($details['unit']) && $product->product_type !== 'physical') {
            throw PlatformAdminApiException::notPossible(reason: self::HAS_NO_UNIT);
        }

        $stands = $this->detailsOf(product: $product);
        $changed = array_diff_assoc(self::figuresAsNumbers($details), $stands);

        if ($changed !== []) {
            $this->productRepo->update(id: (string) $productId, data: $changed + (isset($changed['category_id']) ? [
                'category_ids' => json_encode($this->productService->getCategoriesArray(request: self::formWith(fields: ['category_id' => $changed['category_id']]))),
                'sub_category_id' => null,
                'sub_sub_category_id' => null,
            ] : []));
            DB::afterCommit(static fn () => cacheRemoveByType(type: 'products'));
        }

        return [
            'market' => $this->marketOf(product: $product),
            'product' => $this->read(principal: $principal, productId: $productId),
            'before' => array_intersect_key($stands, $changed),
            'after' => $changed,
        ];
    }

    /** @return array{code: ?string, category_id: ?int, unit: ?string, minimum_order_qty: int} */
    private function detailsOf(Product $product): array
    {
        return [
            'code' => $product->code === null ? null : (string) $product->code,
            'category_id' => $product->category_id === null ? null : (int) $product->category_id,
            'unit' => $product->unit === null ? null : (string) $product->unit,
            'minimum_order_qty' => (int) $product->minimum_order_qty,
        ];
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return array<string, int|string>
     */
    private static function figuresAsNumbers(array $details): array
    {
        foreach (array_intersect(['category_id', 'minimum_order_qty'], array_keys($details)) as $field) {
            $details[$field] = (int) $details[$field];
        }

        return $details;
    }

    /**
     * Puts a picture on a product: as its main one, or at the end of its gallery. The file it takes the place of is kept, because an order that was
     * placed with it may still name it.
     *
     * @return array{market: string, product: array<string, mixed>, from: string, to: string}
     */
    public function picture(PlatformAdminPrincipal $principal, int $productId, UploadedFile $picture, bool $isMain): array
    {
        $product = $this->seenBy(principal: $principal, productId: $productId, forWriting: true);
        $gallery = is_array($product->images) ? $product->images : (array) json_decode((string) $product->images, true);

        if (!$isMain && count($gallery) >= self::MOST_PICTURES) {
            throw PlatformAdminApiException::notPossible(reason: self::TOO_MANY_PICTURES, extra: ['most' => self::MOST_PICTURES]);
        }

        if ($isMain) {
            $before = basename((string) $product->thumbnail);
            $after = $this->upload(dir: 'product/thumbnail/', format: 'webp', image: $picture);
            $data = ['thumbnail' => $after, 'thumbnail_storage_type' => config('filesystems.disks.default') ?? 'public'];
        } else {
            $processed = $this->productService->getProcessedUpdateAdditionalImages(request: self::formWith(files: ['images' => [$picture]]), product: $product);
            $before = (string) count($gallery);
            $after = (string) count($processed['image_names']);
            $data = ['images' => json_encode($processed['image_names']), 'color_image' => json_encode($processed['colored_image_names'])];
        }

        $this->productRepo->update(id: (string) $productId, data: $data);

        return ['market' => $this->marketOf(product: $product), 'product' => $this->read(principal: $principal, productId: $productId), 'from' => $before, 'to' => $after];
    }

    /**
     * Shows a product to customers, or hides it. The panel's switch, with the panel's rule about approval and one of this API's own: what has no price
     * is not shown from here.
     *
     * @return array{market: string, product: array<string, mixed>, from: string, to: string}
     */
    public function show(PlatformAdminPrincipal $principal, int $productId, bool $isVisible): array
    {
        $product = $this->seenBy(principal: $principal, productId: $productId, forWriting: true);
        $before = self::stateOf(product: $product);

        if ($isVisible && (float) $product->unit_price <= 0) {
            throw PlatformAdminApiException::notPossible(reason: self::NO_PRICE);
        }

        if ($isVisible && ((int) $product->request_status !== 1 || app(ProductSuspension::class)->holds(productId: $productId))) {
            throw PlatformAdminApiException::notPossible(reason: self::NOT_APPROVED);
        }

        $this->productRepo->update(id: (string) $productId, data: ['status' => (int) $isVisible]);

        return ['market' => $this->marketOf(product: $product), 'product' => $this->read(principal: $principal, productId: $productId), 'from' => $before, 'to' => $isVisible ? 'visible' : 'hidden'];
    }

    /** @return array<string, mixed> what a new product has to say, by the rules of the panel's own form for the fields it shares with it */
    public function rulesOfANewOne(string $market): array
    {
        return [
            'words' => ['required', 'array:' . implode(',', $this->locales())],
            'words.' . self::OWN_LANGUAGE . '.name' => ['required', 'string', 'max:' . self::NAME_LIMIT],
            'words.*.name' => ['nullable', 'string', 'max:' . self::NAME_LIMIT],
            'words.*.description' => ['nullable', 'string', 'max:' . self::DESCRIPTION_LIMIT],
            'code' => ['required', 'min:6', 'max:20', 'regex:/^[a-zA-Z0-9]+$/', $this->codeScope->uniqueRuleForCode(country: $this->codeScope->countryOfNewProduct(addedBy: self::OWN, requestedCountry: $market))],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'picture' => self::pictureRules(isRequired: true),
        ];
    }

    /** @return array<int, mixed> */
    public static function pictureRules(bool $isRequired): array
    {
        return (array) getRulesStringForImageValidation(
            rules: [$isRequired ? 'required' : 'nullable', 'image'],
            skipMimes: ['.svg', '.gif'],
            maxSize: getFileUploadMaxSize(unit: 'kb'),
            isDisallowed: true,
        );
    }

    /**
     * Adds a product nobody is shown: physical, without a price, without stock and hidden, for somebody at the panel to finish.
     *
     * @param array<string, mixed> $new the validated answer of {@see rulesOfANewOne()}
     *
     * @return array<string, mixed>
     */
    public function draft(PlatformAdminPrincipal $principal, string $market, array $new, UploadedFile $picture): array
    {
        $locales = $this->locales();
        $form = self::formWith(fields: [
            'lang' => $locales,
            'name' => array_map(static fn (string $locale): ?string => $new['words'][$locale]['name'] ?? null, $locales),
            'description' => array_map(static fn (string $locale): ?string => $new['words'][$locale]['description'] ?? ($locale === self::OWN_LANGUAGE ? '' : null), $locales),
            'code' => $new['code'],
            'category_id' => (int) $new['category_id'],
            'product_type' => 'physical',
            'unit' => 'pc',
            'unit_price' => 0,
            'tax' => 0,
            'tax_type' => 'percent',
            'tax_model' => 'exclude',
            'discount' => 0,
            'discount_type' => 'percent',
            'shipping_cost' => 0,
            'current_stock' => 0,
            'minimum_order_qty' => 1,
            'storefront_country' => $market,
            'meta_index' => 'index',
        ], files: ['image' => $picture]);

        $product = $this->productRepo->add(data: ['status' => 0] + $this->productService->getAddProductData(
            request: $form,
            addedBy: self::OWN,
            shopId: (int) getInHouseShopConfig('id'),
        ));
        $this->translationRepo->add(request: $form, model: Product::class, id: $product->id);
        $this->seoRepo->add(data: $this->productService->getProductSEOData(request: $form, product: $product, action: 'add'));

        return $this->read(principal: $principal, productId: (int) $product->id);
    }

    /** @return list<string> the languages a product can be written in, the one of its own columns first */
    public function locales(): array
    {
        return array_values(array_unique([self::OWN_LANGUAGE, ...webConfigList(name: 'pnc_language')]));
    }

    /**
     * @throws PlatformAdminApiException when there is no such product, it is a seller's, or it is of a market this operator does not see: one answer, so that an id
     *                                   says nothing of another market
     */
    public function seenBy(PlatformAdminPrincipal $principal, int $productId, bool $forWriting = false): Product
    {
        $product = Product::query()->where('added_by', self::OWN)->when($forWriting, static fn (Builder $query) => $query->lockForUpdate())->find($productId);

        if ($product === null || !$principal->canSee(market: $this->marketOf(product: $product))) {
            throw PlatformAdminApiException::notFound(what: 'product');
        }

        return $product;
    }

    private function inMarket(string $market): Builder
    {
        return $this->narrowed(products: Product::query()->where('added_by', self::OWN), market: $market);
    }

    /** Products of one market, whoever sells them. */
    public function narrowed(Builder $products, string $market): Builder
    {
        return match (true) {
            !ProductCountry::isTracked() => $market === $this->markets->defaultCountry() ? $products : $products->whereRaw('1 = 0'),
            $market === $this->markets->defaultCountry() => $products->where(static fn (Builder $either) => $either->where(StorefrontCatalog::COLUMN, $market)->orWhereNull(StorefrontCatalog::COLUMN)),
            default => $products->where(StorefrontCatalog::COLUMN, $market),
        };
    }

    public function marketOf(Product $product): string
    {
        return strtoupper((string) ($product->getAttribute(StorefrontCatalog::COLUMN) ?: $this->markets->defaultCountry()));
    }

    /** @return array<string, mixed> */
    private function listed(Product $product): array
    {
        return [
            'id' => (int) $product->id,
            'name' => (string) $product->getRawOriginal('name'),
            'code' => $product->code === null ? null : (string) $product->code,
            'state' => self::stateOf(product: $product),
            'picture' => $product->thumbnail ? getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') : null,
            'updated_at' => $product->updated_at === null ? null : PlatformAdminPresenter::timestamp(moment: $product->updated_at),
        ];
    }

    private static function stateOf(Product $product): string
    {
        return (int) $product->status === 1 ? 'visible' : 'hidden';
    }

    /**
     * A form as the panel's own services read one.
     *
     * @param array<string, mixed> $fields
     * @param array<string, UploadedFile|list<UploadedFile>> $files
     */
    private static function formWith(array $fields = [], array $files = []): Request
    {
        $form = Request::create(uri: '/', method: 'POST', parameters: $fields, files: $files);
        $form->files->add($files);

        return $form;
    }
}
