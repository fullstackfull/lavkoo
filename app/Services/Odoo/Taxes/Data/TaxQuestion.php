<?php

namespace App\Services\Odoo\Taxes\Data;

use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxGap;
use App\Services\Odoo\Data\LocalRef;

/** Everything that is known about one line and matters to its tax. What is not known is null, and is never filled in by a guess. */
final readonly class TaxQuestion
{
    public const GOODS = 'goods';
    public const SHIPPING = 'shipping';
    public const FEE = 'fee';
    public const SERVICE = 'service';

    public const OWN_SHOP = 'own_shop';

    public const BY_THE_COMPANY = 'company';
    public const BY_THE_PLATFORM = 'platform';

    /** A seller of ours, whose goods they are, owes the tax directly. */
    public const BY_THE_SELLER = 'seller';

    /** Goods of a seller of ours: whether the seller or the company owes the tax is for a rule that names the role, and nobody else, to say. */
    public const UNSETTLED = 'unsettled';

    /** What the conditions of a rule may ask about. */
    public const FACTS = ['subject', 'channel', 'from', 'to', 'goods_class', 'customer_kind', 'party_registered', 'contract', 'importer', 'role'];

    /**
     * @param string $amount what the line is priced at after its discounts, never negative
     * @param string|null $country the country whose tax is asked about
     * @param string|null $taxDate the day the tax falls due, in the time of that country
     * @param string $channel empty for the company's own shop, else the marketplace
     * @param string|null $collectedBy who takes the tax from the customer; a marketplace that nobody answered for is null
     * @param string|null $collectedTax what the platform took
     * @param string|null $chargedTax what the document itself says it charged, kept for comparing and never used to decide
     * @param array<string, string|null> $facts from, to, goods_class, customer_kind, party_registered, contract, importer, role
     * @param array<string, string> $evidence where the facts come from
     * @param TaxGap|null $gap what whoever asks already knows to be missing; the line is then not decided, whatever the rules say
     */
    public function __construct(
        public LocalRef $of,
        public TaxDirection $direction,
        public string $subject,
        public string $amount,
        public ?int $legalEntityId,
        public ?string $country,
        public ?string $taxDate,
        public ?string $currency,
        public ?int $decimals,
        public ?bool $priceIncludesTax,
        public string $channel = '',
        public ?string $collectedBy = null,
        public ?string $collectedTax = null,
        public ?string $chargedTax = null,
        public ?string $quantity = null,
        public array $facts = [],
        public array $evidence = [],
        public ?TaxGap $gap = null,
    ) {
    }

    /** @return array<string, string|null> */
    public function everyFact(): array
    {
        return ['subject' => $this->subject, 'channel' => $this->channel === '' ? self::OWN_SHOP : $this->channel] + $this->facts;
    }

    /** The same question asked twice has the same print; another amount, day or fact has another. */
    public function fingerprint(): string
    {
        $facts = array_filter($this->everyFact(), static fn (?string $value): bool => $value !== null);
        ksort($facts);

        return hash('sha256', (string) json_encode([
            $this->direction->value, $this->amount, $this->legalEntityId, $this->country, $this->taxDate, $this->currency, $this->decimals,
            $this->priceIncludesTax, $this->collectedBy, $this->collectedTax, $this->chargedTax, $this->quantity, $facts, $this->gap?->value,
        ]));
    }
}
