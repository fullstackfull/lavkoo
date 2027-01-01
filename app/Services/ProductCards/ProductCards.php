<?php

namespace App\Services\ProductCards;

use App\Services\Marketplace\OutsideSellers;
use App\Utils\RequestArea;

/** Whether the products of several sellers who sell one article stand on one card. The owner decides it in the panel and no code writes it. */
final class ProductCards
{
    public const SETTING = 'product_cards_status';

    /** An app that can show the other sellers of a card says so. One that cannot is shown every product, as before: none of them may become impossible to find. */
    public const HEADER = 'X-Product-Cards';

    public function areOn(): bool
    {
        return (bool) getWebConfig(name: self::SETTING) && !OutsideSellers::areOff();
    }

    /** Whether the lists of this request show a card once. */
    public function standOnce(): bool
    {
        return $this->areOn() && !RequestArea::isPanel() && (!RequestArea::isApi() || request()->header(self::HEADER) === '1');
    }
}
