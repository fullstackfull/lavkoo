<?php

namespace App\Services\Catalog;

use App\Models\Color;
use App\Services\Catalogue\PostedProductFigures;
use App\Utils\Convert;
use App\Utils\Helpers;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * What a seller API product form posted about its variants: the attributes it still has, and the variant list they multiply out to.
 *
 * The four seller API product writers -- v2 `add_new` and `update`, v3 `add_new` and `updateProduct` -- each carried this twice over:
 * the attribute assembly and the forty-line combination block. Measured on the stripped source, v2's two copies were byte-identical to
 * each other and v3's differed only by `$variations[] =` against `array_push()`, so the duplication was four copies of two decisions.
 *
 * This is the SELLER forms' arithmetic, kept verbatim, and it is deliberately NOT the web form's `ProductService::getOptions()` /
 * `getVariations()`, which answer the same questions differently: the web form converts a variant price with `currencyConverter()` where
 * this converts with `Convert::usd()`, takes `abs()` of the posted quantity where this takes it as posted, splits a comma-joined option
 * list where this takes the posted array as one factor, and falls back to the raw colour code where this falls back to an empty string.
 * Those four differences are measured and left alone by
 * `AnEmptiedVariationAttributeDoesNotCollapseASellerFormTest::test_the_web_forms_own_variation_builder_is_still_a_different_one`.
 *
 * The colours and the attribute numbers are PARAMETERS and not read off the request, because the two versions post them in different
 * shapes: v2 posts arrays (`$request->colors`, `$request->choice_no`) and v3 posts JSON strings it decodes first. Everything else about
 * a variant -- `price_<type>`, `sku_<type>`, `qty_<type>`, `current_stock` -- is named the same way by both, and is read here.
 *
 * **The one thing that changes for v2.** An attribute whose options a seller removed before saving is skipped, as v3 already skipped it
 * and as the web form's own fix skips it. v2 skipped neither, and `Helpers::combinations()` multiplies its factors, so one empty factor
 * made the product of them empty and the next line was `count($combinations[0]) > 0` with no `isset`: a warning Laravel raises as
 * `ErrorException: Undefined array key 0`, which is a 500 on both v2 paths. Where it did not crash, the attribute assembly stored an
 * attribute with an empty option list, which no screen can use.
 */
final class TheVariantsASellerFormPosts
{
    /**
     * The attributes a save still has, in the order the form lists them. An attribute whose options were all removed is left out
     * rather than stored with an empty option list.
     *
     * The title is read by the attribute's own position in the posted list, which is what v2 already did (`$request->choice[$key]`)
     * and what v3's separate running counter amounted to, since it was incremented on a skip as well.
     *
     * @param array<int|string, int|string>|null $attributeNumbers the posted `choice_no`
     * @param array<int|string, string>|null $titles the posted `choice`, keyed as `choice_no` is
     * @return list<array{name: string, title: string, options: mixed}>
     */
    public function attributesPostedFor(object $request, ?array $attributeNumbers, ?array $titles): array
    {
        if (!$request->has('choice')) {
            return [];
        }

        $attributes = [];
        foreach ($attributeNumbers ?? [] as $position => $number) {
            $optionValues = $this->optionsPostedFor(request: $request, number: $number);
            if (empty($optionValues)) {
                continue;
            }
            $attributes[] = [
                'name' => 'choice_' . $number,
                'title' => $titles[$position] ?? ('choice_' . $number),
                'options' => $optionValues,
            ];
        }

        return $attributes;
    }

