<?php

namespace App\Services;


use App\Events\RestockProductNotificationEvent;
use App\Models\Color;
use App\Services\Marketplace\ProductReview\ProductChangeReview;
use App\Services\Catalog\WhatACategoryAsksOfAProduct;
use App\Services\Marketplace\ProductReview\WhatIsLookedAt;
use App\Services\Catalog\BulkImportCountry;
use App\Services\Catalog\ProductSheet;
use App\Models\Product;
use App\Services\Catalog\ReorderPoint;
use App\Services\Catalogue\ProductFacts;
use App\Services\Catalogue\PostedProductFigures;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Search\ProductSearchIndexer;
use App\Services\Seo\RulesForSearchEngines;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontCatalog;
use App\Support\AfterTheAnswer;
use App\Traits\FileManagerTrait;
use App\Utils\PlainFileName;
use Illuminate\Support\Str;
use Modules\TaxModule\app\Models\SystemTaxSetup;
use Modules\TaxModule\app\Models\Tax;
use Modules\TaxModule\app\Models\Taxable;
use Rap2hpoutre\FastExcel\FastExcel;
use App\Services\Catalog\ProductCodeScope;
class ProductService
{
    use FileManagerTrait;

    public function __construct(
        private readonly Color $color,
        private readonly DigitalProductFileService $digitalFiles,
        private readonly SellerMarketScope $sellerMarkets,
    ) {
    }

    public function getProcessedImages(object $request): array
    {
        $colorImageSerial = [];
        $imageNames = [];
        $storage = config('filesystems.disks.default') ?? 'public';
        if ($request->has('colors_active') && $request->has('colors') && count($request['colors']) > 0) {
            foreach ($request['colors'] as $color) {
                $color_ = Str::replace('#', '', $color);
                $imgKey = 'color_image_' . $color_;
                $file = $request->file($imgKey);
                $inputImage = $request->input($imgKey);
                if ($file) {
                    $image = $this->upload(dir: 'product/', format: 'webp', image: $file);
                } elseif ($inputImage) {
                    $image = is_array($inputImage) ? $inputImage[0] : $inputImage;
                } else {
                    continue;
                }
                $colorImageSerial[] = [
                    'color' => $color_,
                    'image_name' => $image,
                    'storage' => $storage,
                ];
                $imageNames[] = [
                    'image_name' => $image,
                    'storage' => $storage,
                ];
            }
        }
        if ($request->file('images')) {
            foreach ($request->file('images') as $image) {
                $images = $this->upload(dir: 'product/', format: 'webp', image: $image);
                $imageNames[] = [
                    'image_name' => $images,
                    'storage' => $storage,
                ];
                if ($request->has('colors_active') && $request->has('colors') && count($request['colors']) > 0) {
                    $colorImageSerial[] = [
                        'color' => null,
                        'image_name' => $images,
                        'storage' => $storage,
                    ];
                }
            }
        }
        $existingImages = $request->input('existing_images', []);
        if (!empty($existingImages)) {
            foreach ($request->existing_images as $image) {
                $colorImageSerial[] = [
                    'color' => null,
                    'image_name' => $image,
                    'storage' => $storage,
                ];

                $imageNames[] = [
                    'image_name' => $image,
                    'storage' => $storage,
                ];
            }
        }
        return [
            'image_names' => $imageNames ?? [],
            'colored_image_names' => $colorImageSerial ?? []
        ];

    }

    public function getProcessedUpdateImages(object $request, object $product): array
    {
        $productImages = collect(json_decode($product->images, true))
            ->unique('image_name')
            ->values()->toArray();

        $colorImageArray = [];
        $storage = config('filesystems.disks.default') ?? 'public';
        $dbColorImage = $product->color_image ? json_decode($product->color_image, true) : [];
        if ($request->has('colors_active') && $request->has('colors') && count($request->colors) > 0) {
            if (!$dbColorImage) {
                foreach ($productImages as $image) {
                    $image = is_string($image) ? $image : (array)$image;
                    $dbColorImage[] = [
                        'color' => null,
                        'image_name' => is_array($image) ? $image['image_name'] : $image,
                        'storage' => $image['storage'] ?? $storage,
                    ];
                }
            }

            $dbColorImageFinal = [];
            if ($dbColorImage) {
                foreach ($dbColorImage as $colorImage) {
                    if ($colorImage['color']) {
                        $dbColorImageFinal[] = $colorImage['color'];
                    }
                }
            }

            $inputColors = [];
            foreach ($request->colors as $color) {
                $inputColors[] = str_replace('#', '', $color);
            }
            $colorImageArray = $dbColorImage;

            foreach ($inputColors as $color) {
                $image = 'color_image_' . $color;
                if (!in_array($color, $dbColorImageFinal, strict: true)) {
                    if ($request->file($image)) {
                        $imageName = $this->upload(dir: 'product/', format: 'webp', image: $request->file($image));
                        $productImages[] = [
                            'image_name' => $imageName,
                            'storage' => $storage,
                        ];
                        $colorImages = [
                            'color' => $color,
                            'image_name' => $imageName,
                            'storage' => $storage,
                        ];
                        $colorImageArray[] = $colorImages;
                    }
                } else if ($dbColorImage && in_array($color, $dbColorImageFinal, strict: true) && $request->has($image) && $request->file($image)) {
                    $dbColorFilterImages = [];
                    foreach ($dbColorImage as $colorImage) {
                        if ($colorImage['color'] === $color) {
                            if (!app(ProductChangeReview::class)->keepsThePictures()) {
                                $this->delete(filePath: 'product/' . $colorImage['image_name']);
                            }
                            $imageName = $this->upload(dir: 'product/', format: 'webp', image: $request->file($image));

                            $productImages = collect($productImages)->filter(function ($productImageItem) use ($colorImage) {
                                if (is_array($productImageItem) && isset($productImageItem['image_name'])) {
                                    return $productImageItem['image_name'] != $colorImage['image_name'];
                                }
                                return $productImageItem != $colorImage['image_name'];
                            })->values()->toArray();


                            $dbColorFilterImages = collect($dbColorImage)->filter(function ($dbColorImageItem) use ($colorImage) {
                                return $dbColorImageItem['image_name'] != $colorImage['image_name'];
                            })->values()->toArray();

                            $productImages[] = [
                                'image_name' => $imageName,
                                'storage' => $storage,
                            ];

                            $colorImageArray = collect($colorImageArray)->filter(function ($colorItem) use ($color, $colorImage) {
                                return $colorItem['color'] !== $color && $colorItem['image_name'] !== $colorImage['image_name'];
                            })->values()->toArray();

                            $colorImages = [
                                'color' => $color,
                                'image_name' => $imageName,
                                'storage' => $storage,
                            ];
                            $colorImageArray[] = $colorImages;
                        }
                    }
                    $dbColorImage = $dbColorFilterImages;
                }
            }
        }

        foreach ($dbColorImage as $colorImage) {
            $image = is_string($colorImage) ? $colorImage : (array)$colorImage;
            $productImages[] = [
                'image_name' => is_array($image) ? $image['image_name'] : $image,
                'storage' => $image['storage'] ?? $storage,
            ];
        }
        $requestColors = [];
        if ($request->has('colors_active') && $request->has('colors') && count($request->colors) > 0) {
            foreach ($request['colors'] as $color) {
                $requestColors[] = str_replace('#', '', $color);
            }
        }

        foreach ($colorImageArray as $colorImage) {
            if (!in_array($colorImage['color'], $requestColors, strict: true)) {
                $productImages[] = [
                    'image_name' => $colorImage['image_name'],
                    'storage' => $colorImage['storage'] ?? $storage,
                ];
            }
        }

        $colorImageArray = collect($colorImageArray)->map(function ($colorImage) use ($requestColors) {
            if (!in_array($colorImage['color'], $requestColors, strict: true)) {
                $colorImage['color'] = null;
            }
            return $colorImage;
        })->sortByDesc(function ($colorImage) {
            return !is_null($colorImage['color']);
        })->values()->toArray();

        if ($request->file('images')) {
            foreach ($request->file('images') as $image) {
                $imageName = $this->upload(dir: 'product/', format: 'webp', image: $image);
                $productImages[] = [
                    'image_name' => $imageName,
                    'storage' => $storage,
                ];
                if ($request->has('colors_active') && $request->has('colors') && count($request->colors) > 0) {
                    $colorImageArray[] = [
                        'color' => null,
                        'image_name' => $imageName,
                        'storage' => $storage,
                    ];
                }
            }
        }
        $productImages = collect($productImages)->unique('image_name')->values()->toArray();

        return [
            'image_names' => $productImages ?? [],
            'colored_image_names' => $colorImageArray ?? []
        ];
    }


