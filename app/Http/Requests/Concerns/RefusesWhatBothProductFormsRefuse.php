<?php

namespace App\Http\Requests\Concerns;

use App\Services\Catalog\FilmOfAProduct;
use App\Services\Catalog\UploadsAnInstallationWillTake;
use Illuminate\Validation\Validator;

/**
 * The eleven questions the add form and the edit form ask of a posted product in exactly
 * the same words. Each was byte-identical in both forms before it moved here, so a
 * refusal one form makes and the other does not is now a defect rather than a divergence.
 *
 * What the two forms do NOT share stays in them: the edit form reads the stored row to
 * decide whether pictures, colour pictures and digital variations are already on file.
 *
 * For a form request: the checks read the post through `$this['field']`, `$this->input()`, `$this->file()`
 * and `$this->all()`. The two collaborators they also need are declared below as requirements, so a class
 * that takes this trait without them is refused when it is compiled rather than when a product is posted.
 */
trait RefusesWhatBothProductFormsRefuse
{
    /** {@see \App\Http\Requests\Concerns\ReadsThePostedDiscount::theDiscountOff()} */
    abstract protected function theDiscountOff(mixed $price): float;

    /** {@see \Modules\TaxModule\app\Traits\VatTaxManagement::getTaxSystemType()} */
    abstract protected static function getTaxSystemType($getTaxVatList = true, $tax_payer = 'vendor'): array;

    /**
     * A description of nothing but tags is no description.
     */
    private function refuseADescriptionThatIsOnlyMarkup(Validator $validator): void
    {
        $description = $this->input('description');
        if (is_array($description)) {
            $first = reset($description);
            $cleanedDescription = is_string($first) ? trim(strip_tags($first)) : null;
        } else {
            $cleanedDescription = is_string($description) ? trim(strip_tags($description)) : null;
        }
        if (empty($cleanedDescription)) {
            $validator->errors()->add(
                'description', translate('Product_description_is_required') . '!'
            );
        }
    }

    /**
     * The thumbnail's own extension, against the list this installation refuses.
     */
    private function refuseAThumbnailTheInstallationWillNotTake(Validator $validator): void
    {
        $disallowedExtensions = $this->theExtensionsThisInstallationRefuses();

        if (!isset($this['existing_thumbnail']) && $this->file('image')) {
            $file = $this->file('image');
            $extension = strtolower($file->getClientOriginalExtension());

            if (in_array($extension, $disallowedExtensions)) {
                $validator->errors()->add(
                    'image',
                    translate('The_uploaded_image_file_type_is_not_supported'). '!'
                );
            }
        }
    }

    /**
     * Where the tax system charges per product and the price excludes it, a product must name its taxes.
     */
    private function refuseAProductWithNoTaxWhereTheSystemTaxesPerProduct(Validator $validator): void
    {
        $taxData = $this->getTaxSystemType();
        $productWiseTax = $taxData['productWiseTax'] && !$taxData['is_included'];

        if ($productWiseTax && (!isset($this['tax_ids']) || empty($this['tax_ids']))) {
            $validator->errors()->add(
                'tax', translate('Please_add_your_product_tax') . '!'
            );
        }
    }

    /**
     * A physical product may not be discounted to nothing.
     */
    private function refuseAPriceItsOwnDiscountWouldSwallow(Validator $validator): void
    {
        if ($this['product_type'] == 'physical' && $this['unit_price'] <= $this->theDiscountOff(price: $this['unit_price'])) {
            $validator->errors()->add(
                'unit_price', translate('Discount_can_not_be_more_or_equal_to_the_price!')
            );
        }
    }

    /**
     * Every posted variation needs its sku, its chosen options and a price its own discount leaves standing.
     */
    private function refuseAVariationThatIsNotFullyDescribed(Validator $validator): void
    {
        if ($this['product_type'] == 'physical' && ($this->has('colors') || ($this->has('choice_attributes') && count($this['choice_attributes']) > 0))) {
            foreach ($this->all() as $requestKey => $requestValue) {
                if (str_contains($requestKey, 'sku_')) {
                    if (empty($this[$requestKey])) {
                        $validator->errors()->add(
                            'sku_error', translate('Variation_SKU_are_required') . '!'
                        );
                    }
                }

                if (str_contains($requestKey, 'choice_attributes') && !empty($this['choice_attributes']) && is_array($this['choice_attributes'])) {
                    foreach ($this['choice_attributes'] as $key => $value) {
                        if (isset($this['choice_options_'.$value]) && empty($this['choice_options_'.$value])) {
                            $validator->errors()->add(
                                'choice_attributes_error', translate('Attributes_data_are_required') . '!'
                            );
                        }

                        if (isset($this['choice_options_'.$value]) && !empty($this['choice_options_'.$value])) {

                            if (is_array($this['choice_options_'.$value])) {
                                $choiceOptions = collect($this['choice_options_'.$value])
                                    ->filter(fn ($value) => !is_null($value))
                                    ->values()
                                    ->all();

                                if (count($choiceOptions) <= 0) {
                                    $validator->errors()->add(
                                        'choice_attributes_error', translate('Attributes_data_are_required') . '!'
                                    );
                                }
                            }
                        }
                    }
                }

                if (str_contains($requestKey, 'price_')) {
                    if (empty($this[$requestKey]) || $this[$requestKey] < 0) {
                        $validator->errors()->add(
                            'variation_price', translate('Variation_price_are_required') . '!'
                        );
                    } else if ($this[$requestKey] <= $this->theDiscountOff(price: $this[$requestKey])) {
                        $validator->errors()->add(
                            'variation_price', translate('discount_can_not_be_more_or_equal_to_the_variation_price') . '!'
                        );
                    }
                }
            }
        }
    }

