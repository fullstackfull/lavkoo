<?php

namespace App\Services\Odoo\Documents\Data;

use App\Enums\Odoo\DocumentKind;
use App\Services\Odoo\Data\LocalRef;
use App\Services\OperationalCosts\Support\Money;

/** What a seller owes the shop, or the shop a creator, as the book of the shop that decided it says. Nothing of it is worked out here. */
final readonly class Due
{
    /**
     * @param LocalRef $partner the seller or the creator
     * @param string $setting `commission`, `creator`, `seller_goods` or `seller_share`: the journal, product and tax of the document are set under it
     * @param ?string $number of the paper the shop itself gave out
     */
    public function __construct(
        public LocalRef $of,
        public DocumentKind $kind,
        public LocalRef $partner,
        public string $moveType,
        public string $setting,
        public Money $net,
        public Money $tax,
        public string $currency,
        public ?int $legalEntityId,
        public string $day,
        public string $text,
        public ?string $number,
        public bool $stands,
        public string $create,
        public string $post,
    ) {
    }

    public function under(string $setting): self
    {
        return new self(...['setting' => $setting] + get_object_vars($this));
    }

    public function total(): Money
    {
        return $this->net->plus($this->tax);
    }
}
