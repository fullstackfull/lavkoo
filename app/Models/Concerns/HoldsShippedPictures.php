<?php

namespace App\Models\Concerns;

use App\Services\Theme\Studio\ShippedPictures;

/** For a model whose JSON may name a picture that came with the themes: {@see ShippedPictures}. */
trait HoldsShippedPictures
{
    public function fromJson($value, $asObject = false)
    {
        return ShippedPictures::servedIn(held: parent::fromJson($value, $asObject));
    }
}
