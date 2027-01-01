<?php

namespace App\Services\Odoo\StockAndOrders\Matching;

use App\Enums\Odoo\OdooDomain;
use App\Models\OdooDelivery;
use App\Models\ReturnShipment;
use App\Services\Odoo\Contracts\GivesRowsToMatch;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Data\WaitsForAChoice;
use App\Services\Odoo\StockAndOrders\Orders\RecordsSales;
use App\Services\Odoo\StockAndOrders\Orders\SaleInOdoo;
use App\Services\Odoo\StockAndOrders\Orders\SaleLine;
use App\Services\Odoo\StockAndOrders\Orders\SaleOfTheShop;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Orders\SalesOfTheShop;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\RemoteValue;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Each sale beside its sale in Odoo: the amount, and how many pieces were ordered, left and came back. */
class OrdersToMatch implements GivesRowsToMatch
{
    private const FIELDS = ['name', 'state', 'currency_id', 'amount_total', 'amount_untaxed', 'amount_tax', 'date_order'];

    private const AT_ONCE = 100;

    public function __construct(
        private readonly SalesOfTheShop $sales,
        private readonly SalePolicy $policy,
        private readonly Scopes $scopes,
        private readonly LinkBook $links,
        private readonly ReadsOdoo $odoo,
    ) {
    }

    public function kind(): string
    {
        return 'sales';
    }

    public function needsSides(): array
    {
        return ['shop', 'odoo'];
    }

    public function rows(OdooScope $scope, MatchingPeriod $period): iterable
    {
        [$from, $until] = [CarbonImmutable::parse($period->from, $period->timezone)->startOfDay(), CarbonImmutable::parse($period->until, $period->timezone)->endOfDay()];
        $given = [];
        foreach ($this->refsPlacedBetween($from, $until)->chunk(self::AT_ONCE) as $refs) {
            foreach ($this->both($scope, $refs->map($this->sales->read(...))->filter(fn (?SaleOfTheShop $sale): bool => $sale !== null && $this->belongs($scope, $sale)), $period) as $row) {
                $given[$row->event] = true;
                yield $row;
            }
        }
        // A sale of Odoo whose order lies outside the period, or that has none.
        foreach ($this->odoo->all($scope, Refs::SALE, [
            ['company_id', '=', $scope->companyId], ['state', 'in', ['sale', 'done']], ['date_order', '>=', $from->utc()->format('Y-m-d H:i:s')], ['date_order', '<=', $until->utc()->format('Y-m-d H:i:s')],
        ], self::FIELDS) as $record) {
            $local = $this->links->localOf($scope, $record->ref, 'order') ?? $this->links->localOf($scope, $record->ref, 'channel_order');
            if ($local === null) {
                yield $this->theirs($scope, $record, null, $period);
            } elseif (!isset($given[self::eventOf($local)])) {
                $sale = $this->sales->read($local);
                if ($sale !== null && !$sale->isCancelled) {
                    yield $this->ours($sale, $period);
                }
                yield $this->theirs($scope, $record, $local, $period);
            }
        }
    }

    public function rowsOf(OdooScope $scope, LocalRef $local): iterable
    {
        if (!in_array($local->type, ['order', 'channel_order'], true)) {
            return;
        }
        $sale = $this->sales->read($local);
        if ($sale !== null && $this->belongs($scope, $sale)) {
            yield from $this->both($scope, collect([$sale]), new MatchingPeriod(from: '', until: '', timezone: config('app.timezone')));
        }
    }

    /**
     * @param Collection<int, SaleOfTheShop> $sales
     * @return iterable<MatchingRow>
     */
    private function both(OdooScope $scope, Collection $sales, MatchingPeriod $period): iterable
    {
        $remotes = [];
        foreach ($sales as $sale) {
            $remote = $this->links->remoteOf($scope, $sale->ref, Refs::SALE);
            if ($remote !== null) {
                $remotes[$remote->id] = $sale->ref;
            }
            if (!$sale->isCancelled) {
                yield $this->ours($sale, $period);
            }
        }
        if ($remotes === []) {
            return;
        }
        foreach ($this->odoo->all($scope, Refs::SALE, [['id', 'in', array_keys($remotes)], ['state', '!=', 'cancel']], self::FIELDS) as $record) {
            yield $this->theirs($scope, $record, $remotes[$record->ref->id], $period);
        }
    }

