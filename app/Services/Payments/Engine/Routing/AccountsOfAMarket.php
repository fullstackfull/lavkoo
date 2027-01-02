<?php

namespace App\Services\Payments\Engine\Routing;

use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAccountWay;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Abilities\GatewayAbilities;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Engine\Sellers\CollectionMandates;
use App\Services\Payments\Engine\Settings\SettingsDocument;
use App\Services\Payments\Engine\Settings\SettingsInForce;
use Closure;
use DateTimeInterface;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Reads everything that says who may collect in a market, in three queries, and a fourth where a contract is written down, however many gateways, accounts and rows there are. */
#[Singleton]
final class AccountsOfAMarket
{
    /** Beside an assignment, so that a shop that divides no account is asked nothing more. */
    public const HOW_MANY_WAYS = 'ways_counted';

    public function __construct(private readonly EngineTables $tables, private readonly CollectionMandates $mandates, private readonly GatewayAbilities $abilities, private readonly SettingsInForce $settings)
    {
    }

    /** @return Collection<string, Collection<int, PaymentAccountAssignment>> by gateway, with their accounts */
    public function assignments(string $market): Collection
    {
        if (!$this->tables->has('payment_account_assignments', 'payment_gateway_accounts')) {
            return collect();
        }

        return PaymentAccountAssignment::query()->where('market', $market)->with('account')->orderBy('id')
            ->when($this->tables->has('payment_account_ways'), static fn (Builder $query): Builder => $query->select('payment_account_assignments.*')->selectSub(self::waysCounted(), self::HOW_MANY_WAYS))
            ->get()->groupBy('gateway');
    }

    /**
     * The same of a document that is not in force. One that is stored already keeps its number, and an account is on or off as the document says.
     *
     * @param array{accounts: list<array<string, mixed>>, assignments: list<array<string, mixed>>} $document
     * @return Collection<string, Collection<int, PaymentAccountAssignment>>
     */
    public function assignmentsAsWritten(array $document, string $market): Collection
    {
        if (!$this->tables->has('payment_account_assignments', 'payment_gateway_accounts')) {
            return collect();
        }

        $rows = collect($document['assignments'])->where('market', $market);
        $accounts = PaymentGatewayAccount::query()->findMany($rows->pluck('account_id')->unique())->keyBy('id');
        $stored = PaymentAccountAssignment::query()->where('market', $market)->get()
            ->mapWithKeys(static fn (PaymentAccountAssignment $one): array => [SettingsDocument::nameOf(row: $one->getAttributes(), key: SettingsDocument::ASSIGNMENT_KEY) => $one->id]);
        foreach ($document['accounts'] as $written) {
            $accounts->get($written['account_id'])?->setAttribute('status', $written['is_on']);
        }

        return $rows->map(static function (array $row) use ($accounts, $stored): PaymentAccountAssignment {
            $assignment = new PaymentAccountAssignment($row);
            $assignment->id = $stored->get(SettingsDocument::nameOf(row: $row, key: SettingsDocument::ASSIGNMENT_KEY));

            return $assignment->setRelation('account', $accounts->get($row['account_id']));
        })->groupBy('gateway');
    }

    /** @param list<string> $gateways @param Closure(): Collection<int, PaymentAccountWay>|null $ways of a document that is not in force */
    public function known(PaymentContext $context, array $gateways, DateTimeInterface $at, ?Closure $ways = null): WhatIsKnown
    {
        return new WhatIsKnown(
            mandated: $this->mandated(context: $context, at: $at),
            ask: fn (): array => $this->abilities->inForce(gateways: $gateways),
            askWays: $ways ?? fn (): Collection => $this->settings->ways(market: $context->market),
            at: $at,
        );
    }

    private static function waysCounted(): Builder
    {
        $ofTheSameShop = static fn (Builder $query, string $column): Builder => $query->whereColumn("payment_account_ways.$column", "payment_account_assignments.$column");

        return array_reduce(SettingsDocument::ASSIGNMENT_KEY, $ofTheSameShop, PaymentAccountWay::query()->selectRaw('count(*)'));
    }

    /** @return list<int> accounts of another company that may collect for the one that sells */
    private function mandated(PaymentContext $context, DateTimeInterface $at): array
    {
        return $context->company === null || $context->company === PaymentContext::THE_SHOP_ITSELF
            ? []
            : $this->mandates->accountsThatCollectFor(companyId: $context->company, market: $context->market, at: $at)->all();
    }
}
