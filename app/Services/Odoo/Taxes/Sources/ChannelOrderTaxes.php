<?php

namespace App\Services\Odoo\Taxes\Sources;

use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxGap;
use App\Models\ExternalOrderLine;
use App\Models\ExternalOrderMapping;
use App\Models\LegalEntity;
use App\Models\OdooTaxDecision;
use App\Models\Product;
use App\Models\SalesChannelAccount;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use App\Services\Odoo\Taxes\TaxDesk;
use App\Services\Odoo\Taxes\Who\TaxAnswers;
use App\Services\Odoo\Taxes\Who\WhoOwesTheTax;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The questions a sale on a marketplace asks about its tax. Who pays it there is the owner's to answer for each marketplace and country, and until then the sale is open. */
class ChannelOrderTaxes
{
    public const TYPE = 'channel_order';

    public function __construct(
        private readonly TaxDesk $desk,
        private readonly TaxDays $days,
        private readonly GoodsClasses $classes,
        private readonly WhoOwesTheTax $who,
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
        $taxDate = $this->days->of(legalEntityId: (int) $entityId, country: $country, placedAt: $sale->purchased_at, deliveredAt: $sale->delivered_at);
        $ofSellers = $this->productsOfSellers($lines);
        $to = $this->destinationOf($sale);
        $classes = $this->classes->of(legalEntityId: (int) $entityId, country: $country, productIds: $lines->pluck('product_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->values()->all());

        return $lines->filter(static fn (ExternalOrderLine $line): bool => $line->line_total !== null)->map(
            fn (ExternalOrderLine $line): TaxQuestion => new TaxQuestion(...$this->whoOwes(sale: $sale, country: $country, saleKind: isset($ofSellers[(int) $line->product_id]) ? TaxAnswers::GOODS_OF_A_SELLER : TaxAnswers::OWN_GOODS, to: $to, taxDate: $taxDate) + [
                'of' => new LocalRef(type: self::TYPE, id: (string) $sale->id, line: (string) $line->id),
                'direction' => TaxDirection::Sale,
                'subject' => TaxQuestion::GOODS,
                'amount' => Money::of((string) $line->line_total)->minus((string) ($line->discount_total ?? '0'))->max(Money::zero())->toStorage(),
                'legalEntityId' => (int) $entityId,
                'country' => $country,
                'taxDate' => $taxDate,
                'currency' => $line->currency ?? $sale->currency,
                'decimals' => ($line->currency ?? $sale->currency) === null ? null : $this->currencies->decimalsOf($line->currency ?? $sale->currency),
                'priceIncludesTax' => $sale->prices_include_tax,
                'channel' => $sale->sales_channel,
                'collectedTax' => $line->tax_total === null ? null : (string) $line->tax_total,
                'chargedTax' => $line->tax_total === null ? null : (string) $line->tax_total,
                'quantity' => (string) $line->quantity,
                'facts' => ['to' => $to, 'goods_class' => $classes[(int) $line->product_id] ?? null, 'role' => isset($ofSellers[(int) $line->product_id]) ? 'goods_of_a_seller' : 'own_goods'],
                'evidence' => ['source' => 'external_order_lines', 'collector' => 'the answer of the owner for this marketplace and country'],
            ]),
        )->values()->push($this->shippingOf(sale: $sale, lines: $lines, entityId: (int) $entityId, country: $country, to: $to, taxDate: $taxDate))->filter()->values()->all();
    }

    /** What the customer paid for the way, with the tax of the sale that is on none of its lines. @param Collection<int, ExternalOrderLine> $lines */
    private function shippingOf(ExternalOrderMapping $sale, Collection $lines, int $entityId, string $country, ?string $to, ?string $taxDate): ?TaxQuestion
    {
        if ($sale->shipping_total === null || !Money::of((string) $sale->shipping_total)->isPositive()) {
            return null;
        }
        $isKnown = $sale->tax_total !== null && $lines->every(static fn (ExternalOrderLine $line): bool => $line->tax_total !== null);
        $tax = $isKnown ? Money::of((string) $sale->tax_total)->minus(Money::sum($lines->pluck('tax_total'))) : null;
        $tax = $tax?->isNegative() ? null : $tax?->toStorage();

        return new TaxQuestion(...$this->whoOwes(sale: $sale, country: $country, saleKind: TaxAnswers::SHIPPING, to: $to, taxDate: $taxDate) + [
            'of' => new LocalRef(type: self::TYPE, id: (string) $sale->id, line: OrderTaxes::SHIPPING_LINE),
            'direction' => TaxDirection::Sale,
            'subject' => TaxQuestion::SHIPPING,
            'amount' => Money::of((string) $sale->shipping_total)->toStorage(),
            'legalEntityId' => $entityId,
            'country' => $country,
            'taxDate' => $taxDate,
            'currency' => $sale->currency,
            'decimals' => $sale->currency === null ? null : $this->currencies->decimalsOf($sale->currency),
            'priceIncludesTax' => $sale->prices_include_tax,
            'channel' => $sale->sales_channel,
            'collectedTax' => $tax,
            'chargedTax' => $tax,
            'quantity' => '1',
            'facts' => ['to' => $to, 'role' => 'own_goods'],
            'evidence' => ['source' => 'external_order_mappings.shipping_total'],
        ]);
    }

    /** @return array{collectedBy: string|null, gap: TaxGap|null} */
    private function whoOwes(ExternalOrderMapping $sale, string $country, string $saleKind, ?string $to, ?string $taxDate): array
    {
        [$collectedBy, $gap] = $this->who->onAChannel(
            channel: $sale->sales_channel,
            country: $country,
            saleKind: $saleKind,
            goesAbroad: $to === null ? null : $to !== $country,
            day: $taxDate,
        );

        return ['collectedBy' => $collectedBy, 'gap' => $gap];
    }

    private function destinationOf(ExternalOrderMapping $sale): ?string
    {
        $country = strtoupper(trim((string) data_get($sale->snapshot, 'destination.country')));

        return preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : null;
    }

    /** @param Collection<int, ExternalOrderLine> $lines @return array<int, int> the products of the lines that a seller put in the shop, by their number */
    private function productsOfSellers(Collection $lines): array
    {
        $ids = $lines->pluck('product_id')->filter()->unique();

        return $ids->isEmpty() ? [] : DB::table((new Product())->getTable())->whereIn('id', $ids)->where('added_by', 'seller')->pluck('id', 'id')->all();
    }
}