    public function getProcessedUpdateAdditionalImages(object $request, object $product): array
    {
        $productImages = collect(json_decode($product->images, true))
            ->unique('image_name')
            ->values()->toArray();

        $colorImageArray = [];
        $storage = config('filesystems.disks.default') ?? 'public';
        $dbColorImage = $product->color_image ? json_decode($product->color_image, true) : [];

        if ($request->has('images') && count($request->images) > 0) {
            if (!$dbColorImage) {
                foreach ($productImages as $image) {
                    $image = is_string($image) ? $image : (array)$image;
                    $dbColorImage[] = [
                        'color' => null,
                        'image_name' => is_array($image) ? $image['image_name'] : $image,
                        'storage' => $image['storage'] ?? $storage,
                    ];
                }
            }
        }

        if ($request->file('images')) {
            foreach ($request->file('images') as $image) {
                $imageName = $this->upload(dir: 'product/', format: 'webp', image: $image);
                $productImages[] = [
                    'image_name' => $imageName,
                    'storage' => $storage,
                ];
                if ($product->product_type === 'physical' && count($dbColorImage) > 0) {
                    $dbColorImage[] = [
                        'color' => null,
                        'image_name' => $imageName,
                        'storage' => $storage,
                    ];
                }
            }
        }
        $productImages = collect($productImages)->unique('image_name')->values()->toArray();

        return [
            'image_names' => $productImages ?? [],
            'colored_image_names' => $dbColorImage ?? []
        ];
    }

    /**
     * The "frequently bought together" ids the form posted, sanitised to a comma-separated list of
     * positive integers. A form that does not carry the field at all (an older or partial form)
     * must not wipe an existing selection, so the absent case returns null and the caller's array
     * simply keeps what is stored.
     */
    private function getBoughtTogetherIds(object $request): ?string
    {
        if (!$request->has('bought_together_ids')) {
            return null;
        }

        $ids = array_values(array_unique(array_filter(
            array_map('intval', explode(',', (string) $request['bought_together_ids'])),
            fn ($id) => $id > 0,
        )));

        return $ids === [] ? null : implode(',', array_slice($ids, 0, 12));
    }

    /**
     * The barcode as typed, digits and dashes only.
     *
     * A scanner types what it reads, spaces included, and a stray space makes the stored value miss
     * every later lookup. An empty box stores NULL rather than '' so "has no barcode" is one value.
     */
    private function getBarcode(object $request): ?string
    {
        $barcode = preg_replace('/[^0-9A-Za-z\-]/', '', (string) $request['barcode']);

        return $barcode !== '' ? mb_substr($barcode, 0, 64) : null;
    }

    public function getCategoriesArray(object $request): array
    {
        $category = [];
        if ($request['category_id'] != null) {
            $category[] = [
                'id' => $request['category_id'],
                'position' => 1,
            ];
        }
        if ($request['sub_category_id'] != null) {
            $category[] = [
                'id' => $request['sub_category_id'],
                'position' => 2,
            ];
        }
        if ($request['sub_sub_category_id'] != null) {
            $category[] = [
                'id' => $request['sub_sub_category_id'],
                'position' => 3,
            ];
        }
        return $category;
    }

    public function getColorsObject(object $request): bool|string
    {
        if ($request->has('colors_active') && $request->has('colors') && count($request['colors']) > 0) {
            $colors = $request['product_type'] == 'physical' ? json_encode($request['colors']) : json_encode([]);
        } else {
            $colors = json_encode([]);
        }
        return $colors;
    }

    public function getSlug(object $request): string
    {
        return Str::slug($request['name'][array_search('en', $request['lang'])], '-') . '-' . Str::random(6);
    }

    public function getChoiceOptions(object $request): array
    {
        $choice_options = [];
        if ($request->has('choice') && $request->has('choice_no')) {
            foreach ($request->choice_no as $key => $no) {
                $str = 'choice_options_' . $no;
                $optionValues = is_array($request[$str] ?? null) ? $request[$str] : [];
                // An attribute whose option values were removed on the form before saving arrives
                // here as null/empty. Skip it instead of calling implode() on null (TypeError -> 500)
                // and instead of persisting an empty, unusable variation attribute.
                if (count($optionValues) === 0) {
                    continue;
                }
                $item = [];
                $item['name'] = 'choice_' . $no;
                $item['title'] = $request->choice[$key] ?? ('choice_' . $no);
                $item['options'] = array_values(array_filter(
                    explode(',', implode('|', $optionValues)),
                    fn($value) => trim((string)$value) !== ''
                ));
                $choice_options[] = $item;
            }
        }
        return $choice_options;
    }

    public function getOptions(object $request): array
    {
        $options = [];
        if ($request->has('colors_active') && $request->has('colors') && count($request->colors) > 0) {
            $options[] = $request->colors;
        }
        if ($request->has('choice_no')) {
            foreach ($request->choice_no as $no) {
                $name = 'choice_options_' . $no;
                $optionValues = is_array($request[$name] ?? null) ? $request[$name] : [];
                $myString = implode('|', $optionValues);
                $optionArray = array_filter(explode(',', $myString), function ($value) {
                    return $value !== '';
                });
                // Skip an attribute whose options were removed before saving; otherwise its empty
                // value set collapses the whole cartesian product and silently wipes every variation.
                if (count($optionArray) === 0) {
                    continue;
                }
                $options[] = array_values($optionArray);
            }
        }
        return $options;
    }

