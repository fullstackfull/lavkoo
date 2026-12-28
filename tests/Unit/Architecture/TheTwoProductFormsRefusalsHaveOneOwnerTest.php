<?php

namespace Tests\Unit\Architecture;

use Tests\TestCase;

/**
 * The eleven refusals `ProductAddRequest::after()` and `ProductUpdateRequest::after()` made in exactly the same words: one owner each.
 *
 * The two forms are the largest pair the duplicate net reports for this repository (1,192 shared runs), and they are NOT one method
 * twice. The edit form's own half reads the stored row on purpose -- `json_decode($product['images'])` where the add form reads
 * `existing_images`, a `color_image` JSON diff where the add form tallies posted colour pictures, and `variant_key` set arithmetic
 * against `$product->digitalVariation` that the add form has nothing to compare against -- so collapsing the two methods into one
 * would be a defect, not a cleanup. What WAS shared, and is now in
 * {@see \App\Http\Requests\Concerns\RefusesWhatBothProductFormsRefuse}, is these eleven blocks: each was byte-identical in both forms
 * before it moved, ignoring indentation, two of them differing only by a blank line.
 *
 * Why a census and not only the characterization test: `TheTwoProductFormsRefuseTheSamePostTheSameWayTest` drives both forms over
 * fourteen posts and asserts they raise the same keys, which is what proves the move changed no behaviour. It cannot see a copy that
 * comes BACK -- a later edit that answers the same question inline in one form again would keep both forms agreeing on those fourteen
 * posts while re-opening the divergence the move closed, and the divergence this family is about is a refusal one form makes and the
 * other quietly drops. So this reads the source: each refusal's own message lives in the concern, and in neither form.
 *
 * The three refusals that are NOT here are the ones the forms are meant to answer differently: `images`, `Color_images_is_required`
 * and the digital-file-per-combination messages. Those stay in each form, and `TheTwoProductFormsRefuseTheSamePostTheSameWayTest`'s
 * two control tests pin that they still differ.
 */
final class TheTwoProductFormsRefusalsHaveOneOwnerTest extends TestCase
{
    private const CONCERN = 'app/Http/Requests/Concerns/RefusesWhatBothProductFormsRefuse.php';

    private const FORMS = [
        'the add form' => 'app/Http/Requests/ProductAddRequest.php',
        'the edit form' => 'app/Http/Requests/ProductUpdateRequest.php',
    ];

    /**
     * The eleven shared refusals: the concern's method, and a fragment of the refusal itself that no other check in these three files
     * carries. The fragment is what a returning copy would have to bring with it to raise the same error key.
     */
    private const SHARED = [
        'refuseADescriptionThatIsOnlyMarkup' => "translate('Product_description_is_required')",
        'refuseAThumbnailTheInstallationWillNotTake' => "translate('The_uploaded_image_file_type_is_not_supported')",
        'refuseAProductWithNoTaxWhereTheSystemTaxesPerProduct' => "translate('Please_add_your_product_tax')",
        'refuseAPriceItsOwnDiscountWouldSwallow' => "translate('Discount_can_not_be_more_or_equal_to_the_price!')",
        'refuseAVariationThatIsNotFullyDescribed' => "translate('Variation_SKU_are_required')",
        'refuseADigitalFileTheInstallationWillNotTake' => '"digital_files.$index"',
        'refuseADigitalVariationWithNoSku' => "translate('Digital_SKU_are_required')",
        'refuseAReadyFileTheInstallationWillNotTake' => "translate('The_uploaded_file_type_is_not_supported')",
        'refuseAPreviewFileTheInstallationWillNotTake' => 'theExtensionsNoUploadMayCarry()',
        'refuseAVideoLinkThatIsNotAYoutubeEmbed' => "FilmOfAProduct::addressOf(\$this['video_url']) === null",
        'refuseADigitalVariationPriceItsOwnDiscountWouldSwallow' => "translate('Digital_variation_price_are_required')",
    ];

