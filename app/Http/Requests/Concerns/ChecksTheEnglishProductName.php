<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Validator;

/**
 * The English name of a product, read without crashing on a post that does not carry one.
 *
 * Both product forms read it as `is_null($this['name'][array_search('EN', $this['lang'])])`, which is two defects in one line. A post with
 * no `lang` at all -- nothing in `rules()` requires it -- makes `array_search()` receive null, which in PHP 8 is a TypeError, so the seller
 * gets a 500 where they should get the refusal this very check exists to give. And `is_null()` accepts a name that was SENT and left blank:
 * `'name' => 'required'` passes as long as the array is not empty, so `name[0]=''` saved a product with no name, shown as a blank line on
 * every screen that lists it.
 *
 * `array_search()` returning false where the panel sent no English column was ALREADY read as position 0, because `$array[false]` is
 * `$array[0]`; that is kept deliberately rather than turned into a refusal, so a form that posts its languages in another order, or without
 * the English column, behaves exactly as it does today.
 */
trait ChecksTheEnglishProductName
{
    protected function refuseAProductWithNoEnglishName(Validator $validator): void
    {
        $languages = is_array($this['lang']) ? $this['lang'] : [];
        $names = is_array($this['name']) ? $this['name'] : [];
        $english = array_search('EN', $languages) ?: 0;

        if (trim((string) ($names[$english] ?? '')) === '') {
            $validator->errors()->add('name', translate('name_field_is_required') . '!');
        }
    }
}