    public function getCombinations(array $arrays): array
    {
        $result = [[]];
        foreach ($arrays as $property => $property_values) {
            $tmp = [];
            foreach ($result as $result_item) {
                foreach ($property_values as $property_value) {
                    $tmp[] = array_merge($result_item, [$property => $property_value]);
                }
            }
            $result = $tmp;
        }
        return $result;
    }

    public function getSkuCombinationView(object $request, ?object $product = null): string
    {
        $colorsActive = ($request->has('colors_active') && $request->has('colors') && count($request['colors']) > 0) ? 1 : 0;
        $unitPrice = $request['unit_price'];
        $productName = $request['name'][array_search('en', $request['lang'] ?? [])];
        $options = $this->getOptions(request: $request);
        $combinations = $this->getCombinations(arrays: $options);
        $combinations = $this->generatePhysicalVariationCombination(request: $request, options: $options, combinations: $combinations, product: $product);
        $generatedCombinations = json_decode($request->generated_combinations ?? '[]', true);
        $generatedCombinations = is_array($generatedCombinations) && !empty($generatedCombinations) ? collect($generatedCombinations)->filter(fn($item) => isset($item['option']))->keyBy(fn($item) => strtolower($item['option']))->toArray() : [];

        foreach ($combinations as &$combination) {
            $key = strtolower($combination['type']);
            if (!empty($generatedCombinations[$key])) {
                $combination['price'] = round($generatedCombinations[$key]['price']);
                $combination['sku']   = $generatedCombinations[$key]['sku']   ?? $combination['sku'];
                $combination['qty']   = $generatedCombinations[$key]['stock'] ?? $combination['qty'];
            }
        }
        if ($product) {
            return view('admin-views.product.partials._edit-sku-combinations', compact('combinations', 'unitPrice', 'colorsActive', 'productName'))->render();
        } else {
            return view('admin-views.product.partials._sku-combinations', compact('combinations', 'unitPrice', 'colorsActive', 'productName'))->render();
        }
    }

    public function getVariations(object $request, array $combinations): array
    {
        $variations = [];
        if (isset($combinations[0]) && count($combinations[0]) > 0) {
            foreach ($combinations as $combination) {
                $str = '';
                foreach ($combination as $combinationKey => $item) {
                    if ($combinationKey > 0) {
                        $str .= '-' . str_replace(' ', '', $item);
                    } else {
                        if ($request->has('colors_active') && $request->has('colors') && count($request['colors']) > 0) {
                            $colorRow = $this->color->where('code', $item)->first();
                            // Fall back to the raw code if a selected color was removed from the catalog,
                            // instead of reading ->name on null (Error -> 500) when saving.
                            $str .= $colorRow->name ?? str_replace(' ', '', (string)$item);
                        } else {
                            $str .= str_replace(' ', '', $item);
                        }
                    }
                }
                $item = [];
                $item['type'] = $str;
                $item['price'] = $this->amountAsStored(typed: abs($request['price_' . str_replace('.', '_', $str)]));
                $item['sku'] = $request['sku_' . str_replace('.', '_', $str)];
                // `abs()` is left here on purpose. It is now unreachable with anything but a non-negative number --
                // `PostedProductFigures::rules()` names every posted `qty_*` field -- so it changes no value;
                // dropping it would change the TYPE stored in the variation JSON, from the number `abs('3')` gives to the
                // string `'3'` that was posted, and every reader of that JSON would have to be re-measured for it.
                $item['qty'] = abs($request['qty_' . str_replace('.', '_', $str)]);
                $variations[] = $item;
            }
        }

        return $variations;
    }

    public function getTotalQuantity(array $variations): int
    {
        $sum = 0;
        foreach ($variations as $item) {
            if (isset($item['qty'])) {
                $sum += $item['qty'];
            }
        }
        return $sum;
    }

    public function getCategoryDropdown(object $request, object $categories): string
    {
        $dropdown = '<option value="' . 0 . '" disabled selected>---' . translate("Select") . '---</option>';
        foreach ($categories as $row) {
            if ($row->id == $request['sub_category']) {
                $dropdown .= '<option value="' . $row->id . '" selected >' . $row->defaultName . '</option>';
            } else {
                $dropdown .= '<option value="' . $row->id . '">' . $row->defaultName . '</option>';
            }
        }

        return $dropdown;
    }

    public function deleteImages(object $product): bool
    {
        $filePaths = [];
        foreach (json_decode($product['images'], true) as $image) {
            $filePaths[] = '/product/' . (isset($image['image_name']) ? $image['image_name'] : $image);
        }
        $filePaths[] = '/product/thumbnail/' . $product['thumbnail'];
        $this->deleteAll(filePaths: $filePaths);

        return true;
    }

    public function deletePreviewFile(object $product): bool
    {
        if ($product['preview_file']) {
            $this->delete(filePath: '/product/preview/' . $product['preview_file']);
        }
        return true;
    }

    /** The names of the image files a product holds: its gallery and its colour images. */
    public function imageNames(object $product): array
    {
        $names = [];
        foreach ((array)json_decode($product['images'] ?? '[]', true) as $image) {
            $names[] = is_array($image) ? ($image['image_name'] ?? null) : $image;
        }
        foreach ((array)json_decode($product['color_image'] ?? '[]', true) as $image) {
            $names[] = is_array($image) ? ($image['image_name'] ?? null) : null;
        }

        return array_values(array_filter($names, 'is_string'));
    }

    /**
     * Whether a request removes a colour image: by the colour it names or by the image name it names. Both are compared as text, so two colours that are the same number
     * (`000000` and `0E0000`) and two names that are (`10` and `1e1`) stay apart, and an entry with no colour is never matched by a request with none.
     */
    public function isRemovedColorImage(object $entry, mixed $color, mixed $name): bool
    {
        return (is_string($color) && $color !== '' && ($entry->color ?? null) === $color)
            || (is_string($name) && $name !== '' && ($entry->image_name ?? null) === $name);
    }

    public function deleteImage(object $request, object $product): array
    {
        $colors = json_decode($product['colors']);
        $color_image = json_decode($product['color_image']);
        $images = [];
        $imageNames = [];
        $color_images = [];
        if ($colors && $color_image) {
            foreach ($color_image as $img) {
                if (!$this->isRemovedColorImage(entry: $img, color: $request['color'], name: $request['name'])) {
                    $imageNames[] = $img->image_name;
                    $color_images[] = [
                        'color' => $img->color != null ? $img->color : null,
                        'image_name' => $img->image_name,
                        'storage' => $img?->storage ?? 'public',
                    ];
                }
            }

            foreach (json_decode($product['images']) as $image) {
                $imageName = $image?->image_name ?? $image;
                if ($imageName !== $request['name'] && !in_array($imageName, $imageNames, strict: true)) {
                    $color_images[] = [
                        'color' => null,
                        'image_name' => $imageName,
                        'storage' => $image?->storage ?? 'public',
                    ];
                }
            }
        }

        foreach (json_decode($product['images']) as $image) {
            $imageName = $image?->image_name ?? $image;
            if ($imageName !== $request['name']) {
                $images[] = $image;
            }
        }

        return [
            'images' => $images,
            'color_images' => $color_images
        ];
    }