    /**
     * The variant list a save multiplies out to, and the shelf it adds up to.
     *
     * With no variants the shelf is the posted `current_stock` instead, which is the branch the four copies already took; the quantity
     * is summed as posted, so the sum is a float when a posted quantity is one, exactly as before.
     *
     * @param list<string>|null $colors the posted `colors`
     * @param array<int|string, int|string>|null $attributeNumbers the posted `choice_no`
     * @return array{variations: list<array{type: string, price: float|int, sku: mixed, qty: mixed}>, stock_count: int|float}
     */
    public function variantsPostedFor(object $request, ?array $colors, ?array $attributeNumbers): array
    {
        $byColour = $this->theFormIsUsingColours(request: $request, colors: $colors);
        $options = [];
        if ($byColour) {
            $options[] = $colors;
        }
        if ($request->has('choice_no')) {
            foreach ($attributeNumbers ?? [] as $number) {
                $optionValues = $this->optionsPostedFor(request: $request, number: $number);
                if (empty($optionValues)) {
                    continue;
                }
                $options[] = $optionValues;
            }
        }

        $combinations = Helpers::combinations($options);
        if (($combinations[0] ?? []) === []) {
            return ['variations' => [], 'stock_count' => (int) $request['current_stock']];
        }

        $variations = [];
        $stockCount = 0;
        foreach ($combinations as $combination) {
            $type = $this->nameOf(combination: $combination, byColour: $byColour);
            $field = $this->fieldNameOf(request: $request, combination: $combination, byColour: $byColour, type: $type);
            $variant = [
                'type' => $type,
                'price' => PostedProductFigures::asStored(converted: Convert::usd(abs($request['price_' . $field]))),
                'sku' => $request['sku_' . $field],
                'qty' => $request['qty_' . $field],
            ];
            $variations[] = $variant;
            $stockCount += $variant['qty'];
        }

        return ['variations' => $variations, 'stock_count' => $stockCount];
    }

    /** @param list<string>|null $colors */
    private function theFormIsUsingColours(object $request, ?array $colors): bool
    {
        return $request->has('colors_active') && $request->has('colors') && count($colors ?? []) > 0;
    }

    private function optionsPostedFor(object $request, int|string $number): mixed
    {
        return $request['choice_options_' . $number];
    }

    /**
     * What the form wrote after `price_`, `sku_` and `qty_` for one combination. A size with a space in it, `75 ml`, is named `75ml` here, and
     * the released seller app posts its fields under the name with the space, which PHP reads as an underscore from a form and as it is from
     * JSON. A combination nobody posted a price for is refused: it was kept at a price of 0 and could be bought for nothing.
     *
     * @param array<int, string> $combination
     */
    private function fieldNameOf(object $request, array $combination, bool $byColour, string $type): string
    {
        $asTyped = $this->nameOf(combination: $combination, byColour: $byColour, withItsSpaces: true);
        $spellings = [str_replace('.', '_', $type), $type, $asTyped, str_replace('.', '_', $asTyped), str_replace([' ', '.'], '_', $asTyped)];
        foreach ($spellings as $spelling) {
            if ($request->has('price_' . $spelling)) {
                return $spelling;
            }
        }

        throw new HttpResponseException(response()->json(['errors' => [[
            'code' => 'price_' . $spellings[0],
            'message' => translate('every_option_of_the_product_needs_a_price') . ': ' . $type,
        ]]], 403));
    }

    /**
     * The name of one combination, which is also the suffix of the `price_`, `sku_` and `qty_` fields the form posts for it. The first
     * factor is a colour CODE when the form is using colours, so it is shown by the colour's name; a code no colour row carries falls
     * back to an empty string, as it did before this class.
     *
     * @param array<int, string> $combination
     */
    private function nameOf(array $combination, bool $byColour, bool $withItsSpaces = false): string
    {
        $written = static fn (string $factor): string => $withItsSpaces ? $factor : str_replace(' ', '', $factor);
        $name = '';
        foreach ($combination as $position => $factor) {
            if ($position > 0) {
                $name .= '-' . $written($factor);
                continue;
            }
            $name .= $byColour
                ? (Color::where('code', $factor)->first()->name ?? '')
                : $written($factor);
        }

        return $name;
    }
}
