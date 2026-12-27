<?php

namespace App\Traits;

use App\Models\Product;

/**
 * The form of a product puts `name` into the box of the default language and each translation into the box of its own. Everywhere else the
 * name a product answers is the one of the reader's language, so a form filled with that one wrote it over the stored name when it was saved.
 */
trait AnswersAProductToItsForm
{
    /** @return array{name: string|null, details: string|null} */
    protected function theNameAndTheDetailsAsStored(Product $product): array
    {
        return ['name' => $product->getRawOriginal('name'), 'details' => $product->getRawOriginal('details')];
    }
}