    /**
     * The refusals that stay in each form, because the question around them is each form's own.
     *
     * The first two are decided by the stored row. The third is the one case where the two forms share the refusal's
     * words but not the question: `if ($digitalProductVariationCount == 0)` is identical in both, and the counter it
     * reads is not -- the add form tallies it from `$options`, the edit form while building the `variant_key`
     * combinations it compares against the stored variations. Lifting the four lines would leave the two counters
     * behind, which is where a divergence would actually live, so it was measured and left rather than missed.
     */
    private const EACH_FORMS_OWN = [
        "translate('product_images_is_required')",
        "translate('Color_images_is_required')",
        "translate('Digital_Product_variations_are_required!')",
    ];

    private function source(string $path): string
    {
        $full = base_path($path);

        $this->assertFileExists($full, $path . ' is not in the tree');

        return (string) file_get_contents($full);
    }

    public function test_the_concern_declares_every_shared_refusal_once(): void
    {
        $concern = $this->source(self::CONCERN);

        foreach (self::SHARED as $method => $refusal) {
            $this->assertSame(
                1,
                substr_count($concern, 'private function ' . $method . '(Validator $validator): void'),
                $method . ' is not declared exactly once in ' . self::CONCERN,
            );

            $this->assertStringContainsString(
                $refusal,
                $concern,
                $method . ' does not carry its own refusal (' . $refusal . ')',
            );
        }
    }

    public function test_both_forms_ask_the_concern_for_each_shared_refusal(): void
    {
        foreach (self::FORMS as $whose => $path) {
            $form = $this->source($path);

            $this->assertStringContainsString(
                'use RefusesWhatBothProductFormsRefuse;',
                $form,
                $whose . ' does not use the concern',
            );

            foreach (array_keys(self::SHARED) as $method) {
                $this->assertSame(
                    1,
                    substr_count($form, '$this->' . $method . '($validator);'),
                    $whose . ' does not call ' . $method . ' exactly once',
                );
            }
        }
    }

    public function test_neither_form_answers_a_shared_question_inline(): void
    {
        foreach (self::FORMS as $whose => $path) {
            $form = $this->source($path);

            foreach (self::SHARED as $method => $refusal) {
                $this->assertStringNotContainsString(
                    $refusal,
                    $form,
                    $whose . ' answers ' . $method . "'s question inline again; it belongs to the concern",
                );
            }
        }
    }

    public function test_the_concern_does_not_take_over_what_each_form_decides_for_itself(): void
    {
        $concern = $this->source(self::CONCERN);

        foreach (self::EACH_FORMS_OWN as $refusal) {
            $this->assertStringNotContainsString(
                $refusal,
                $concern,
                $refusal . ' is decided by the stored row on the edit form, so it cannot be shared',
            );
        }

        foreach (self::FORMS as $whose => $path) {
            $form = $this->source($path);

            foreach (self::EACH_FORMS_OWN as $refusal) {
                $this->assertStringContainsString($refusal, $form, $whose . ' no longer makes its own ' . $refusal);
            }
        }
    }

    /**
     * The edit form keeps the three reads of the stored row that make it a different method from the add form. If these go, the pair
     * really is one method twice and the next session should collapse them -- but it has to be a measured decision, not a silent one.
     */
    public function test_the_edit_form_still_reads_the_stored_row_the_add_form_has_not_got(): void
    {
        $form = $this->source(self::FORMS['the edit form']);

        foreach ([
            "json_decode(\$product['images'])",
            "json_decode(\$product['color_image'], true)",
            "\$product->digitalVariation->pluck('variant_key')",
        ] as $read) {
            $this->assertStringContainsString($read, $form, 'the edit form no longer reads the stored row: ' . $read);
        }

        $this->assertStringNotContainsString(
            '$this->productRepo->getFirstWhere',
            $this->source(self::FORMS['the add form']),
            'the add form reads a stored product; it is adding one',
        );
    }
}
