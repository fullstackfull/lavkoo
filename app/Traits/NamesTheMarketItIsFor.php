<?php

namespace App\Traits;

use App\Models\Scopes\SellerCountryRowScope;
use App\Services\Marketplace\AccountsPerMarket;

/** A row of a shop that may name the one market it is for. While the setting is off the column is not told to anybody. */
trait NamesTheMarketItIsFor
{
    protected static function bootNamesTheMarketItIsFor(): void
    {
        static::addGlobalScope(new SellerCountryRowScope());
    }

    protected function initializeNamesTheMarketItIsFor(): void
    {
        $this->mergeFillable([AccountsPerMarket::COLUMN]);
    }

    /** @return array<string> */
    public function getHidden(): array
    {
        return AccountsPerMarket::isOn() ? parent::getHidden() : [...parent::getHidden(), AccountsPerMarket::COLUMN];
    }
}
