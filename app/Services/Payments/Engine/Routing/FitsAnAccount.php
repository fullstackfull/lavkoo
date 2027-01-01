<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\PaymentContext;
use DateTimeInterface;
use Illuminate\Container\Attributes\Singleton;

/** Whether one account, through one assignment, may take one payment, and if not the first reason why. */
#[Singleton]
final class FitsAnAccount
{
    public function __construct(private readonly MerchantAccounts $accounts, private readonly PaymentConnectors $connectors)
    {
    }

    /** @param list<int> $mandated accounts that may collect for the company that sells */
    public function whyNot(
        PaymentAccountAssignment $assignment,
        PaymentContext $context,
        GatewayDescription $gateway,
        string $environment,
        array $mandated,
        DateTimeInterface $at,
    ): ?ExclusionReason {
        $account = $assignment->account;

        return match (true) {
            !$assignment->isInForceAt($at) => ExclusionReason::NOT_IN_FORCE,
            $account === null || !$account->isGovernedByAssignments() || !$account->status => ExclusionReason::ACCOUNT_OFF,
            $account->environment !== $environment => ExclusionReason::ENVIRONMENT,
            $account->verified_at === null => ExclusionReason::ACCOUNT_NOT_VERIFIED,
            !$this->isOfTheSeller(assignment: $assignment, account: $account, context: $context, mandated: $mandated) => ExclusionReason::ANOTHER_COMPANY,
            $assignment->currency !== $context->currency || !$this->isTaken(currency: $context->currency, gateway: $gateway) => ExclusionReason::CURRENCY,
            !$assignment->serves($context->channel) => ExclusionReason::CHANNEL,
            $this->methods(assignment: $assignment, gateway: $gateway) === [] => ExclusionReason::METHOD,
            $gateway->regions !== [] && !isset($gateway->regions[$account->region]) => ExclusionReason::REGION_UNKNOWN,
            $this->accounts->missing(account: $account) !== [] => ExclusionReason::MISSING_CREDENTIALS,
            default => $context->amount === null ? null : $this->whyNotOfThisAmount(assignment: $assignment, context: $context),
        };
    }

    /** @return list<PaymentMethodKind> what the assignment opens and the gateway has */
    public function methods(PaymentAccountAssignment $assignment, GatewayDescription $gateway): array
    {
        return array_values(array_filter($assignment->ways(), static fn (PaymentMethodKind $way): bool => in_array($way, $gateway->methods, true)));
    }

    private function whyNotOfThisAmount(PaymentAccountAssignment $assignment, PaymentContext $context): ?ExclusionReason
    {
        if ($assignment->isBelowItsLimit($context->amount)) {
            return ExclusionReason::AMOUNT_BELOW;
        }
        if ($assignment->isAboveItsLimit($context->amount)) {
            return ExclusionReason::AMOUNT_ABOVE;
        }
        try {
            $this->connectors->connector($assignment->gateway)?->amount(amount: $context->amount, currency: $context->currency);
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
