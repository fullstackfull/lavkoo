<?php

namespace App\Services\Payments\Engine\Move;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Compare\ComparesTheChoices;
use App\Services\Payments\Engine\EngineTables;
use DomainException;
use Illuminate\Container\Attributes\Singleton;

/**
 * Goes through every account that serves one country and gives each one that is plain an assignment that does the same, so that no payment is chosen
 * otherwise on the next day. Each is tried first on payments nobody makes, before and after; one that would change a single answer, or that nobody
 * can read without guessing, stays closed: it is named with its reason and goes on as it was.
 */
#[Singleton]
final class CarriesOldAccountsOver
{
    public function __construct(
        private readonly MovesAGateway $moves,
        private readonly ComparesTheChoices $comparison,
        private readonly OldSettings $settings,
        private readonly EngineTables $tables,
    ) {
    }

    /** What would be done, with nothing written. @return list<OldAccount> */
    public function look(): array
    {
        return $this->tables->hasColumn('payment_gateway_accounts', 'governed_by_assignments')
            ? PaymentGatewayAccount::query()->where('governed_by_assignments', false)->orderBy('id')->get()->map($this->lookAt(...))->all()
            : [];
    }

    /** @return list<OldAccount> what was found of each, before the plain ones were carried over */
    public function carryOver(?int $by): array
    {
        $found = $this->look();
        foreach ($found as $account) {
            if ($account->isPlain()) {
                $this->moves->move(asked: $this->asked(account: $account), by: $by);
            }
        }

        return $found;
    }

    private function lookAt(PaymentGatewayAccount $account): OldAccount
    {
        $facts = ['accountId' => $account->id, 'gateway' => $account->gateway, 'market' => $account->storefront_country, 'environment' => $account->environment];
        $old = new OldAccount(...$facts);
        $problem = match (true) {
            $account->isReplaced() => 'another_merchant_took_its_place_and_it_only_finishes_its_payments',
            !$account->status => 'this_merchant_account_is_switched_off',
            $this->settings->accountOf(gateway: $account->gateway, market: $account->storefront_country)?->id !== $account->id => 'no_payment_goes_through_this_account_today',
            default => null,
        };
        if ($problem !== null) {
            return new OldAccount(...$facts, problems: [$problem]);
        }
        $plan = $this->moves->plan(asked: $this->asked(account: $old));
        if ($plan->problems !== [] || $plan->from !== MovePlan::FROM_AN_ACCOUNT) {
            return new OldAccount(...$facts, problems: $plan->problems ?: ['no_payment_goes_through_this_account_today']);
        }
        $limits = array_values(array_filter(array_merge(...array_map(
            static fn (array $agreed): array => [$agreed['minimum'] ?? null, $agreed['maximum'] ?? null],
            array_values($account->agreed_currencies ?? []),
        ))));
        $differences = [];
        try {
            $contexts = $this->comparison->invented(market: $plan->market, company: $plan->company, currency: (string) $plan->currency, limits: $limits);
            foreach ($this->comparison->asIfMoved(asked: $this->asked(account: $old), contexts: $contexts) as $comparison) {
                foreach ($comparison->differences() as $gateway => $columns) {
                    $differences = [...$differences, ...array_map(static fn (string $column): string => "$gateway: $column", $columns)];
                }
            }
        } catch (DomainException $refusal) {
            return new OldAccount(...$facts, problems: [$refusal->getMessage()]);
        }
        $differences = array_values(array_unique($differences));

        return new OldAccount(...$facts, problems: $differences === [] ? [] : ['another_choice_would_be_made_than_today'], differences: $differences);
    }

    private function asked(OldAccount $account): MoveAsked
    {
        return new MoveAsked(gateway: $account->gateway, market: $account->market);
    }
}
