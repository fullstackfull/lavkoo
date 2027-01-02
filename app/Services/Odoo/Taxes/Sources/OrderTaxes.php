<?php

namespace App\Services\Odoo\Taxes\Sources;

use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxGap;
use App\Models\LegalEntity;
use App\Models\OdooTaxDecision;
use App\Models\Order;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\Invoicing\PaidOrderReader;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use App\Services\Odoo\Taxes\TaxDecisionBook;
use App\Services\Odoo\Taxes\TaxDesk;
use App\Services\Odoo\Taxes\Who\TaxAnswers;
use App\Services\Odoo\Taxes\Who\WhoOwesTheTax;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Orders\DiscountsOfAnOrder;
use App\Services\Shipping\DestinationCountryCode;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The questions an order of the shop asks about its tax. It reads the order as it was sold, after its sale, and changes nothing of it. */
class OrderTaxes
{
    public const TYPE = 'order';
    public const SHIPPING_LINE = 'shipping';

    /** What of an order is not sold, or not yet: it owes no tax and asks nothing. */
    private const NOT_A_SALE = ['canceled', 'failed'];

    public function __construct(
        private readonly TaxDesk $desk,
        private readonly TaxDecisionBook $book,
        private readonly TaxDays $days,
        private readonly GoodsClasses $classes,
        private readonly StorefrontCurrency $currencies,
        private readonly WhoOwesTheTax $who,
        private readonly PaidOrderReader $paid,
    ) {
    }

    /** @return Collection<int, OdooTaxDecision> */
    public function decide(Order $order): Collection
    {
        $questions = $this->isASaleOfOurs($order) ? $this->questionsOf($order) : [];
        if ($questions === []) {
            return collect();
        }
        $kept = $this->desk->ask($questions);
        if ($kept->isNotEmpty()) {
            $this->setAsideWhatIsNoLongerInTheOrder(order: $order, questions: $questions);
        }

        return $kept;
    }

    /** A sale of a marketplace is asked about under the marketplace's own order, so that one sale never has two answers. */
    private function isASaleOfOurs(Order $order): bool
    {
        return !in_array($order->order_status, self::NOT_A_SALE, true)
            && $order->payment_method !== config('sales_channels.dispatch.payment_method', 'marketplace_prepaid')
            && $order->legal_entity_id !== null;
    }

