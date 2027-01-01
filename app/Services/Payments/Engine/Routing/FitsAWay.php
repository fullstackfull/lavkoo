<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentAccountAssignment;
use App\Services\Payments\Engine\Contracts\AsksAboutPlans;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\PaymentContext;
use Illuminate\Container\Attributes\Singleton;

/** Whether one account carries the way, the programme and the plan the customer chose, and by which number of its own. */
#[Singleton]
final class FitsAWay
{
    public function __construct(private readonly PaymentConnectors $connectors, private readonly PlanMark $marks)
    {
    }

    /** @param list<PaymentMethodKind> $open what the assignment opens and the gateway has */
    public function whyNot(PaymentAccountAssignment $assignment, PaymentContext $context, array $open, WhatIsKnown $known): ?ExclusionReason
    {
        $ways = $known->waysOf(assignment: $assignment);
        $way = $context->way;
        if ($way === null) {
            return $ways->isDivided() && $this->carried(ways: $ways, open: $open) === [] ? ExclusionReason::WAY_OFF : null;
        }
        if (!in_array($way->kind, $open, true)) {
            return ExclusionReason::METHOD;
        }
        if (!$ways->isDivided()) {
            return $way->programme === null && $way->plan === null ? null : ExclusionReason::PROGRAMME_OFF;
        }
        $plan = $this->planOf(assignment: $assignment, context: $context);
        if ($way->plan !== null && ($plan === null || !$this->connectors->connector($assignment->gateway) instanceof AsksAboutPlans)) {
            return ExclusionReason::PLAN_NOT_OFFERED;
        }
        $asNumbered = new ChosenWay(kind: $way->kind, programme: $way->programme, plan: $plan);

        return $ways->whyNot(way: $asNumbered) ?? ($context->amount === null ? null : $ways->whyNotOfThisAmount(way: $asNumbered, amount: $context->amount));
    }

    /**
     * The way as this account knows it. Where the customer named none and the account carries only one, it is that one.
     *
     * @param list<PaymentMethodKind> $open
     */
    public function asCarried(PaymentAccountAssignment $assignment, PaymentContext $context, array $open, WhatIsKnown $known): ?ChosenWay
    {
        $ways = $known->waysOf(assignment: $assignment);
        $carried = $context->way === null ? $this->carried(ways: $ways, open: $open) : [];
        $way = $context->way ?? (count($carried) === 1 ? $carried[0] : null);
        if ($way === null) {
            return null;
        }
        $asNumbered = new ChosenWay(kind: $way->kind, programme: $way->programme, plan: $this->planOf(assignment: $assignment, context: $context));

        return new ChosenWay(...[...get_object_vars($asNumbered), 'integration' => $ways->integrationOf(way: $asNumbered)]);
    }

    /** @param list<PaymentMethodKind> $open @return list<ChosenWay> */
    public function carried(WaysOfAnAssignment $ways, array $open): array
    {
        return array_values(array_filter($ways->entries(), static fn (ChosenWay $way): bool => in_array($way->kind, $open, true)));
    }

    private function planOf(PaymentAccountAssignment $assignment, PaymentContext $context): ?string
    {
        return $context->way?->plan === null ? null : $this->marks->read(accountId: (int) $assignment->account_id, context: $context, way: $context->way);
    }
}