    public function getAddProductData(object $request, string $addedBy, int|string $shopId): array
    {
        $storage = config('filesystems.disks.default') ?? 'public';
        $processedImages = $this->getProcessedImages(request: $request); //once the images are processed do not call this function again just use the variable
        $combinations = $this->getCombinations($this->getOptions(request: $request));
        $variations = $this->getVariations(request: $request, combinations: $combinations);
        $stockCount = isset($combinations[0]) && count($combinations[0]) > 0 ? $this->getTotalQuantity(variations: $variations) : (integer)$request['current_stock'];

        $digitalFile = '';
        if ($request['product_type'] == 'digital' && $request['digital_product_type'] == 'ready_product' && $request['digital_file_ready']) {
            $digitalFile = $this->digitalFiles->store(file: $request['digital_file_ready']);
        }

        $previewFile = $request['product_type'] == 'digital' && $request->existing_preview_file ? $request->existing_preview_file : '';
        if ($request['product_type'] == 'digital' && $request->has('preview_file') && $request['preview_file']) {
            $previewFile = $this->fileUpload(dir: 'product/preview/', format: $request['preview_file']->getClientOriginalExtension(), file: $request['preview_file']);
        }

        $digitalFileOptions = $this->getDigitalVariationOptions(request: $request);
        $digitalFileCombinations = $this->getDigitalVariationCombinations(arrays: $digitalFileOptions);

        // The admin names the country on the form; a seller works in a market and the product is saved in it (K-04). A seller with
        // no market grant adds nothing, so the insert is the one it always was and the column keeps the table's own default.
        $countryAttributes = $addedBy == 'admin'
            ? ProductCountry::newProductAttributes(requestedCountry: $request['storefront_country'])
            : $this->sellerMarkets->newProductAttributes();
        // The company that sells the product follows from its country, through the registry, so the admin chooses the country once and never types the
        // company. Nothing while legal entities are off, before the products migration has run, or while the country has no registered company.
        $entityAttributes = app(LegalEntityRegistry::class)->newProductAttributes(country: $countryAttributes[StorefrontCatalog::COLUMN] ?? null);

        return $countryAttributes + $entityAttributes + ReorderPoint::attributes(form: $request) + [
            'added_by' => $addedBy,
            'user_id' => $addedBy == 'admin' ? auth('admin')->id() : auth('seller')->id(),
            'shop_id' => $shopId,
            'name' => $request['name'][array_search('en', $request['lang'])],
            'code' => $request['code'],
            'barcode' => $this->getBarcode(request: $request),
            'slug' => $this->getSlug($request),
            'category_ids' => json_encode($this->getCategoriesArray(request: $request)),
            // Companion products the merchant picked for the "frequently bought together" panel,
            // kept as an ordered id list; empty means "use what customers actually buy together".
            'bought_together_ids' => $this->getBoughtTogetherIds(request: $request),
            'category_id' => $request['category_id'],
            'sub_category_id' => $request['sub_category_id'],
            'sub_sub_category_id' => $request['sub_sub_category_id'],
            'brand_id' => $request['product_type'] == "physical" ? ( $request['brand_id'] ?? null) : null,
            'unit' => $request['product_type'] == 'physical' ? $request['unit'] : null,
            'digital_product_type' => $request['product_type'] == 'digital' ? $request['digital_product_type'] : null,
            'digital_file_ready' => $digitalFile,
            'digital_file_ready_storage_type' => $digitalFile ? $storage : null,
            'product_type' => $request['product_type'],
            'details' => $request['description'][array_search('en', $request['lang'])],
            'colors' => $this->getColorsObject(request: $request),
            'choice_options' => $request['product_type'] == 'physical' ? json_encode($this->getChoiceOptions(request: $request)) : json_encode([]),
            'variation' => $request['product_type'] == 'physical' ? json_encode($variations) : json_encode([]),
            'digital_product_file_types' => $request->has('extensions_type') ? $request->get('extensions_type') : [],
            'digital_product_extensions' => $digitalFileCombinations,
            'unit_price' => $this->amountAsStored(typed: $request['unit_price']),
            'purchase_price' => 0,
            'tax' => $request['tax_type'] == 'flat' ? $this->amountAsStored(typed: $request['tax']) : $request['tax'],
            'tax_type' => $request->get('tax_type', 'percent'),
            'tax_model' => $request['tax_model'],
            'discount' => $request['discount_type'] == 'flat' ? $this->amountAsStored(typed: $request['discount']) : $request['discount'],
            'discount_type' => $request['discount_type'],
            'attributes' => $request['product_type'] == 'physical' ? json_encode($request['choice_attributes']) : json_encode([]),
            // `abs()` stood here. It was reached with the posted string itself, so a variant quantity of 'banana' or '' was
            // `abs(): Argument #1 ($num) must be of type int|float, string given` -- a 500 on the form -- and a posted -5
            // became a shelf of +5. `PostedProductFigures::rules()` now refuses both before this line, which
            // leaves `abs()` with nothing to do on a sum of figures that cannot be negative.
            'current_stock' => $request['product_type'] == 'physical' ? $stockCount : 999999999,
            'minimum_order_qty' => $request['minimum_order_qty'],
            'video_provider' => 'youtube',
            'video_url' => $request['video_url'],
            'status' => $addedBy == 'admin' ? 1 : 0,
            'request_status' => $addedBy == 'admin' ? 1 : app(WhatIsLookedAt::class)->firstState([$request['category_id'], $request['sub_category_id'], $request['sub_sub_category_id']], (int) auth('seller')->id()),
            'shipping_cost' => $request['product_type'] == 'physical' ? $this->amountAsStored(typed: $request['shipping_cost']) : 0,
            'multiply_qty' => ($request['product_type'] == 'physical') ? ($request['multiply_qty'] == 'on' ? 1 : 0) : 0, //to be changed in form multiply_qty
            'color_image' => json_encode($processedImages['colored_image_names']),
            'images' => json_encode($processedImages['image_names']),
            'thumbnail' => $request->has('image') ? $this->upload(dir: 'product/thumbnail/', format: 'webp', image: $request['image']) : $request->existing_thumbnail,
            'thumbnail_storage_type' => $request->has('image') ? $storage : null,
            'preview_file' => $previewFile,
            'preview_file_storage_type' => $request->has('image') ? $storage : $request->get('existing_preview_file_storage_type', null),
            'meta_title' => $request['meta_title'],
            'meta_description' => $request['meta_description'],
            'meta_image' => $request->has('meta_image') ? $this->upload(dir: 'product/meta/', format: 'webp', image: $request['meta_image']) : $request->existing_meta_image,
        ];
    }

