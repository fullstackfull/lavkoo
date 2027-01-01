<?php

namespace App\Services\Payments\Engine\Accounts;

use App\Enums\Payments\AccountStanding;
use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentChannel;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\AccountInAShop;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Routing\AccountsOfAMarket;
use App\Services\Payments\Engine\Routing\AssignmentRank;
use App\Services\Payments\Engine\Routing\FitsAnAccount;
use App\Services\Payments\Engine\Sellers\WhoSells;
use Illuminate\Container\Attributes\Singleton;

/**
 * Says of an account, in every shop it is assigned to, whether its papers are in order, also while it is still off and untried. It asks what the choice
 * asks, in the same words, and no provider: whether the keys work is for {@see MerchantAccounts::check()}, and whether one order is taken for the choice.
 */
#[Singleton]
final class StandingOfAccounts
{
    public function __construct(
        private readonly PaymentConnectors $connectors,
        private readonly AccountsOfAMarket $accounts,
        private readonly FitsAnAccount $fits,
        private readonly WhoSells $sellers,
    ) {
    }

    /** @return list<AccountInAShop> */
    public function of(PaymentGatewayAccount $account): array
    {
        $assignments = PaymentAccountAssignment::query()->where('account_id', $account->id)->orderBy('id')->get();
        if ($assignments->isEmpty()) {
            return [new AccountInAShop($account->id, null, null, null, AccountStanding::NOT_ASSIGNED, ExclusionReason::NO_ASSIGNMENT, false)];
        }

        return $assignments->map(function (PaymentAccountAssignment $assignment) use ($account): AccountInAShop {
            $assignment->setRelation('account', $account);
            $reason = $this->whyNot(assignment: $assignment);
            $clashes = $reason === null ? $this->clashes(assignment: $assignment) : [];
            $reason = $clashes === [] ? $reason : ExclusionReason::TWO_ACCOUNTS_ALIKE;
            $standing = AccountStanding::of(reason: $reason);

            return new AccountInAShop(
                accountId: $account->id,
                assignmentId: $assignment->id,
                market: $assignment->market,
                currency: $assignment->currency,
                standing: $standing === AccountStanding::READY && ($account->verified_at === null || $account->environment !== 'live') ? AccountStanding::READY_TO_TEST : $standing,
                reason: $reason,
                isOn: $account->status && $assignment->isInForceAt(now()),
                clashesWith: $clashes,
            );
        })->all();
    }

    /** The reason in the channel and the country of order that come nearest: one open way is enough for the papers to be in order. */
    private function whyNot(PaymentAccountAssignment $assignment): ?ExclusionReason
    {
        $gateway = $this->connectors->describe($assignment->gateway);
        $company = $this->sellers->in(market: $assignment->market);
        if ($gateway === null || $company === null) {
            return $gateway === null ? ExclusionReason::NO_CONNECTOR : ExclusionReason::NO_SELLING_COMPANY;
        }
        $known = $this->accounts->known(context: $this->context($assignment, $company, PaymentChannel::WEB, null), gateways: [$gateway->key], at: now());
        $first = null;
        foreach ($assignment->channelsOpen() ?: [PaymentChannel::WEB->value] as $channel) {
            foreach ($assignment->orderCountriesOpen() ?: [null] as $country) {
                $context = $this->context($assignment, $company, PaymentChannel::tryFrom($channel) ?? PaymentChannel::WEB, $country);
                $why = $this->fits->whyNotAllowed(assignment: $assignment, context: $context, gateway: $gateway, known: $known);
                if ($why === null) {
                    return null;
                }
                $first ??= $why;
            }
        }

        return $first;
    }

    /** What is paid for is left out, so an assignment that closes some goods is asked about money that is no price of goods. */
    private function context(PaymentAccountAssignment $assignment, int $company, PaymentChannel $channel, ?string $country): PaymentContext
    {
        return new PaymentContext(
            market: $assignment->market,
            company: $company,
            currency: $assignment->currency,
            amount: null,
            channel: $channel,
            deliverTo: $country,
            goods: [],
        );
    }

    /** @return list<int> */
    private function clashes(PaymentAccountAssignment $assignment): array
    {
        $ways = $this->accounts->known(context: $this->context($assignment, (int) $assignment->company_id, PaymentChannel::WEB, null), gateways: [], at: now());

        return PaymentAccountAssignment::query()
            ->where(['gateway' => $assignment->gateway, 'market' => $assignment->market, 'company_id' => $assignment->company_id, 'currency' => $assignment->currency, 'is_on' => true])
            ->whereKeyNot($assignment->id)->with('account')->get()
            ->filter(fn (PaymentAccountAssignment $other): bool => $other->account?->status
                && $other->account->environment === $assignment->account->environment
                && AssignmentRank::areAlike(one: $assignment, other: $other, ways: $ways->waysOf(assignment: $assignment), otherWays: $ways->waysOf(assignment: $other))
                && $this->whyNot(assignment: $other) === null)
            ->pluck('account_id')->map(intval(...))->unique()->values()->all();
    }
}
