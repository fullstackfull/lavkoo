<?php

namespace App\Services\Fulfillment\Providers\Oto;

/** Where a parcel goes, in the words OTO wrote itself. Our own key for the place is beside them and is never sent. */
final readonly class OtoDestination
{
    public function __construct(
        public string $country,
        public string $cityWord,
        public ?string $stateWord = null,
        public ?string $identity = null,
    ) {
    }
}