    public function getUpdateProductData(object $request, object $product, string $updateBy): array
    {
        $storage = config('filesystems.disks.default') ?? 'public';
        $processedImages = $this->getProcessedUpdateImages(request: $request, product: $product);
        $combinations = $this->getCombinations($this->getOptions(request: $request));
        $variations = $this->getVariations(request: $request, combinations: $combinations);
        $stockCount = isset($combinations[0]) && count($combinations[0]) > 0 ? $this->getTotalQuantity(variations: $variations) : (integer)$request['current_stock'];

        if ($request->has('extensions_type') && $request->has('digital_product_variant_key')) {
            $digitalFile = null;
        } else {
            $digitalFile = $product['digital_file_ready'];
        }
        if ($request['product_type'] == 'digital') {
            if ($request['digital_product_type'] == 'ready_product' && $request->hasFile('digital_file_ready')) {
                $digitalFile = $this->digitalFiles->replace(oldName: $product['digital_file_ready'], file: $request['digital_file_ready']);
            } elseif (($request['digital_product_type'] == 'ready_after_sell') && $product['digital_file_ready']) {
                $digitalFile = null;
                // $this->delete(filePath: 'product/digital-product/' . $product['digital_file_ready']);
            }
        } elseif ($request['product_type'] == 'physical' && $product['digital_file_ready']) {
            $digitalFile = null;
            // $this->delete(filePath: 'product/digital-product/' . $product['digital_file_ready']);
        }

        $digitalFileOptions = $this->getDigitalVariationOptions(request: $request);
        $digitalFileCombinations = $this->getDigitalVariationCombinations(arrays: $digitalFileOptions);

        $dataArray = [
            'name' => $request['name'][array_search('en', $request['lang'])],
            'code' => $request['code'],
            'barcode' => $this->getBarcode(request: $request),
            'product_type' => $request['product_type'],
            'category_ids' => json_encode($this->getCategoriesArray(request: $request)),
            'category_id' => $request['category_id'],
            'sub_category_id' => $request['sub_category_id'],
            'sub_sub_category_id' => $request['sub_sub_category_id'],
            'brand_id' => $request['product_type'] == "physical" ? ($request['brand_id'] ?? null) : null,
            'unit' => $request['product_type'] == 'physical' ? $request['unit'] : null,
            'digital_product_type' => $request['product_type'] == 'digital' ? $request['digital_product_type'] : null,
            'details' => $request['description'][array_search('en', $request['lang'])],
            'colors' => $this->getColorsObject(request: $request),
            'choice_options' => $request['product_type'] == 'physical' ? json_encode($this->getChoiceOptions(request: $request)) : json_encode([]),
            'variation' => $request['product_type'] == 'physical' ? json_encode($variations) : json_encode([]),
            'digital_product_file_types' => $request->has('extensions_type') ? $request->get('extensions_type') : [],
            'digital_product_extensions' => $digitalFileCombinations,
            'unit_price' => $this->amountAsStored(typed: $request['unit_price']),
            'tax' => $request['tax_type'] == 'flat' ? $this->amountAsStored(typed: $request['tax']) : $request['tax'],
            'tax_type' => $request['tax_type'],
            'tax_model' => $request['tax_model'],
            'discount' => $request['discount_type'] == 'flat' ? $this->amountAsStored(typed: $request['discount']) : $request['discount'],
            'discount_type' => $request['discount_type'],
            'attributes' => $request['product_type'] == 'physical' ? json_encode($request['choice_attributes']) : json_encode([]),
            // `abs()` stood here. It was reached with the posted string itself, so a variant quantity of 'banana' or '' was
            // `abs(): Argument #1 ($num) must be of type int|float, string given` -- a 500 on the form -- and a posted -5
            // became a shelf of +5. `PostedProductFigures::rules()` now refuses both before this line, which
            // leaves `abs()` with nothing to do on a sum of figures that cannot be negative.
            'current_stock' => $request['product_type'] == 'physical' ? $stockCount : 999999999,
            'minimum_order_qty' => $request['minimum_order_qty'],
            'video_provider' => 'youtube',
            'video_url' => $request['video_url'],
            'multiply_qty' => ($request['product_type'] == 'physical') ? ($request['multiply_qty'] == 'on' ? 1 : 0) : 0,
            'color_image' => json_encode($processedImages['colored_image_names']),
            'images' => json_encode($processedImages['image_names']),
            'digital_file_ready' => $digitalFile,
            'digital_file_ready_storage_type' => $request->has('digital_file_ready') ? $storage : $product['digital_file_ready_storage_type'],
            'meta_title' => $request['meta_title'],
            'meta_description' => $request['meta_description'],
            'meta_image' => $request->file('meta_image') ? $this->update(dir: 'product/meta/', oldImage: $product['meta_image'], format: 'png', image: $request['meta_image']) : $product['meta_image'],
        ];

        if ($request->file('image')) {
            $dataArray += [
                'thumbnail' => $this->update(dir: 'product/thumbnail/', oldImage: app(ProductChangeReview::class)->keepsThePictures() ? null : $product['thumbnail'], format: 'webp', image: $request['image'], fileType: 'image'),
                'thumbnail_storage_type' => $storage
            ];
        }
        if ($request->file('preview_file')) {
            $dataArray += [
                'preview_file' => $this->update(dir: 'product/preview/', oldImage: $product['preview_file'], format: $request['preview_file']->getClientOriginalExtension(), image: $request['preview_file'], fileType: 'file'),
                'preview_file_storage_type' => $storage
            ];
        }
        if ($request['product_type'] == 'physical' && $product['preview_file']) {
            $this->delete(filePath: '/product/preview/' . $product['preview_file']);
            $dataArray += [
                'preview_file' => null,
            ];
        }

        if ($updateBy == 'seller' && getWebConfig(name: 'product_wise_shipping_cost_approval') == 1 && $product->shipping_cost != $this->amountAsStored(typed: $request->shipping_cost)) {
            $dataArray += [
                'temp_shipping_cost' => $this->amountAsStored(typed: $request->shipping_cost),
                'is_shipping_cost_updated' => 0,
                'shipping_cost' => $product->shipping_cost,
            ];
        } else {
            $dataArray += [
                'shipping_cost' => $request['product_type'] == 'physical' ? $this->amountAsStored(typed: $request['shipping_cost']) : 0,
            ];
        }
        if ($updateBy == 'seller' && $product->request_status == 2) {
            $dataArray += [
                'request_status' => 0
            ];
        }
        if ($updateBy == 'admin' && $product->added_by == 'seller' && ($product->request_status == 2 || $product->request_status == 0)) {
            $dataArray += [
                'request_status' => 1
            ];
        }

        // Only written when the form actually carried the field: a partial form (or an older one)
        // must not silently wipe the companions a merchant picked.
        if ($request->has('bought_together_ids')) {
            $dataArray['bought_together_ids'] = $this->getBoughtTogetherIds(request: $request);
        }

        return $dataArray + ReorderPoint::attributes(form: $request);
    }

    /**
     * The file name a bulk import sheet's thumbnail cell holds: the name after the folder ("thumbnail/photo.png" is photo.png), split on a
     * slash or a backslash, and only when it is one plain name; a cell that is anything else (a way up, a path) is the default image.
     */
    public static function importedFileName(mixed $cell): string
    {
        $parts = preg_split('/[\/\\\\]/', trim((string) $cell)) ?: [];

        return PlainFileName::of($parts[1] ?? $parts[0] ?? null) ?? 'def.png';
    }

