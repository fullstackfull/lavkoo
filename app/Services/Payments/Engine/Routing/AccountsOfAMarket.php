<?php

namespace App\Services\Payments\Engine\Routing;

use App\Models\PaymentAccountAssignment;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Engine\Sellers\CollectionMandates;
use DateTimeInterface;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;

/** Reads everything that says who may collect in a market, in three queries however many gateways, accounts and rows there are. */
#[Singleton]
final class AccountsOfAMarket
{
    public function __construct(private readonly EngineTables $tables, private readonly CollectionMandates $mandates)
    {
    }

    /** @return Collection<string, Collection<int, PaymentAccountAssignment>> by gateway, with their accounts */
    public function assignments(string $market): Collection
    {
        if (!$this->tables->has('payment_account_assignments', 'payment_gateway_accounts')) {
            return collect();
        }

        return PaymentAccountAssignment::query()->where('market', $market)->with('account')->orderBy('id')->get()->groupBy('gateway');
    }

    /** @return list<int> accounts of another company that may collect for the one that sells */
    public function mandated(PaymentContext $context, DateTimeInterface $at): array
    {
        return $context->company === null || $context->company === PaymentContext::THE_SHOP_ITSELF
            ? []
            : $this->mandates->accountsThatCollectFor(companyId: $context->company, market: $context->market, at: $at)->all();
    }
}
