<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Enums\Bnpl\LenderDecides;
use App\Services\Payments\Engine\Data\ChosenWay;
use Brick\Math\BigDecimal;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * A plan as its provider gave it. Every figure is the provider's, as text, in `currency`.
 *
 * `first` is what is paid today and is not among `later`; it may be larger or smaller than they are, and the last of them may differ from the others.
 * `total` is all the customer pays, `fees` included; `fees` is null where the provider says nothing of them, which is not the same as none. A plan whose
 * payments do not add up to its total is not a plan and is refused here, so that no page can show one.
 *
 * Inside a gateway that carries many, `way` names the bank or the company that lends, and its plan is the number the provider gave. `accountId` and
 * `rules` are the account and the version of its rules that gave it out: with another account or after another version it is asked for again.
 */
final readonly class ProviderPlan
{
    /** @param list<PlanPayment> $later */
    public function __construct(
        public string $gateway,
        public string $product,
        public string $currency,
        public PlanPayment $first,
        public array $later,
        public string $total,
        public ?string $fees = null,
        public ?DateTimeImmutable $validUntil = null,
        public ?string $termsUrl = null,
        public ?ChosenWay $way = null,
        public ?PlanRhythm $every = null,
        public ?LenderDecides $decides = null,
        public ?int $accountId = null,
        public ?string $rules = null,
    ) {
        $sum = BigDecimal::of($first->amount);
        foreach ($later as $payment) {
            $sum = $sum->plus($payment->amount);
        }
        if (!$sum->isEqualTo($total)) {
            throw new InvalidArgumentException("The payments of a plan of {$gateway} do not add up to its total.");
        }
        if ($fees !== null && BigDecimal::of($fees)->isGreaterThan($total)) {
            throw new InvalidArgumentException("The fees of a plan of {$gateway} are more than its total.");
        }
    }

    public function numberOfPayments(): int
    {
        return 1 + count($this->later);
    }

    /** What the customer pays beyond the price. The fees are in the total already, so nothing is added to this. */
    public function moreThan(string $price): string
    {
        return (string) BigDecimal::of($this->total)->minus($price);
    }

    public function isGoodAt(DateTimeImmutable $moment): bool
    {
        return $this->validUntil === null || $moment < $this->validUntil;
    }

    public function wasGivenOutBy(int $accountId, ?string $rules): bool
    {
        return $this->accountId === $accountId && $this->rules === $rules;
    }

    /** The same promise to a customer, whoever carries it. What one provider says and another is silent on makes two. */
    public function promisesTheSameAs(self $other): bool
    {
        return $this->promise() === $other->promise();
    }

    /** @return list<mixed> */
    private function promise(): array
    {
        $exact = static fn (?string $amount): ?string => $amount === null ? null : (string) BigDecimal::of($amount)->strippedOfTrailingZeros();
        $payment = static fn (PlanPayment $one): array => [$exact($one->amount), $one->dueOn?->format('Y-m-d')];

        return [
            $this->way?->kind, $this->way?->programme, $this->currency, $payment($this->first), array_map($payment, $this->later), $exact($this->total), $exact($this->fees),
            $this->every?->unit, $this->every?->count,
        ];
    }
}
