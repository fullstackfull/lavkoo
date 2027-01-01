<?php

namespace App\Services\OperationalCosts\Contributors;

use App\Enums\OperationalCosts\CostComponent;
use App\Enums\OperationalCosts\CostState;
use App\Services\OperationalCosts\Calculation\ServiceCostCalculator;
use App\Services\OperationalCosts\CostLedger;
use App\Services\OperationalCosts\Data\CostDraft;
use App\Services\OperationalCosts\Data\RecordOutcome;
use App\Services\OperationalCosts\Data\ServiceContext;
use App\Services\OperationalCosts\Sales\SaleDocument;
use App\Services\OperationalCosts\Support\FxConverter;
use App\Services\Payments\Settlements\Data\FeeOfAnOrder;
use App\Services\Payments\Settlements\FeesOfOrders;

/**
 * The fee the payment gateway took on a storefront order.
 *
 * The gateway is the company: its contract is looked up under the order's payment method code (`stripe`, `razorpay`...). Orders paid in cash, by wallet or
 * offline have no gateway and cost nothing here. An online payment with no contract for its gateway has a MISSING fee, which is what
 * the cost reports then show as the thing to set up. The actual fee later replaces the estimate (from the gateway's statement).
 *
 * Where the shop keeps the settlement of a payment (App\Services\Payments\Settlements), that settlement answers before the contract: the fee frozen with
 * the payment, by its own account, market and way, and then the one the statement charged. Both stand in the one slot of the order, so the real fee takes
 * the place of the estimate and is never added to it.
 */
class PaymentFeeContributor implements CostContributor
{
    use RecordsContractPricedCost;

    /** Payment methods that do not pass through a gateway that charges a fee. */
    private const NO_GATEWAY = ['cash_on_delivery', 'offline_payment', 'pay_by_wallet', 'cash', 'wallet', 'pay_by_cash', 'card_on_delivery', ''];

    public function __construct(
        private readonly ServiceCostCalculator $calculator,
        private readonly CostLedger $ledger,
        private readonly FxConverter $fx,
        private readonly FeesOfOrders $settled,
    ) {
    }

    public function contribute(SaleDocument $document): array
    {
        $method = (string) $document->paymentMethod;
        if ($document->subjectType !== SaleDocument::SUBJECT_ORDER || in_array($method, self::NO_GATEWAY, true) || $document->isCancelled()) {
            return [];
        }
        $settled = $this->settled->of($document->subjectId);
        if ($settled !== null) {
            return [$this->recordSettled(document: $document, fee: $settled, provider: $method)];
        }

        $context = new ServiceContext(
            serviceDate: $document->occurredAt,
            currency: $document->currency,
            units: array_sum(array_map(static fn ($line): int => $line->quantity, $document->lines)),
            value: $document->orderTotal ?? $document->netRevenue(),
            paymentMethod: $method,
            salesChannel: $document->salesChannel,
        );
        $cost = $this->calculator->price($method, [CostComponent::PaymentGateway], $context, $document->sellerId)[0];
        if ($cost->kind === 'not_priced') {
            return [];
        }

        return [$this->recordPriced(document: $document, component: CostComponent::PaymentGateway, cost: $cost, provider: $method)];
    }

    private function recordSettled(SaleDocument $document, FeeOfAnOrder $fee, string $provider): RecordOutcome
    {
        $converted = $fee->amount === null ? null : $this->fx->convert(amount: $fee->amount, from: $fee->currency, to: $this->fx->baseCurrency());

        return $this->ledger->record(new CostDraft(
            subjectType: $document->subjectType,
            subjectId: $document->subjectId,
            component: CostComponent::PaymentGateway,
            state: match (true) {
                $fee->amount === null => CostState::Missing,
                $fee->isReal => CostState::Actual,
                default => CostState::Estimated,
            },
            amount: $fee->amount,
            currency: $fee->currency,
            periodDate: $document->occurredAt,
            source: 'payment_settlement',
            identity: $fee->identity(),
            sellerId: $document->sellerId,
            salesChannel: $document->salesChannel,
            accountId: $document->accountId,
            orderId: $document->orderId,
            provider: $provider,
            externalReference: $document->reference,
            calcInputs: $fee->inputs,
            missingReason: $fee->amount === null ? 'settlement_tariff_missing' : null,
            occurredAt: $document->occurredAt,
            fxRate: $converted['rate'] ?? null,
            baseAmount: $converted['amount'] ?? null,
            baseCurrency: $converted === null ? null : $this->fx->baseCurrency(),
        ));
    }
}
