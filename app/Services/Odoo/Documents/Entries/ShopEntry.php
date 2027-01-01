<?php

namespace App\Services\Odoo\Documents\Entries;

use App\Services\Odoo\Data\LocalRef;
use App\Services\OperationalCosts\Support\Money;

/** An amount that moves from one account to another with no paper for anybody: no customer, no tax, no line of goods. */
final readonly class ShopEntry
{
    /**
     * @param ?string $currency null where the shop did not write down which
     * @param ?string $country the market it belongs to, or null where nothing says
     * @param ?int $legalEntityId the company the record names, or null where it names none
     * @param bool $namesItsCompany whether a record of this kind names a company at all
     */
    public function __construct(
        public LocalRef $of,
        public Money $amount,
        public ?string $currency,
        public ?string $country,
        public ?int $legalEntityId,
        public bool $namesItsCompany,
        public string $moment,
        public string $text,
    ) {
    }
}
