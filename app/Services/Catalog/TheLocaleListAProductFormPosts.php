<?php

namespace App\Services\Catalog;

/**
 * The list of locales a seller's product form says its text lists are in, read once for the four forms that save a product.
 *
 * All four halves of the seller product resource index the posted text lists by the position of the asked locale inside the
 * posted `lang` list:
 *
 *     $request->name[array_search(Helpers::default_lang(), $request->lang)]
 *
 * (v3 :674, :686, :1029, :1063; v2 :230, :261, :453, :484). The validator above asks only `'lang' => 'required'` (v3 :616,
 * v2 :168), which anything non-empty satisfies, and the refusal those validators do produce is returned BELOW the indexing. So
 * the index is taken from whatever was posted, and each shape that is not a list of language codes breaks differently. Measured
 * on 2026-12-13, against all four halves:
 *
 *   `lang=sa` (one code, not a list)   TypeError: array_search(): Argument #2 ($haystack) must be of type array, string given
 *   `lang={"first":"sa",...}` (a map)  ErrorException: Undefined array key "first" -- the key found is the map's own key, which
 *                                      is not an index into the text lists, and the row is written with a null name
 *   `lang=["sa",["en"]]`               the product row saves, and then the translations insert raises
 *                                      QueryException: Array to string conversion -- a product half written
 *   `lang=[]`                          v3 saves the FIRST posted locale's text and answers success; v2 refuses, because v2 takes
 *                                      `lang` as a posted array and an empty array fails `required`, while v3 takes it as the
 *                                      json string `"[]"`, which does not
 *
 * A TypeError inside a controller is a 500 with a stack trace, not an answer a client can act on, and the seller app always
 * posts a list, so nothing legitimate is refused by reading the field as what the four halves already require it to be.
 *
 * DELIBERATELY NOT CHANGED, only pinned by this programme's tests: a list that IS a list of codes but does not carry the asked
 * locale. `array_search()` answers `false`, PHP reads `false` as the index `0`, and the row takes the FIRST posted locale's
 * text. That is the behaviour of every installation today; the fallback is harmless where the first locale is the shop's own,
 * and nothing measured says which locale such a post should land in.
 */
final class TheLocaleListAProductFormPosts
{
    /**
     * The locales posted, in the order they were typed, or null when what was posted is not a list of language codes.
     *
     * v3 posts the list as a json string and v2 as an array, so both are read here: a string is decoded first, and what comes
     * back out is asked the same question as what v2 posts directly.
     *
     * @return list<string>|null
     */
    public function listPostedIn(mixed $lang): ?array
    {
        $posted = is_string($lang) ? json_decode($lang, true) : $lang;

        if (!is_array($posted) || $posted === [] || !array_is_list($posted)) {
            return null;
        }

        foreach ($posted as $locale) {
            if (!is_string($locale) || trim($locale) === '') {
                return null;
            }
        }

        return $posted;
    }

    public function theRefusalForAListThatIsNotOne(): string
    {
        return translate('The_languages_a_product_is_posted_in_must_be_a_list_of_language_codes') . '!';
    }

    /**
     * Does a posted text list carry an entry for every locale of [$locales]?
     *
     * The four halves index the text lists by the POSITION of a locale inside the posted `lang` list, so a list shorter than
     * that one is an `Undefined array key` -- a 500 -- at the index it does not reach, and a value that is not a list at all is
     * the same reading error the locale list itself had. The entries may be empty: the translation loops already ask
     * `if ($request->description[$index])` before writing one, so a locale with nothing written for it is a real case.
     *
     * @param list<string> $locales the locales {@see listPostedIn} answered for this post
     */
    public function coversEveryLocale(mixed $posted, array $locales): bool
    {
        if (!is_array($posted) || !array_is_list($posted)) {
            return false;
        }

        foreach (array_keys($locales) as $index) {
            if (!array_key_exists($index, $posted)) {
                return false;
            }
        }

        return true;
    }

    /**
     * What to say when the description does not cover the locale list.
     *
     * It is the key BOTH PANEL FORMS already use for a product posted without a description
     * ({@see \App\Http\Requests\Concerns\RefusesWhatBothProductFormsRefuse::refuseADescriptionThatIsOnlyMarkup}), so a seller
     * refused by the API reads the sentence the panel would have shown them, in their own language, rather than a new one.
     */
    public function theRefusalForADescriptionThatDoesNotCoverIt(): string
    {
        return translate('Product_description_is_required') . '!';
    }
}
