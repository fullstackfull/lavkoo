<?php

namespace App\Services\Fulfillment\Decision\Trying;

use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\WhoShips;

/** One made-up parcel, with who ships it by the rules of today and who would by the new ones. */
final readonly class EffectOnASample
{
    public function __construct(public ParcelAsked $sample, public WhoShips $before, public WhoShips $after)
    {
    }

    public function isAnother(): bool
    {
        $mark = static fn (WhoShips $one): array => [$one->outcome, $one->chosen?->account->key(), $one->chosen?->service, $one->chosen?->booking, $one->chosen?->preparedBy?->key()];

        return $mark($this->before) !== $mark($this->after);
    }
}
