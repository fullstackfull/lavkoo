<?php

namespace App\Services\Vendor;

use App\Models\WithdrawRequest;
use App\Services\Money\MoneyOfABalance;
use App\Services\Money\WhatABalanceIsCountedIn;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** What the shops asked for and nobody has decided yet: one stack for every currency, because no currency is added to another. */
class WhoWaitsForMoney
{
    public function __construct(private readonly WhatABalanceIsCountedIn $countedIn)
    {
    }

    /**
     * The scopes of the model stay on, so an employee of one country reads the stack of that country alone. A request on a wallet that adds two currencies is
     * in neither: its amount is money of no currency, and only how many there are of them is said.
     *
     * @return Collection<int, array{money: MoneyOfABalance, count: int, amount: float|null, since: CarbonInterface|null}> the largest stack first
     */
    public function stacks(): Collection
    {
        $requests = WithdrawRequest::query()->whereNull('delivery_man_id')->where('approved', 0)->get(['id', 'seller_id', 'amount', 'currency_code', 'created_at']);
        $money = $this->countedIn->theRequests(requests: $requests);

        return $requests->toBase()
            ->groupBy(static fn (WithdrawRequest $request): string => $money[$request->id]->addsSeveralCurrencies() ? '' : $money[$request->id]->currencyCodes()[0])
            ->map(static fn (Collection $stack): array => [
                'money' => $money[$stack->first()->id],
                'count' => $stack->count(),
                'amount' => $money[$stack->first()->id]->addsSeveralCurrencies() ? null : (float) $stack->sum('amount'),
                'since' => $stack->pluck('created_at')->filter()->min(),
            ])
            ->sortByDesc('count')->values();
    }
}
