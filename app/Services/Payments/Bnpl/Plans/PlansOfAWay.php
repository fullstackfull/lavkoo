<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Enums\Bnpl\PlansAreSeen;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Engine\Data\ChosenWay;
use DateTimeImmutable;
use Illuminate\Container\Attributes\Tag;

/**
 * What may be said under a price of a bank or a company that lends. Whoever asks has the way and its account from `RoutesPayments` first; this decides no
 * eligibility and starts nothing.
 */
final readonly class PlansOfAWay
{
    /** @param iterable<GivesPlansOfAWay> $sources */
    public function __construct(#[Tag('payments.way_plans')] private iterable $sources, private ProgrammeRegister $programmes)
    {
    }

    /** Null where nothing is to be shown: neither a figure nor a paper that says where the figures are seen. */
    public function under(PriceShown $price, ChosenWay $way): ?WayShown
    {
        $gateway = $price->account->gateway;
        $said = $this->sourceOf(gateway: $gateway)?->ofWay(price: $price, way: $way);
        $now = now()->toDateTimeImmutable();
        $plans = is_array($said) ? array_values(array_filter($said, static fn (ProviderPlan $plan): bool => self::isShown(plan: $plan, price: $price, now: $now))) : [];
        $widget = $said instanceof ProviderWidget ? $said : null;

        return $plans !== [] || $widget !== null || $this->isSeenWhenPaying(gateway: $gateway, way: $way, currency: $price->currency)
            ? new WayShown(gateway: $gateway, accountId: $price->account->id, way: $way, plans: $plans, widget: $widget)
            : null;
    }

    /**
     * Each bank and each company once, in the order they are given: the account that carries a programme first comes first. Plans that promise the same are
     * shown once, from the first, and plans that differ stay, each with the account that gave it out.
     *
     * @param list<WayShown> $shown
     *
     * @return array<string, list<WayShown>> by the name of the way
     */
    public function eachOnce(array $shown): array
    {
        $byName = [];
        foreach ($shown as $one) {
            $already = $byName[$one->name()] ?? [];
            $seen = array_merge(...array_map(static fn (WayShown $earlier): array => $earlier->plans, $already));
            $new = array_values(array_filter($one->plans, static fn (ProviderPlan $plan): bool => !self::isAmong(plan: $plan, seen: $seen)));
            if ($already === [] || $new !== [] || $one->widget !== null) {
                $byName[$one->name()][] = new WayShown(gateway: $one->gateway, accountId: $one->accountId, way: $one->way, plans: $new, widget: $one->widget);
            }
        }

        return array_map(self::withoutTheSilent(...), $byName);
    }

    private function sourceOf(string $gateway): ?GivesPlansOfAWay
    {
        foreach ($this->sources as $source) {
            if ($source->gateway() === $gateway) {
                return $source;
            }
        }

        return null;
    }

    private function isSeenWhenPaying(string $gateway, ChosenWay $way, string $currency): bool
    {
        $row = $way->kind === PaymentMethodKind::PAY_LATER && $way->programme !== null ? $this->programmes->at(programme: $way->programme, gateway: $gateway) : null;

        return $row?->plans === PlansAreSeen::WHEN_PAYING && $row->currency === $currency;
    }

    private static function isShown(ProviderPlan $plan, PriceShown $price, DateTimeImmutable $now): bool
    {
        return $plan->currency === $price->currency && $plan->isGoodAt(moment: $now);
    }

    /** @param list<ProviderPlan> $seen */
    private static function isAmong(ProviderPlan $plan, array $seen): bool
    {
        foreach ($seen as $one) {
            if ($one->promisesTheSameAs($plan)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Beside one that gives figures, one that only says "when paying" says nothing more.
     *
     * @param list<WayShown> $ofOneName
     *
     * @return list<WayShown>
     */
    private static function withoutTheSilent(array $ofOneName): array
    {
        $speaking = array_values(array_filter($ofOneName, static fn (WayShown $one): bool => !$one->isSeenOnlyWhenPaying()));

        return $speaking === [] ? $ofOneName : $speaking;
    }
}
