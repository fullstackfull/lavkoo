<?php

namespace App\Services\Odoo\Taxes\Sources;

use App\Enums\Odoo\TaxDirection;
use App\Models\ExternalOrderLine;
use App\Models\ExternalOrderMapping;
use App\Models\LegalEntity;
use App\Models\OdooTaxDecision;
use App\Models\SalesChannelAccount;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use App\Services\Odoo\Taxes\TaxDesk;
use App\Services\Odoo\Taxes\TaxPolicies;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Collection;

/** The questions a sale on a marketplace asks about its tax. Who collects there is the company's to answer once for each marketplace, and until then the sale is open. */
class ChannelOrderTaxes
{
    public const TYPE = 'channel_order';

    public function __construct(
        private readonly TaxDesk $desk,
        private readonly TaxDays $days,
        private readonly GoodsClasses $classes,
        private readonly TaxPolicies $policies,
        private readonly StorefrontCurrency $currencies,
    ) {
    }

    /** @return Collection<int, OdooTaxDecision> */
    public function decide(ExternalOrderMapping $sale): Collection
    {
        return $sale->cancelled_at === null ? $this->desk->ask($this->questionsOf($sale)) : collect();
    }

    /** @return list<TaxQuestion> */
    public function questionsOf(ExternalOrderMapping $sale): array
    {
        $entityId = SalesChannelAccount::query()->whereKey($sale->account_id)->value('legal_entity_id');
        if ($entityId === null) {
            return [];
        }
        $country = (string) LegalEntity::query()->whereKey($entityId)->value('country');
        $lines = ExternalOrderLine::query()->where('mapping_id', $sale->id)->orderBy('id')->get();
        $classes = $this->classes->of(legalEntityId: (int) $entityId, country: $country, productIds: $lines->pluck('product_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->values()->all());

        return $lines->filter(static fn (ExternalOrderLine $line): bool => $line->line_total !== null)->map(
            fn (ExternalOrderLine $line): TaxQuestion => new TaxQuestion(
                of: new LocalRef(type: self::TYPE, id: (string) $sale->id, line: (string) $line->id),
                direction: TaxDirection::Sale,
                subject: TaxQuestion::GOODS,
                amount: Money::of((string) $line->line_total)->minus((string) ($line->discount_total ?? '0'))->max(Money::zero())->toStorage(),
                legalEntityId: (int) $entityId,
                country: $country,
                taxDate: $this->days->of(legalEntityId: (int) $entityId, country: $country, placedAt: $sale->purchased_at, deliveredAt: $sale->delivered_at),
                currency: $line->currency ?? $sale->currency,
                decimals: ($line->currency ?? $sale->currency) === null ? null : $this->currencies->decimalsOf($line->currency ?? $sale->currency),
                priceIncludesTax: $sale->prices_include_tax,
                channel: $sale->sales_channel,
                collectedBy: $this->policies->collectorOf(legalEntityId: (int) $entityId, channel: $sale->sales_channel),
                collectedTax: $line->tax_total === null ? null : (string) $line->tax_total,
                chargedTax: $line->tax_total === null ? null : (string) $line->tax_total,
                quantity: (string) $line->quantity,
                facts: ['goods_class' => $classes[(int) $line->product_id] ?? null, 'role' => 'own_goods'],
                evidence: ['source' => 'external_order_lines', 'collector' => 'the answer of the company for this marketplace'],
            ),
        )->values()->push($this->shippingOf(sale: $sale, lines: $lines, entityId: (int) $entityId, country: $country))->filter()->values()->all();
    }

    /** What the customer paid for the way, with the tax of the sale that is on none of its lines. @param Collection<int, ExternalOrderLine> $lines */
    private function shippingOf(ExternalOrderMapping $sale, Collection $lines, int $entityId, string $country): ?TaxQuestion
    {
        if ($sale->shipping_total === null || !Money::of((string) $sale->shipping_total)->isPositive()) {
            return null;
        }
        $isKnown = $sale->tax_total !== null && $lines->every(static fn (ExternalOrderLine $line): bool => $line->tax_total !== null);
        $tax = $isKnown ? Money::of((string) $sale->tax_total)->minus(Money::sum($lines->pluck('tax_total'))) : null;
        $tax = $tax?->isNegative() ? null : $tax?->toStorage();

        return new TaxQuestion(
            of: new LocalRef(type: self::TYPE, id: (string) $sale->id, line: OrderTaxes::SHIPPING_LINE),
            direction: TaxDirection::Sale,
            subject: TaxQuestion::SHIPPING,
            amount: Money::of((string) $sale->shipping_total)->toStorage(),
            legalEntityId: $entityId,
            country: $country,
            taxDate: $this->days->of(legalEntityId: $entityId, country: $country, placedAt: $sale->purchased_at, deliveredAt: $sale->delivered_at),
            currency: $sale->currency,
            decimals: $sale->currency === null ? null : $this->currencies->decimalsOf($sale->currency),
            priceIncludesTax: $sale->prices_include_tax,
            channel: $sale->sales_channel,
            collectedBy: $this->policies->collectorOf(legalEntityId: $entityId, channel: $sale->sales_channel),
            collectedTax: $tax,
            chargedTax: $tax,
            quantity: '1',
            facts: ['role' => 'own_goods'],
            evidence: ['source' => 'external_order_mappings.shipping_total'],
        );
    }
}
