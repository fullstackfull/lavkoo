<?php

namespace App\Services\Fulfillment\Decision\Data;

/** Who sells. Who bought is a number and his groups, and only where a rule of the owner asks for them. */
final readonly class SellerAsked
{
    /**
     * @param string|null $market the country of the storefront that sells
     * @param string|null $branch a branch of the shop itself
     * @param int|null $sellerId 0 is the shop itself
     * @param string|null $supplier '' where no supplier is behind the goods
     * @param int|null $influencerShopId 0 where it was not sold through one
     * @param int|null $customerId 0 for a guest
     * @param list<string>|null $customerGroups
     */
    public function __construct(
        public ?string $market,
        public ?int $legalEntityId = null,
        public ?string $branch = null,
        public ?string $channel = null,
        public ?int $sellerId = null,
        public ?string $supplier = null,
        public ?int $influencerShopId = null,
        public ?int $customerId = null,
        public ?array $customerGroups = null,
    ) {
    }
}