    /** @return list<TaxQuestion> */
    public function questionsOf(Order $order): array
    {
        $entityId = (int) $order->legal_entity_id;
        $country = (string) LegalEntity::query()->whereKey($entityId)->value('country');
        $currency = orderCurrencyCode($order);
        $taxOfTheLines = Money::sum($order->details->map(static fn (object $line): Money => Money::of((float) $line->tax)));
        // An order taxed as a whole keeps no tax on its lines; a zero there is "not kept", and is not compared as if it were charged.
        $linesKeepTheirTax = !$taxOfTheLines->isZero() || Money::of((float) $order->total_tax_amount)->isZero();
        $classes = $this->classes->of(legalEntityId: $entityId, country: $country, productIds: $order->details->pluck('product_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->values()->all());
        $taxDate = $this->days->of(legalEntityId: $entityId, country: $country, placedAt: $order->created_at, deliveredAt: $this->deliveredAt($order));
        $to = $this->destinationOf(order: $order, home: $country);
        $about = [
            'direction' => TaxDirection::Sale,
            'legalEntityId' => $entityId,
            'country' => $country,
            'taxDate' => $taxDate,
            'currency' => $currency,
            'decimals' => $this->currencies->decimalsOf($currency),
        ];
        $storefront = (string) ($order->storefront_country ?: $country);
        $ofGoods = $this->whoOwes(order: $order, country: $country, storefront: $storefront, saleKind: TaxAnswers::OWN_GOODS, to: $to, taxDate: $taxDate);
        $ofShipping = $this->whoOwes(order: $order, country: $country, storefront: $storefront, saleKind: TaxAnswers::SHIPPING, to: $to, taxDate: $taxDate);
        $facts = ['to' => $to, 'role' => $order->seller_is === 'admin' ? 'own_goods' : 'goods_of_a_seller'];

        $prices = $this->pricesOf(order: $order);
        $questions = [];
        foreach ($order->details as $line) {
            $questions[] = $this->question(
                order: $order,
                line: (string) $line->id,
                subject: TaxQuestion::GOODS,
                amount: $prices[(string) $line->id],
                model: $line->tax_model,
                charged: $linesKeepTheirTax ? $this->chargedOn(order: $order, line: $line) : null,
                quantity: (string) $line->qty,
                about: $about + $ofGoods,
                facts: $facts + ['goods_class' => $classes[(int) $line->product_id] ?? null],
            );
        }

        $shipping = $prices[self::SHIPPING_LINE];
        if ($shipping->isPositive()) {
            $questions[] = $this->question(
                order: $order,
                line: self::SHIPPING_LINE,
                subject: TaxQuestion::SHIPPING,
                amount: $shipping,
                model: $order->tax_model,
                charged: null,
                quantity: '1',
                about: $about + $ofShipping,
                facts: $facts,
            );
        }

        return $questions;
    }

    /** @return array{collectedBy: string|null, gap: TaxGap|null} */
    private function whoOwes(Order $order, string $country, string $storefront, string $saleKind, ?string $to, ?string $taxDate): array
    {
        $gapOfTheCompany = $this->who->gapOfTheCompany(storefront: $storefront, country: $country, legalEntityId: (int) $order->legal_entity_id, day: $taxDate);
        [$collectedBy, $gap] = $order->seller_is === 'admin'
            ? $this->who->onOurOwn(country: $country, saleKind: $saleKind, goesAbroad: $to === null ? null : $to !== $country, day: $taxDate)
            : $this->who->ofASellersGoods(country: $country, storefront: $storefront, sellerId: (int) $order->seller_id, day: $taxDate);

        return ['collectedBy' => $collectedBy, 'gap' => $gapOfTheCompany ?? $gap];
    }

    /**
     * @param array<string, mixed> $about
     * @param array<string, string|null> $facts
     */
    private function question(Order $order, string $line, string $subject, Money $amount, ?string $model, ?Money $charged, string $quantity, array $about, array $facts): TaxQuestion
    {
        $decimals = (int) $about['decimals'];
        $priced = $amount->max(Money::zero())->toScale($decimals);

        return new TaxQuestion(...$about + [
            'of' => new LocalRef(type: self::TYPE, id: (string) $order->id, line: $line, version: $this->versionOf(order: $order, line: $line, priced: $priced)),
            'subject' => $subject,
            'amount' => $priced,
            'priceIncludesTax' => match ($model) {
                'include' => true,
                'exclude' => false,
                default => null,
            },
            'chargedTax' => $charged?->toScale($decimals),
            'quantity' => $quantity,
            'facts' => $facts,
            'evidence' => ['source' => 'orders', 'company' => 'orders.legal_entity_id', 'price_side' => 'tax_model', 'destination' => 'orders.shipping_address_data'],
        ]);
    }

    /** An edit that changed what a line costs makes its next version. Anything else, a class given later too, leaves a decided line as it is. */
    private function versionOf(Order $order, string $line, string $priced): string
    {
        $standing = OdooTaxDecision::query()
            ->standing()
            ->ofDocument((int) $order->legal_entity_id, self::TYPE, (string) $order->id)
            ->where('ref_line', $line)
            ->whereNull('corrects_id')
            ->orderByDesc('id')
            ->first();
        if ($standing === null) {
            return '';
        }

        return !$standing->treatment->isDecided() || Money::of((string) $standing->priced)->equals($priced)
            ? $standing->ref_version
            : (string) ((int) $standing->ref_version + 1);
    }

    private function chargedOn(Order $order, object $line): ?Money
    {
        $included = $line->included_tax ?? null;

        return match (true) {
            $line->tax_model === 'include' && $included === null => null,
            $line->tax_model === 'include' => Money::of(orderAmount(order: $order, amount: $included)),
            default => Money::of(orderAmount(order: $order, amount: $line->tax)),
        };
    }

    /**
     * What was paid for each line and for the delivery, on the side it was priced on: the figures the invoice is made of, to the last unit, so that one
     * line has one price on both.
     *
     * @return array<string, Money>
     */
    private function pricesOf(Order $order): array
    {
        try {
            $sale = $this->paid->read(orderId: (int) $order->id);
            $paid = collect($sale?->lines)
                ->mapWithKeys(static fn (PaidLine $line): array => [$line->line => $sale->hasTheTaxInItsPrices ? $line->paid : $line->paid->minus($line->chargedTax ?? 0)])
                ->all();
        } catch (DocumentWaits) {
            // No invoice is made of an order whose own figures do not stand. Its tax is asked about all the same, by what it does say.
            $discounts = DiscountsOfAnOrder::of(order: $order, details: $order->details);
            $paid = $order->details
                ->mapWithKeys(static fn (object $line): array => [(string) $line->id => DiscountsOfAnOrder::costOf(line: $line)->minus($discounts->offTheLine(line: (int) $line->id))])
                ->put(self::SHIPPING_LINE, Money::of($order->shipping_cost ?? 0)->minus($discounts->offTheDelivery))
                ->map(static fn (Money $amount): Money => Money::of(orderAmount(order: $order, amount: $amount->toFloat())))
                ->all();
        }

        return $paid + [self::SHIPPING_LINE => Money::zero()];
    }

    private function destinationOf(Order $order, string $home): ?string
    {
        return $order->order_type === 'POS' ? $home : DestinationCountryCode::of($order->shipping_address_data->country ?? null);
    }

    private function deliveredAt(Order $order): ?Carbon
    {
        $at = $order->orderStatusHistory()->where('status', 'delivered')->min('created_at');

        return $at === null ? null : Carbon::parse($at);
    }

    /** @param list<TaxQuestion> $questions */
    private function setAsideWhatIsNoLongerInTheOrder(Order $order, array $questions): void
    {
        $lines = array_map(static fn (TaxQuestion $question): string => $question->of->line, $questions);

        $this->book->setLinesAside(legalEntityId: (int) $order->legal_entity_id, type: self::TYPE, id: (string) $order->id, exceptLines: $lines);
    }
}
