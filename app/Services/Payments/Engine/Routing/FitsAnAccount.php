<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\CountsTheUnits;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\PaymentContext;
use Brick\Math\BigDecimal;
use Illuminate\Container\Attributes\Singleton;

/** Whether one account, through one assignment, may take one payment, and if not the first reason why. */
#[Singleton]
final class FitsAnAccount
{
    public function __construct(private readonly MerchantAccounts $accounts, private readonly CountsTheUnits $units, private readonly FitsAContract $contracts, private readonly FitsAWay $ways)
    {
    }

    public function whyNot(
        PaymentAccountAssignment $assignment,
        PaymentContext $context,
        GatewayDescription $gateway,
        string $environment,
        WhatIsKnown $known,
    ): ?ExclusionReason {
        $account = $assignment->account;

        return match (true) {
            !$assignment->isInForceAt($known->at) => ExclusionReason::NOT_IN_FORCE,
            $account === null || !$account->isGovernedByAssignments() || !$account->status => ExclusionReason::ACCOUNT_OFF,
            $account->environment !== $environment => ExclusionReason::ENVIRONMENT,
            $account->verified_at === null => ExclusionReason::ACCOUNT_NOT_VERIFIED,
            default => $this->whyNotAllowed(assignment: $assignment, context: $context, gateway: $gateway, known: $known),
        };
    }

    /** The same of an account that may still be off and untried: what its papers, its assignment and its gateway allow. */
    public function whyNotAllowed(PaymentAccountAssignment $assignment, PaymentContext $context, GatewayDescription $gateway, WhatIsKnown $known): ?ExclusionReason
    {
        $account = $assignment->account;

        return match (true) {
            !$this->isOfTheSeller(assignment: $assignment, account: $account, context: $context, mandated: $known->mandated) => ExclusionReason::ANOTHER_COMPANY,
            $assignment->currency !== $context->currency || !$this->isTaken(currency: $context->currency, gateway: $gateway) => ExclusionReason::CURRENCY,
            !$assignment->serves($context->channel) => ExclusionReason::CHANNEL,
            $this->methods(assignment: $assignment, gateway: $gateway) === [] => ExclusionReason::METHOD,
            $gateway->regions !== [] && !isset($gateway->regions[$account->region]) => ExclusionReason::REGION_UNKNOWN,
            default => $this->contracts->whyNot(assignment: $assignment, context: $context, gateway: $gateway, known: $known)
                ?? $this->ways->whyNot(assignment: $assignment, context: $context, open: $this->methods(assignment: $assignment, gateway: $gateway), known: $known)
                ?? ($this->holdsWhatAPaymentNeeds(assignment: $assignment, account: $account, gateway: $gateway) ? null : ExclusionReason::MISSING_CREDENTIALS)
                ?? ($context->amount === null ? null : $this->whyNotOfThisAmount(assignment: $assignment, gateway: $gateway, context: $context, known: $known)),
        };
    }

    private function holdsWhatAPaymentNeeds(PaymentAccountAssignment $assignment, PaymentGatewayAccount $account, GatewayDescription $gateway): bool
    {
        return $this->accounts->missing(account: $account) === [] && (!$gateway->asksForABranch || $assignment->branch() !== null);
    }

    /** @return list<PaymentMethodKind> what the assignment opens and the gateway has */
    public function methods(PaymentAccountAssignment $assignment, GatewayDescription $gateway): array
    {
        return array_values(array_filter($assignment->ways(), static fn (PaymentMethodKind $way): bool => in_array($way, $gateway->methods, true)));
    }

    private function whyNotOfThisAmount(PaymentAccountAssignment $assignment, GatewayDescription $gateway, PaymentContext $context, WhatIsKnown $known): ?ExclusionReason
    {
        $ofTheContract = $this->contracts->whyNotOfThisAmount(assignment: $assignment, context: $context, gateway: $gateway, known: $known);
        if ($ofTheContract !== null) {
            return $ofTheContract;
        }
        $amount = BigDecimal::of($context->amount);
        $takes = $gateway->currencies[$context->currency] ?? [];
        if ($assignment->isBelowItsLimit($context->amount) || (isset($takes['least']) && $amount->isLessThan($takes['least']))) {
            return ExclusionReason::AMOUNT_BELOW;
        }
        if ($assignment->isAboveItsLimit($context->amount) || (isset($takes['greatest']) && $amount->isGreaterThan($takes['greatest']))) {
            return ExclusionReason::AMOUNT_ABOVE;
        }
        try {
            $this->units->of(gateway: $gateway->key, amount: $context->amount, currency: $context->currency, account: $assignment->account);
        } catch (AmountNotExact) {
            return ExclusionReason::AMOUNT_NOT_EXACT;
        }

        return null;
    }

    /** @param list<int> $mandated */
    private function isOfTheSeller(PaymentAccountAssignment $assignment, PaymentGatewayAccount $account, PaymentContext $context, array $mandated): bool
    {
        return $assignment->company_id === $context->company
            && ((int) $account->legal_entity_id === $context->company || in_array((int) $account->id, $mandated, true));
    }

    private function isTaken(string $currency, GatewayDescription $gateway): bool
    {
        return $gateway->currencies === null || isset($gateway->currencies[$currency]);
    }
}
