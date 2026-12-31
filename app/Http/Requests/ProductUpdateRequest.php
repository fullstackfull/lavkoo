<?php

namespace App\Http\Requests;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Rules\StoredFileNames;
use App\Traits\ResponseHandler;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Validator;
use Modules\TaxModule\app\Traits\VatTaxManagement;

use App\Http\Requests\Concerns\ChecksBrandEntitlement;
use App\Http\Requests\Concerns\ChecksTheEnglishProductName;
use App\Http\Requests\Concerns\ReadsThePostedDiscount;
use App\Http\Requests\Concerns\RefusesWhatBothProductFormsRefuse;
use App\Services\Catalog\CostOfTheGoods;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Catalog\ProductVariantSku;
use App\Services\Catalog\WhatACategoryAsksOfAProduct;
use App\Services\Catalogue\PostedProductFigures;
use App\Services\Marketplace\ShelfCountedByHand;

class ProductUpdateRequest extends FormRequest
{
    use ChecksBrandEntitlement;
    use ChecksTheEnglishProductName;
    use ReadsThePostedDiscount;
    use RefusesWhatBothProductFormsRefuse;

    use ResponseHandler;
    use VatTaxManagement;

    protected $stopOnFirstFailure = true;

    public function __construct(
        private readonly ProductRepositoryInterface $productRepo
    )
    {
    }

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        $product = $this->productRepo->getFirstWhere(['id' => $this->route('id')]);
        $codeScope = app(ProductCodeScope::class);
        $country = $codeScope->countryOfProduct($product);

