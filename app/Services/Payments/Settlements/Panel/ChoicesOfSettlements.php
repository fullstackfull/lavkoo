<?php

namespace App\Services\Payments\Settlements\Panel;

use App\Models\LegalEntity;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentSettlementItem;
use Illuminate\Support\Collection;

/** What the filters and the form of the rules offer. */
final class ChoicesOfSettlements
{
    public function __construct(private readonly SettlementsInSight $sight)
    {
    }

    /** @return Collection<int, PaymentGatewayAccount> never their keys */
    public function accounts(): Collection
    {
        $held = $this->sight->markets();

        return PaymentGatewayAccount::query()->select(['id', 'gateway', 'label', 'environment', 'storefront_country'])
            ->when($held !== null, static fn ($accounts) => $accounts->whereIn('storefront_country', $held))->orderBy('gateway')->orderBy('id')->get();
    }

    /** @return array<int, string> */
    public function companies(): array
    {
        return LegalEntity::query()->get(['id', 'trade_name', 'legal_name'])->mapWithKeys(static fn (LegalEntity $company): array => [$company->id => $company->trade_name ?: $company->legal_name])->all();
    }

    /** @return list<string> the banks, lenders and networks of outlets payments went through */
    public function programmes(): array
    {
        return $this->sight->narrow(PaymentSettlementItem::query())->whereNotNull('programme')->distinct()->orderBy('programme')->pluck('programme')->all();
    }

    /** @return list<string> */
    public function currencies(): array
    {
        $of = fn (string $column): Collection => $this->sight->narrow(PaymentSettlementItem::query())->whereNotNull($column)->distinct()->pluck($column);

        return $of('paid_currency')->merge($of('settled_currency'))->unique()->sort()->values()->all();
    }
}