    private function ours(SaleOfTheShop $sale, MatchingPeriod $period): MatchingRow
    {
        $ordered = array_sum(array_map(static fn (SaleLine $line): int => $line->kind === SaleLine::GOODS ? $line->quantity : 0, $sale->lines));
        $returned = $sale->orderId === null ? 0 : (int) ReturnShipment::query()->where('order_id', $sale->orderId)
            ->whereIn('status', [ReturnShipment::STATUS_RECEIVED, ReturnShipment::STATUS_RESTOCKED])->sum('qty');

        return new MatchingRow(
            side: 'shop', event: self::eventOf($sale->ref), reference: $sale->number, currency: $sale->currency ?? '', amount: $sale->total->toStorage(),
            happenedOn: CarbonImmutable::parse($sale->placedAt, config('app.timezone'))->setTimezone($period->timezone)->toDateString(),
            figures: ['quantity' => (string) $ordered, 'delivered' => (string) ($sale->hasLeft ? $ordered : 0), 'returned' => (string) $returned],
            local: $sale->ref,
        );
    }

    private function theirs(OdooScope $scope, RemoteRecord $record, ?LocalRef $local, MatchingPeriod $period): MatchingRow
    {
        $sale = new SaleInOdoo($record);

        return new MatchingRow(
            side: 'odoo', event: $local === null ? 'odoo:' . Refs::SALE . ':' . $record->ref->id : self::eventOf($local), reference: (string) RemoteValue::text($record->values['name']),
            currency: $sale->currency() ?? '', amount: Money::of($sale->total())->toStorage(),
            happenedOn: CarbonImmutable::parse($record->values['date_order'], 'UTC')->setTimezone($period->timezone)->toDateString(),
            figures: ['net' => Money::of($record->values['amount_untaxed'])->toStorage(), 'tax' => Money::of($record->values['amount_tax'])->toStorage()] + ($local === null ? [] : $this->piecesOf($scope, $local)),
            local: $local, remote: $record->ref, isFinal: $sale->isConfirmed(),
        );
    }

    /** @return array<string, string> none while no delivery of it was heard of: that is not known, and not nought */
    private function piecesOf(OdooScope $scope, LocalRef $local): array
    {
        $done = OdooDelivery::query()->where(['scope_id' => $scope->id, 'sale_type' => $local->type, 'sale_id' => (int) $local->id])->get();
        $pieces = static fn (string $way): string => (string) Money::sum($done->where('way', $way)->where('state', 'done')->flatMap(static fn (OdooDelivery $delivery): array => array_column($delivery->lines ?? [], 'ready'))->all());

        return $done->isEmpty() ? [] : ['delivered' => $pieces(OdooDelivery::OUT), 'returned' => $pieces(OdooDelivery::BACK)];
    }

    /** @return Collection<int, LocalRef> */
    private function refsPlacedBetween(CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        $between = array_map(static fn (CarbonImmutable $moment): string => $moment->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'), [$from, $until]);
        $orders = DB::table('orders')->whereBetween('created_at', $between)->orderBy('id')->pluck('id')->map($this->sales->refOfOrder(...));
        $mappings = Schema::hasTable('external_order_mappings') ? DB::table('external_order_mappings')->whereBetween('purchased_at', $between)->orderBy('id')->pluck('id')->map(static fn (int $id): LocalRef => Refs::channelOrder(id: $id)) : collect();

        return $orders->concat($mappings)->unique(self::eventOf(...))->values();
    }

    private function belongs(OdooScope $scope, SaleOfTheShop $sale): bool
    {
        return $this->policy->tells($scope, $sale) && $this->policy->began($scope, $sale) && !$this->isASellers($scope, $sale) && $this->scopes->of(new ShopEvent(
            domain: OdooDomain::Sales, name: RecordsSales::MOVED, of: $sale->ref, storefrontCountry: $sale->country, legalEntityId: $sale->legalEntityId, channel: $sale->channel,
        ))?->id === $scope->id;
    }

    /** One that waits for the choice is shown as missing there, for it is. */
    private function isASellers(OdooScope $scope, SaleOfTheShop $sale): bool
    {
        try {
            return $this->policy->isSoldForASeller($scope, $sale);
        } catch (WaitsForAChoice) {
            return false;
        }
    }

    private static function eventOf(LocalRef $local): string
    {
        return $local->type . ':' . $local->id;
    }
}