        return [
            'name' => 'required',
            'category_id' => 'required',
            'product_type' => 'required',
            'digital_product_type' => 'required_if:product_type,==,digital',
            // 'digital_file_ready' => 'mimes:jpg,jpeg,png,gif,zip,pdf',
            'unit' => 'required_if:product_type,==,physical',
            'unit_price' => 'required|numeric|gt:0',
            'discount' => 'required|gt:-1',
            // The two words both panels' selects offer, which is the bound the seller API twin of this form
            // (`API/v3/Product{Add,Update}Request`) has always asked for. Unbounded, a plain POST wrote a third word into
            // products.discount_type, where every reader then treats it as `flat` because `getDiscountAmount` branches on
            // `== 'percent'` -- and a missing one crashed the price check in `after()` before any refusal was produced.
            'discount_type' => 'required|in:percent,flat',
            'shipping_cost' => 'required_if:product_type,==,physical|gt:-1',
            'minimum_order_qty' => 'required|numeric|min:1',
            'code' => [
                'required',
                'regex:/^[a-zA-Z0-9]+$/',
                'max:20',
                $codeScope->uniqueRuleForCode(country: $country, ignoreProductId: $product->id),
            ],
            // The barcode comes off a box, not from us: optional, and unique inside the shop in the product's country, so
            // two products of one till can never answer the same scan.
            'barcode' => [
                'nullable',
                'regex:/^[a-zA-Z0-9\-]+$/',
                'max:64',
                $codeScope->uniqueRuleForBarcodeInTheShop(country: $country, ignoreProductId: $product->id, sellerId: $product->added_by === 'seller' ? (int) $product->user_id : null),
            ],
            CostOfTheGoods::FIELD => CostOfTheGoods::RULE,
            'video_url' => 'nullable|url',
            'existing_thumbnail' => [new StoredFileNames()],
            'existing_images' => [new StoredFileNames()],
            'existing_preview_file' => [new StoredFileNames()],
            'existing_meta_image' => [new StoredFileNames()],
        ] + StoredFileNames::forColorImages(fields: array_keys($this->all()))
          + PostedProductFigures::rules(fields: array_keys($this->all()));
    }

    public function messages(): array
    {
        return [
            'name.required' => translate('Product name is required!'),
            'category_id.required' => translate('category_is_required!'),
            'unit.required_if' => translate('unit_is_required!'),
            'code.max' => translate('please_ensure_your_code_does_not_exceed_20_characters'),
            'code.min' => translate('code_with_a_minimum_length_requirement_of_6_characters'),
            'minimum_order_qty.required' => translate('minimum_order_quantity_is_required'),
            'minimum_order_qty.min' => translate('minimum_order_quantity_must_be_positive!'),
            // 'digital_file_ready.mimes' => 'Ready product upload must be a file of type: pdf, zip, jpg, jpeg, png, gif.',
            'digital_product_type.required_if' => translate('digital_product_type_is_required!'),
            'shipping_cost.required_if' => translate('shipping_cost_is_required'),
            'discount_type.required' => translate('discount_type_is_required') . '!',
            'discount_type.in' => translate('select_Discount_Type'),
            'video_url.url' => translate('please_provide_a_valid_video_url'),
        ];
    }

    /**
     * A variant's SKU names one variant inside the product's own country: it may not be repeated among this product's variants, and it may not
     * be one another product of that country holds. The product itself is ignored, so an edit that changes nothing is never refused.
     */
    private function refuseVariantSkusAlreadyInUse(Validator $validator): void
    {
        $product = $this->productRepo->getFirstWhere(['id' => $this->route('id')]);

        app(ProductVariantSku::class)->guard(
            validator: $validator,
            request: $this,
            country: app(ProductCodeScope::class)->countryOfProduct($product),
            ignoreProductId: $product === null ? null : (int) $product['id'],
        );
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $this->validateBrandEntitlement($validator);
                $this->refuseVariantSkusAlreadyInUse($validator);
                app(WhatACategoryAsksOfAProduct::class)->refuse(validator: $validator, request: $this, productId: (int) $this->route('id'));

                $this->refuseADescriptionThatIsOnlyMarkup($validator);

                $this->refuseAThumbnailTheInstallationWillNotTake($validator);

                $this->refuseAProductWithNoTaxWhereTheSystemTaxesPerProduct($validator);

                $product = $this->productRepo->getFirstWhere(params: ['id' => $this->route('id')], relations: ['digitalVariation']);
                $productImages = json_decode($product['images']);

                $refusal = app(ShelfCountedByHand::class)->refusalOfTheForm(product: $product, form: $this);
                if ($refusal !== null) {
                    $validator->errors()->add('current_stock', ShelfCountedByHand::inWords($refusal));
                }

                if (!($this->has('colors_active') && $this->has('colors') && count($this['colors']) > 0) && !$this->file('images') && empty($productImages)) {
                    $validator->errors()->add(
                        'images', translate('product_images_is_required') . '!'
                    );
                }

                $this->refuseAPriceItsOwnDiscountWouldSwallow($validator);

                $this->refuseAProductWithNoEnglishName($validator);

                if ($this->has('colors_active') && $this->has('colors') && count($this['colors']) > 0) {
                    $databaseColorImages = $product['color_image'] ? json_decode($product['color_image'], true) : [];

                    $databaseColorImages =collect($databaseColorImages)
                        ->filter(fn($item) => !is_null($item['color']))
                        ->unique('color')
                        ->values()->toArray();

                    if (!$databaseColorImages) {
                        foreach ($productImages as $image) {
                            $databaseColorImages[] = ['color' => null, 'image_name' => $image];
                        }
                    }
                    $databaseColorImagesFinal = [];
                    if ($databaseColorImages) {
                        foreach ($databaseColorImages as $colorImage) {
                            if ($colorImage['color']) {
                                $databaseColorImagesFinal[] = $colorImage['color'];
                            }
                        }
                    }
                    $inputColors = [];
                    foreach ($this['colors'] as $color) {
                        $inputColors[] = str_replace('#', '', $color);
                    }
                    $differentColor = array_diff($databaseColorImagesFinal, $inputColors);
                    $colorImageRequired = [];
                    if ($databaseColorImages) {
                        foreach ($databaseColorImages as $colorImage) {
                            if ($colorImage['color'] != null && !in_array($colorImage['color'], $differentColor)) {
                                $colorImageRequired[] = [
                                    'color' => $colorImage['color'],
                                    'image_name' => $colorImage['image_name'],
                                ];
                            }
                        }
                    }

                    foreach ($inputColors as $color) {
                        if (!in_array($color, $databaseColorImagesFinal)) {
                            $colorImageIndex = 'color_image_' . $color;
                            if ($this->file($colorImageIndex)) {
                                $colorImageRequired[] = ['color' => $color, 'image_name' => rand(11111, 99999)];
                            }
                        }
                    }

                    if (count($colorImageRequired) != count($this['colors'])) {
                        $validator->errors()->add(
                            'images', translate('Color_images_is_required')
                        );
                    }
                }

                $this->refuseAVariationThatIsNotFullyDescribed($validator);

                if ($this['product_type'] == 'digital') {
                    $allDigitalVariation = $product->digitalVariation->pluck('variant_key')->toArray();

                    $digitalProductVariationCount = 0;
                    $fileTypeOptions = [];
                    $digitalVariationCombinations = [];
                    if ($this['extensions_type'] && count($this['extensions_type']) > 0) {
                        foreach ($this['extensions_type'] as $type) {
                            $name = 'extensions_options_' . $type;
                            $my_str = implode('|', is_array($this[$name] ?? null) ? $this[$name] : []);
                            $fileTypeOptions[$type] = explode(',', $my_str);
                        }

                        foreach ($fileTypeOptions as $arrayKey => $array) {
                            foreach ($array as $key => $value) {
                                if ($value) {
                                    $digitalVariationCombinations[] = trim($arrayKey.'-'.preg_replace('/\s+/', '-', $value));
                                    $digitalProductVariationCount++;
                                }
                            }
                        }
                        $differenceFromDB = array_diff($allDigitalVariation, $digitalVariationCombinations);
                        $differenceFromRequest = array_diff($digitalVariationCombinations, $allDigitalVariation);
                        $newCombinations = array_merge($differenceFromDB, $differenceFromRequest);

                        if ($this['digital_product_type'] == 'ready_product') {
                            foreach ($newCombinations as $newCombination) {
                                if (in_array($newCombination, $digitalVariationCombinations) && empty($this['digital_files'][str_replace('-', '_', $newCombination)])) {
                                    $validator->errors()->add(
                                        'files', translate('Digital_files_are_required_for') . ' ' . str_replace(' ', '-', ucwords(str_replace('-', ' ', $newCombination)))
                                    );
                                }
                            }
                        }

                        $this->refuseADigitalFileTheInstallationWillNotTake($validator);

                        if ($digitalProductVariationCount == 0) {
                            $validator->errors()->add(
                                'variation_error', translate('Digital_Product_variations_are_required!')
                            );
                        }

                        $this->refuseADigitalVariationWithNoSku($validator);
                    }

                    if ($this['digital_product_type'] == 'ready_product') {
                        foreach ($product->digitalVariation as $variationItem) {
                            if ((empty($variationItem['file'])) && in_array($variationItem['variant_key'], $digitalVariationCombinations) && empty($this['digital_files'][str_replace('-', '_', $variationItem['variant_key'])])) {
                                $validator->errors()->add(
                                    'files', translate('Digital_files_are_required_for') . ' ' . str_replace(' ', '-', ucwords(str_replace('-', ' ', $variationItem['variant_key'])))
                                );
                            }
                        }

                        if (count($product?->digitalVariation) <= 0 && empty($product['digital_file_ready']) && empty($this['digital_file_ready']) && empty($this['digital_files'])) {
                            $validator->errors()->add(
                                'files', translate('Digital_files_are_required') . '!'
                            );
                        }

                        if (empty($this['digital_file_ready']) && empty($product['digital_file_ready']) && empty($this['extensions_type'])) {
                            $validator->errors()->add(
                                'files', translate('Digital_files_are_required') . '!'
                            );
                        }
                    }

                    $this->refuseAReadyFileTheInstallationWillNotTake($validator);

                    $this->refuseADigitalVariationPriceItsOwnDiscountWouldSwallow($validator);
                }

                $this->refuseAPreviewFileTheInstallationWillNotTake($validator);

                $this->refuseAVideoLinkThatIsNotAYoutubeEmbed($validator);
            }
        ];
    }

    /**
     * Handle a passed validation attempt.
     */
    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        throw new HttpResponseException(response()->json(['errors' => $this->errorProcessor($validator)]));
    }
}