    /**
     * Each uploaded digital file, against this installation's size limit and refused extensions.
     */
    private function refuseADigitalFileTheInstallationWillNotTake(Validator $validator): void
    {
        $uploads = $this->theUploadRulesThisInstallationHas();
        $disallowedExtensions = $this->theExtensionsThisInstallationRefuses();

        if (
            $this['product_type'] === 'digital' &&
            $this->hasFile('digital_files')
        ) {
            foreach ($this->file('digital_files') as $index => $file) {
                if (!$file) {
                    continue;
                }

                $extension = strtolower($file->getClientOriginalExtension());

                if ($uploads->theUploadIsOverTheInstallationsLimit(file: $file)) {
                    $validator->errors()->add("digital_files.$index", $uploads->theLimitTheInstallationHas());
                }

                if (in_array($extension, $disallowedExtensions)) {
                    $validator->errors()->add("digital_files.$index", $extension. translate('_file_type_is_not_supported')  . '!');
                }
            }
        }
    }

    /**
     * A digital product's posted skus may not be blank.
     */
    private function refuseADigitalVariationWithNoSku(Validator $validator): void
    {
        if ($this->has('digital_product_sku') && empty($this['digital_product_sku'])) {
            $validator->errors()->add(
                'sku_error', translate('Digital_SKU_are_required') . '!'
            );
        } elseif ($this->has('digital_product_sku') && !empty($this['digital_product_sku'])) {
            foreach ($this['digital_product_sku'] as $digitalSKU) {
                if (empty($digitalSKU)) {
                    $validator->errors()->add(
                        'sku_error', translate('Digital_SKU_are_required') . '!'
                    );
                }
            }
        }
    }

    /**
     * A ready product's single file, against this installation's size limit and refused extensions.
     */
    private function refuseAReadyFileTheInstallationWillNotTake(Validator $validator): void
    {
        $uploads = $this->theUploadRulesThisInstallationHas();
        $disallowedExtensions = $this->theExtensionsThisInstallationRefuses();

        if ($this['product_type'] === 'digital' && $this['digital_product_type'] === 'ready_product' && $this->hasFile('digital_file_ready')) {

            $file = $this->file('digital_file_ready');
            $extension = strtolower($file->getClientOriginalExtension());

            if ($uploads->theUploadIsOverTheInstallationsLimit(file: $file)) {
                $validator->errors()->add('digital_file_ready', $uploads->theLimitTheInstallationHas());
            }

            if (in_array($extension, $disallowedExtensions)) {
                $validator->errors()->add(
                    'digital_file_ready',
                    translate('The_uploaded_file_type_is_not_supported'). '!'
                );
            }
        }
    }

    /**
     * The preview file, against this installation's size limit and refused extensions.
     *
     * Read as a FILE and lower-cased: `$this['preview_file']` is whatever the post carried, so a plain
     * string in that field called getClientOriginalExtension() on a string -- a 500 from the check that
     * exists to refuse the file -- and the list of disallowed extensions is lower case, so `payload.PHP`
     * passed a comparison made in the sender's own case.
     */
    private function refuseAPreviewFileTheInstallationWillNotTake(Validator $validator): void
    {
        $uploads = $this->theUploadRulesThisInstallationHas();

        $previewFile = $this->file('preview_file');
        if ($previewFile) {
            if ($uploads->theUploadIsOverTheInstallationsLimit(file: $previewFile)) {
                $validator->errors()->add('files', $uploads->theLimitTheInstallationHas());
            } elseif ($uploads->theUploadsExtensionIsRefused(file: $previewFile)) {
                $validator->errors()->add('files', $uploads->theExtensionsNoUploadMayCarry());
            }
        }
    }

    /**
     * A video link that is not a youtube embed link.
     */
    private function refuseAVideoLinkThatIsNotAYoutubeEmbed(Validator $validator): void
    {
        if ($this['video_url']) {
            if (!is_string($this['video_url']) || FilmOfAProduct::addressOf($this['video_url']) === null) {
                $validator->errors()->add(
                    'video_url',
                    translate('Please_provide_valid_youtube_embed_link')
                );
            }
        }
    }

    /**
     * Every posted digital variation price, the same question the physical variations are asked.
     */
    private function refuseADigitalVariationPriceItsOwnDiscountWouldSwallow(Validator $validator): void
    {
        if ($this->has('digital_product_price') && !empty($this['digital_product_price'])) {
            foreach ($this['digital_product_price'] as $digitalPrice) {
                if (empty($digitalPrice) || $digitalPrice < 0) {
                    $validator->errors()->add(
                        'variation_price', translate('Digital_variation_price_are_required') . '!'
                    );
                } else if ($digitalPrice <= $this->theDiscountOff(price: $digitalPrice)) {
                    $validator->errors()->add(
                        'variation_price', translate('discount_can_not_be_more_or_equal_to_the_digital_variation_price') . '!'
                    );
                }
            }
        }
    }

    private function theUploadRulesThisInstallationHas(): UploadsAnInstallationWillTake
    {
        return app(UploadsAnInstallationWillTake::class);
    }

    /**
     * The extensions themselves, not the sentence that refuses them: that is
     * {@see UploadsAnInstallationWillTake::theExtensionsNoUploadMayCarry()}.
     */
    private function theExtensionsThisInstallationRefuses(): array
    {
        return getDisallowedExtensionsListArray();
    }
}