    /**
     * A generated SKU for an imported row, free in the country that row will be saved in.
     *
     * The country is the caller's because only the caller knows it: B-08 gave the import screen a country CHOICE, so the rows of a sheet no
     * longer all land in the default storefront's catalogue. While this read the table default, a sheet imported into Kuwait had its codes
     * checked against the SAUDI catalogue -- so a generated code could be one an existing Kuwaiti product already held, which is the single
     * thing the country-scoped codes switch promises cannot happen, and a code a Saudi product held was re-rolled for no reason.
     *
     * Null is the table default, which is every caller that chooses nothing and every installation with the switch off.
     */
    public function getUniqueProductSKUCode(?string $country = null): string
    {
        $code = strtoupper(Str::random('6'));
        if (!app(ProductCodeScope::class)->generatedCodeIsFree(code: $code, country: $country ?? HomeCountry::code())) {
            return self::getUniqueProductSKUCode(country: $country);
        }
        return $code;
    }

    /**
     * A sheet names no attributes, so a product whose category asks for some waits until it has them.
     *
     * @param list<int|string|null> $categories the category of the line and the ones beneath it
     */
    private function firstStateOfALine(array $categories, int $sellerId): int
    {
        return app(WhatACategoryAsksOfAProduct::class)->missingOf(categoryId: $categories[0], attributes: []) !== []
            ? 0
            : app(WhatIsLookedAt::class)->firstState(categoryIds: $categories, sellerId: $sellerId);
    }

    /**
     * A typed amount as its row stores it: in the money of the market the row is in, which is the one in force on the forms and the one named
     * here for a sheet, whose rows all land in one country whichever screen sent it.
     */
    private function amountAsStored(mixed $typed, ?string $country = null): float|int
    {
        return withinTheMarketOf(
            market: $country,
            callback: static fn (): float|int => PostedProductFigures::asStored(converted: currencyConverter(amount: $typed)),
        );
    }

    public function getImportBulkProductData(object $request, string $addedBy, int|string $shopId): array
    {
        // The country the operator chose on the import screen, which decides both the refusal and what the rows are stamped with (B-08).
        // Nothing chosen falls straight through to the readings this import has always taken.
        // A seller's sheet names none and is not asked: its rows are saved where the seller's form saves a new product (K-04).
        $importCountryChoice = $request[BulkImportCountry::FIELD] ?? null;
        $bulkImportCountry = app(BulkImportCountry::class);
        $importCountry = $addedBy == 'admin'
            ? $bulkImportCountry->forRows(chosen: $importCountryChoice)
            : ($this->sellerMarkets->newProductAttributes()[StorefrontCatalog::COLUMN] ?? null);
        $refusal = $addedBy == 'admin' ? $bulkImportCountry->refusal(chosen: $importCountryChoice) : null;
        if ($refusal !== null) {
            return [
                'status' => false,
                'message' => translate($refusal),
                'products' => []
            ];
        }

        try {
            $collections = (new FastExcel)->import($request->file('products_file'));
        } catch (\Exception $exception) {
            return [
                'status' => false,
                'message' => translate('you_have_uploaded_a_wrong_format_file') . ',' . translate('please_upload_the_right_file'),
                'products' => []
            ];
        }

        if (count($collections) <= 0) {
            return [
                'status' => false,
                'message' => translate('you_need_to_upload_with_proper_data'),
                'products' => []
            ];
        }

        $facts = app(ProductFacts::class);
        // The whole sheet is read before anything of it is taken, so that everything that is wrong with it is said at once and not one cell for each upload.
        $faults = ProductSheet::faults(rows: $collections, more: array_keys($facts->columns()));
        if ($faults !== []) {
            return [
                'status' => false,
                'message' => $faults[0]['isKnown'] ? translate('has_to_be_filled_in_every_line') . ': ' . $faults[0]['column'] : translate('Please_upload_the_correct_format_file'),
                'products' => [],
                'faults' => $faults,
            ];
        }

        $products = [];
        $productsTax = [];
        $productsFacts = [];
        foreach ($collections as $collection) {
            $productsFacts[] = $facts->readFromASheet(row: $collection);
            $code = self::getUniqueProductSKUCode(country: $importCountry);
            $productsTax[] = $collection['tax_ids'];
            $products[] = $this->newRowOfASheet(
                cells: $collection, addedBy: $addedBy, ownerId: $addedBy == 'admin' ? auth('admin')->id() : auth('seller')->id(), shopId: $shopId,
                country: $importCountry, code: $code,
            );
        }

        return [
            'status' => true,
            'message' => translate('products_imported_successfully') . ': ' . count($products),
            'products' => $importCountry === null ? $products : array_map(static fn (array $row): array => $row + [StorefrontCatalog::COLUMN => $importCountry], $products),
            'productsTax' => $productsTax,
            'productsFacts' => $productsFacts,
        ];
    }

    /**
     * A line of a sheet as the row of a new product. A cell that may stay empty may also be missing.
     *
     * @param array<string, mixed> $cells
     * @return array<string, mixed>
     */
    public function newRowOfASheet(array $cells, string $addedBy, int|string|null $ownerId, int|string|null $shopId, ?string $country, string $code): array
    {
        // An empty cell of an integer column is 0: a strict server refuses the empty string.
        $levels = [$cells['category_id'], $cells['sub_category_id'] ?? '', $cells['sub_sub_category_id'] ?? ''];

        return [
            'name' => $cells['name'],
            'shop_id' => $shopId,
            'slug' => Str::slug($cells['name'], '-') . '-' . Str::random(6),
            'category_ids' => json_encode(array_map(static fn (mixed $id, int $level): array => ['id' => (string) $id, 'position' => $level + 1], $levels, array_keys($levels))),
            'category_id' => $levels[0],
            'sub_category_id' => (int) $levels[1],
            'sub_sub_category_id' => (int) $levels[2],
            'brand_id' => (int) ($cells['brand_id'] ?? 0),
            'unit' => $cells['unit'],
            'minimum_order_qty' => $cells['minimum_order_qty'],
            'refundable' => $cells['refundable'] ?? 0,
            'unit_price' => $this->amountAsStored(typed: $cells['unit_price'], country: $country),
            'purchase_price' => 0,
            'discount' => $cells['discount_type'] == 'flat' ? $this->amountAsStored(typed: $cells['discount'] ?? 0, country: $country) : ($cells['discount'] ?? 0),
            'discount_type' => $cells['discount_type'],
            'shipping_cost' => 0,
            'current_stock' => $cells['current_stock'] ?? 0,
            'details' => $cells['details'] ?? '',
            'video_provider' => 'youtube',
            'video_url' => $cells['youtube_video_url'] ?? '',
            'images' => json_encode(['def.png']),
            'thumbnail' => self::importedFileName(cell: $cells['thumbnail'] ?? ''),
            'status' => $addedBy == 'admin' && $cells['status'] == 1 ? 1 : 0,
            'request_status' => $addedBy == 'admin' ? 1 : $this->firstStateOfALine(categories: $levels, sellerId: (int) $ownerId),
            'colors' => json_encode([]),
            'attributes' => json_encode([]),
            'choice_options' => json_encode([]),
            'variation' => json_encode([]),
            'featured_status' => 0,
            'added_by' => $addedBy,
            'user_id' => $ownerId,
            'code' => $code,
            'created_at' => now(),
        ];
    }

