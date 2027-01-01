<?php

namespace App\Services\Odoo\Trade\Prices;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\TradePriceRule;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\TradeDoor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

/**
 * Prices with days begin and end though nothing changes in Odoo. Each is read there once more before it is used, for a line that was deleted is told by nobody.
 */
final readonly class PricesThatAreDue
{
    /** A price that ended while the shop was still asleep is taken off when it wakes. */
    private const DAYS_LOOKED_BACK = 7;

    public function __construct(private Scopes $scopes, private TradeDoor $door, private HearsPriceRules $hears)
    {
    }

    /** @return int how many prices changed */
    public function take(): int
    {
        $changed = 0;
        foreach ($this->scopes->openFor(OdooDomain::Prices) as $scope) {
            if ($this->door->isOpen(scope: $scope, domain: OdooDomain::Prices)) {
                foreach ($this->rulesAtTheirDay($scope)->pluck('product_id')->unique() as $productId) {
                    $changed += $this->takeForOne(scope: $scope, productId: $productId);
                }
            }
        }

        return $changed;
    }

    private function takeForOne(OdooScope $scope, int $productId): int
    {
        $changed = 0;
        foreach (TradePriceRule::where(['scope_id' => $scope->id, 'product_id' => $productId, 'use' => TradePriceRule::USE_PRICE])->orderBy('remote_id')->get() as $rule) {
            $record = $this->door->odoo->one(scope: $scope, ref: new RemoteRef(model: $this->hears->model(), id: $rule->remote_id), fields: $this->hears->fields($scope));
            if ($record === null) {
                $rule->update(['use' => TradePriceRule::USE_NONE, 'reason' => 'it_is_no_longer_in_odoo']);
                continue;
            }
            $changed += $this->hears->take(scope: $scope, record: $record) === InboundResult::Updated ? 1 : 0;
        }

        return $changed;
    }

    /** @return Collection<int, TradePriceRule> */
    private function rulesAtTheirDay(OdooScope $scope): Collection
    {
        $now = Date::now();

        return TradePriceRule::where(['scope_id' => $scope->id, 'use' => TradePriceRule::USE_PRICE])->whereNotNull('product_id')
            ->where(static fn ($query) => $query->whereBetween('starts_at', [$now->copy()->subDays(self::DAYS_LOOKED_BACK), $now])->orWhereBetween('ends_at', [$now->copy()->subDays(self::DAYS_LOOKED_BACK), $now]))
            ->get();
    }
}