    /**
     * What the rows of a sheet need besides themselves: the taxes each names, and a place in the index of the search, which a row written to the table does not get.
     *
     * @param list<int> $productIds
     * @param list<mixed> $taxes the numbers of the taxes of each, in the same order
     */
    public function finishTheProductsOfASheet(array $productIds, array $taxes): void
    {
        $setup = SystemTaxSetup::where('is_active', 1)->where('is_default', 1)->first();
        $named = array_map(static fn (mixed $ids): array => array_filter(array_map(trim(...), explode(',', (string) $ids))), array_combine($productIds, $taxes));
        $known = $setup === null ? [] : Tax::whereIn('id', array_unique(array_merge([], ...array_values($named))))->pluck('id')->all();
        $rows = [];
        foreach ($named as $productId => $taxIds) {
            foreach (array_intersect($taxIds, $known) as $taxId) {
                $rows[] = [
                    'taxable_type' => Product::class, 'taxable_id' => $productId, 'system_tax_setup_id' => $setup->id, 'tax_id' => $taxId, 'tax_for' => 'tax_for_orders',
                    'created_at' => now(), 'updated_at' => now(),
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            Taxable::insert($chunk);
        }

        AfterTheAnswer::run(static function () use ($productIds): void {
            foreach (Product::withoutGlobalScopes()->whereIn('id', $productIds)->lazy(200) as $product) {
                app(ProductSearchIndexer::class)->index(product: $product);
            }
        });
    }

    public function getAddProductDigitalVariationData(object $request, object|array $product): array
    {
        $digitalFileOptions = $this->getDigitalVariationOptions(request: $request);
        $digitalFileCombinations = $this->getDigitalVariationCombinations(arrays: $digitalFileOptions);

        $digitalFiles = [];
        foreach ($digitalFileCombinations as $combinationKey => $combination) {
            foreach ($combination as $item) {
                $string = $combinationKey . '-' . str_replace(' ', '', $item);
                $uniqueKey = strtolower(str_replace('-', '_', $string));
                $fileItem = $request->file('digital_files.' . $uniqueKey);
                $uploadedFile = '';
                if ($fileItem) {
                    $uploadedFile = $this->digitalFiles->store(file: $fileItem);
                }
                $digitalFiles[] = [
                    'product_id' => $product->id,
                    'variant_key' => $request->input('digital_product_variant_key.' . $uniqueKey),
                    'sku' => $request->input('digital_product_sku.' . $uniqueKey),
                    'price' => $this->amountAsStored(typed: $request->input('digital_product_price.' . $uniqueKey)),
                    'file' => $uploadedFile,
                ];
            }
        }
        return $digitalFiles;
    }

    public function getDigitalVariationCombinationView(object $request, ?object $product = null): array
    {
        $productName = $request['name'][array_search('en', $request['lang'] ?? [])];
        $unitPrice = $request['unit_price'];
        $options = $this->getDigitalVariationOptions(request: $request);
        $combinations = $this->getDigitalVariationCombinations(arrays: $options);
        $digitalProductType = $request['digital_product_type'];
        $generateCombination = $this->generateDigitalVariationCombination(request: $request, combinations: $combinations, product: $product);
        return [
            'view' => view('admin-views.product.partials._digital-variation-combination', compact('generateCombination', 'unitPrice', 'productName', 'digitalProductType', 'product', 'request'))->render(),
            'combination_count' => count($generateCombination),
        ];
    }

    public function generatePhysicalVariationCombination(object|array $request, object|array $options, object|array $combinations, object|array|null $product): array
    {
        $productName = $request['name'][array_search('en', $request['lang'] ?? [])];
        $unitPrice = $request['unit_price'];

        $generateCombination = [];
        $existingType = [];

        if ($product && $product->variation && count(json_decode($product->variation, true)) > 0) {
            foreach (json_decode($product->variation, true) as $digitalVariation) {
                $existingType[] = $digitalVariation['type'];
            }
        }

        $existingType = array_unique($existingType);

        $combinations = array_filter($combinations, function ($value) {
            return !empty($value);
        });

        foreach ($combinations as $combination) {
            $type = '';
            foreach ($combination as $combinationKey => $item) {
                if ($combinationKey > 0) {
                    $type .= '-' . str_replace(' ', '', $item);
                } else {
                    if ($request->has('colors_active') && $request->has('colors') && count($request['colors']) > 0) {
                        $color_name = $this->color->where('code', $item)->first()->name;
                        $type .= $color_name;
                    } else {
                        $type .= str_replace(' ', '', $item);
                    }
                }
            }

            $sku = '';
            foreach (explode(' ', $productName) as $value) {
                $sku .= mb_substr($value, 0, 1);
            }
            $sku .= '-' . $type;
            if (in_array($type, $existingType)) {
                if ($product && $product->variation && count(json_decode($product->variation, true)) > 0) {
                    foreach (json_decode($product->variation, true) as $digitalVariation) {
                        if ($digitalVariation['type'] == $type) {
                            $digitalVariation['sku'] = str_replace(' ', '', $digitalVariation['sku']);
                            $generateCombination[] = $digitalVariation;
                        }
                    }
                }
            } else {
                $generateCombination[] = [
                    'type' => $type,
                    'price' => currencyConverter(amount: $unitPrice),
                    'sku' => str_replace(' ', '', $sku),
                    'qty' => 1,
                ];
            }
        }

        return $generateCombination;
    }


    public function generateDigitalVariationCombination(object|array $request, object|array $combinations, object|array|null $product): array
    {
        $productName = $request['name'][array_search('en', $request['lang'] ?? [])];
        $unitPrice = $request['unit_price'];

        $generateCombination = [];
        foreach ($combinations as $combinationKey => $combination) {
            foreach ($combination as $item) {
                $sku = '';
                foreach (explode(' ', $productName) as $value) {
                    $sku .= mb_substr($value, 0, 1);
                }
                $string = $combinationKey . '-' . preg_replace('/\s+/', '-', $item);
                $sku .= '-' . $combinationKey . '-' . str_replace(' ', '', $item);
                $uniqueKey = strtolower(str_replace('-', '_', $string));
                if ($product && $product->digitalVariation && count($product->digitalVariation) > 0) {
                    $productDigitalVariationArray = [];
                    foreach ($product->digitalVariation->toArray() as $variationKey => $digitalVariation) {
                        $productDigitalVariationArray[$digitalVariation['variant_key']] = $digitalVariation;
                    }
                    if (key_exists($string, $productDigitalVariationArray)) {
                        $generateCombination[] = [
                            'product_id' => $product['id'],
                            'unique_key' => $uniqueKey,
                            'variant_key' => $productDigitalVariationArray[$string]['variant_key'],
                            'sku' => $productDigitalVariationArray[$string]['sku'],
                            'price' => $productDigitalVariationArray[$string]['price'],
                            'file' => $productDigitalVariationArray[$string]['file'],
                        ];
                    } else {
                        $generateCombination[] = [
                            'product_id' => $product['id'],
                            'unique_key' => $uniqueKey,
                            'variant_key' => $string,
                            'sku' => $sku,
                            'price' => currencyConverter(amount: $unitPrice),
                            'file' => '',
                        ];
                    }
                } else {
                    $generateCombination[] = [
                        'product_id' => '',
                        'unique_key' => $uniqueKey,
                        'variant_key' => $string,
                        'sku' => $sku,
                        'price' => currencyConverter(amount: $unitPrice),
                        'file' => '',
                    ];
                }
            }
        }
        return $generateCombination;
    }

    public function getDigitalVariationOptions(object $request): array
    {
        $options = [];
        if ($request->has('extensions_type')) {
            foreach ($request->extensions_type as $type) {
                $name = 'extensions_options_' . $type;
                $my_str = implode('|', is_array($request[$name] ?? null) ? $request[$name] : []);
                $optionsArray = [];
                foreach (explode(',', $my_str) as $option) {
                    $optionsArray[] = str_replace('.', '_', removeSpecialCharacters($option));
                }
                $options[$type] = $optionsArray;
            }
        }
        return $options;
    }

    public function getDigitalVariationCombinations(array $arrays): array
    {
        $result = [];
        foreach ($arrays as $arrayKey => $array) {
            foreach ($array as $value) {
                if ($value) {
                    $result[$arrayKey][] = $value;
                }
            }
        }
        return $result;
    }

    public function getProductSEOData(object $request, object|null $product = null, ?string $action = null): array
    {
        if ($product) {
            if ($request->file('meta_image')) {
                // getUpdateProductData replaced the product's meta image and deleted the old file before the row changed; a second delete would run after the row let go of it.
                $metaImage = $action == 'update'
                    ? $this->upload(dir: 'product/meta/', format: 'png', image: $request['meta_image'])
                    : $this->update(dir: 'product/meta/', oldImage: $product['meta_image'], format: 'png', image: $request['meta_image']);
            } elseif (!$request->file('meta_image') && $request->file('image') && $action == 'add') {
                $metaImage = $this->upload(dir: 'product/meta/', format: 'webp', image: $request['image']);
            } else {
                $metaImage = $product?->seoInfo?->image ?? $product['meta_image'];
            }
        } else {
            if ($request->file('meta_image')) {
                $metaImage = $this->upload(dir: 'product/meta/', format: 'webp', image: $request['meta_image']);
            } elseif (!$request->file('meta_image') && $request->file('image') && $action == 'add') {
                $metaImage = $this->upload(dir: 'product/meta/', format: 'webp', image: $request['image']);
            }
        }
        return [
            "product_id" => $product['id'],
            "title" => $request['meta_title'] ?? ($product ? $product['meta_title'] : null),
            "description" => $request['meta_description'] ?? ($product ? $product['meta_description'] : null),
            ...RulesForSearchEngines::sentIn(request: $request, kept: $action === 'add' ? null : $product?->seoInfo),
            "image" => $metaImage ?? ($product ? $product['meta_image'] : null),
            "created_at" => now(),
            "updated_at" => now(),
        ];
    }

    /**
     * The attribute ids a saved product already carries. The form that edits it keeps offering them whatever the storefront mapping
     * says (B-12), so adding a mapping later never silently strips a variation a merchant has already defined.
     *
     * @return list<int>
     */
    public function getProductAttributeIds(object|array|null $product): array
    {
        $attributeIds = json_decode($product['attributes'] ?? '[]', true);

        return array_values(array_filter(array_map('intval', is_array($attributeIds) ? $attributeIds : [])));
    }

    public function getProductAuthorsInfo(object|array $product): array
    {
        $productAuthorIds = [];
        $productAuthorNames = [];
        $productAuthors = [];
        if ($product?->digitalProductAuthors && count($product?->digitalProductAuthors) > 0) {
            foreach ($product?->digitalProductAuthors as $author) {
                $productAuthorIds[] = $author['author_id'];
                $productAuthors[] = $author?->author;
                if ($author?->author?->name) {
                    $productAuthorNames[] = $author?->author?->name;
                }
            }
        }
        return [
            'ids' => $productAuthorIds,
            'names' => $productAuthorNames,
            'data' => $productAuthors,
        ];
    }

    public function getProductPublishingHouseInfo(object|array $product): array
    {
        $productPublishingHouseIds = [];
        $productPublishingHouseNames = [];
        $productPublishingHouses = [];
        if ($product?->digitalProductPublishingHouse && count($product?->digitalProductPublishingHouse) > 0) {
            foreach ($product?->digitalProductPublishingHouse as $publishingHouse) {
                $productPublishingHouseIds[] = $publishingHouse['publishing_house_id'];
                $productPublishingHouses[] = $publishingHouse?->publishingHouse;
                if ($publishingHouse?->publishingHouse?->name) {
                    $productPublishingHouseNames[] = $publishingHouse?->publishingHouse?->name;
                }
            }
        }
        return [
            'ids' => $productPublishingHouseIds,
            'names' => $productPublishingHouseNames,
            'data' => $productPublishingHouses,
        ];
    }

    public function sendRestockProductNotification(object|array $restockRequest, ?string $type = null): void
    {
        // Send Notification to customer
        $data = [
            'topic' => getRestockProductFCMTopic(restockRequest: $restockRequest),
            'title' => $restockRequest?->product?->name,
            'product_id' => $restockRequest?->product?->id,
            'slug' => $restockRequest?->product?->slug,
            'description' => $type == 'restocked' ? translate('This_product_has_restocked') : translate('Your_requested_restock_product_has_been_updated'),
            'image' => getStorageImages(path: $restockRequest?->product?->thumbnail_full_url ?? '', type: 'product'),
            'route' => route('product', $restockRequest?->product?->slug),
            'type' => 'product_restock_update',
            'status' => $type == 'restocked' ? 'product_restocked' : 'product_update',
        ];
        event(new RestockProductNotificationEvent(data: $data));
    }

    public function validateStockClearanceProductDiscount($stockClearanceProduct): bool
    {
        // `!= 'flat'` is how StockClearanceProductService asks the same question on the write side. Asking `== 'product_wise'` here
        // meant a setup holding any third word skipped this guard while the write side treated it as product-wise and stored a flat
        // per-product amount -- so an amount that later rose above the product's price could be activated, which is the negative
        // selling price the write-side fix closed. The two now agree by construction, whatever the column holds.
        if ($stockClearanceProduct && $stockClearanceProduct['discount_type'] == 'flat' && $stockClearanceProduct->setup && $stockClearanceProduct->setup->discount_type != 'flat') {
            $minimumPrice = $stockClearanceProduct->product?->unit_price;
            foreach ((json_decode($stockClearanceProduct->product?->variation, true) ?? []) as $variation) {
                if ($variation['price'] < $minimumPrice) {
                    $minimumPrice = $variation['price'];
                }
            }
            if ($minimumPrice < $stockClearanceProduct['discount_amount']) {
                return false;
            }
        }
        return true;
    }
}
