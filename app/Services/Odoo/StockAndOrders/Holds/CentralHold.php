<?php

namespace App\Services\Odoo\StockAndOrders\Holds;

use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\StockSharing;
use App\Enums\Odoo\WhenOdooIsSilent;
use App\Models\OdooStockHold;
use App\Models\OdooStockPlace;
use App\Models\Product;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\StockAndOrders\Orders\SaleOfTheShop;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaces;
use App\Services\Odoo\StockAndOrders\Support\BesideTheSale;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\StepInOdoo;
use App\Services\Odoo\StockAndOrders\Support\StepsDeclared;
use App\Services\Payments\Engine\Attempts\WhatIsPaidFor;
use App\Services\Payments\Engine\EngineTables;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Shops that sell the same units ask Odoo to keep them before a customer pays. It is the one question of this part that a customer waits for: each call has a short limit, and what is
 * answered when Odoo is silent was decided for the shelf.
 *
 * The units are kept by a transfer of their own, reserved and never done, and it counts only when Odoo says that it reserved all of them.
 *
 * Units the store keeps for one payment are kept here for that payment too: as long, and no longer.
 */
class CentralHold
{
    private const SECONDS_A_CALL = 4;

    private const SECONDS_IN_ALL = 10;

    private const MOVE = ['name', 'product_id', 'product_uom_qty', 'location_id', 'location_dest_id'];

    public function __construct(
        private readonly StockPlaces $places,
        private readonly Scopes $scopes,
        private readonly LinkBook $links,
        private readonly NamesReferences $references,
        private readonly ReadsOdoo $odoo,
        private readonly WritesToOdoo $writer,
        private readonly BesideTheSale $beside,
        private readonly EngineTables $tables,
        private readonly WhatIsPaidFor $paidFor,
    ) {
    }

    /**
     * @param Collection<int, covariant object> $lines the basket of one customer, whose units the store keeps already
     * @param array{customer_id: int, is_guest: bool} $shopper
     * @param list<string> $ofThisBasket the payments the store keeps units of this same basket for
     *
     * @return bool false when the customer may not pay
     */
    public function ask(Collection $lines, array $shopper, int $minutes, array $ofThisBasket = []): bool
    {
        if (!$this->places->areInUse()) {
            return true;
        }
        $asked = [];
        foreach ($lines as $line) {
            $place = $this->places->feeding((int) $line['product_id']);
            if ($place?->sharing === StockSharing::CentralHold && $place->hold_owner === KeptBy::Odoo) {
                $asked[$place->id]['place'] = $place;
                $same = $line['product_id'] . "\0" . $line['variant'];
                $asked[$place->id]['units'][$same] = ['product' => (int) $line['product_id'], 'variant' => (string) $line['variant'], 'units' => (int) $line['quantity'] + ($asked[$place->id]['units'][$same]['units'] ?? 0)];
            }
        }
        // The customer chooses another way to pay for what a code of theirs still keeps. It comes over to them when that code is ended.
        $asked = array_filter($asked, fn (array $one): bool => !$this->isKeptByThese(attempts: $ofThisBasket, place: $one['place'], units: $one['units']));
        $before = $this->waiting($shopper)->get();
        if ($asked === [] && $before->isEmpty()) {
            return true;
        }

        return $this->inAHurry(function () use ($asked, $before, $shopper, $minutes): bool {
            // Starting again takes the place of what this customer held before, here as in the store.
            $this->lettingGoNow($shopper)->concat($before)->each(fn (OdooStockHold $hold): bool => $this->drop($hold));
            foreach ($asked as ['place' => $place, 'units' => $units]) {
                if (!$this->hold(place: $place, units: array_values($units), shopper: $shopper, minutes: $minutes)) {
                    $this->letGo($shopper);

                    return false;
                }
            }

            return true;
        });
    }

    /** The payment came to nothing. Odoo is told later, by whoever lets go of what is over. @param array{customer_id: int, is_guest: bool} $shopper */
    public function letGo(array $shopper): void
    {
        $this->beside->try(function () use ($shopper): void {
            if ($this->places->areInUse()) {
                $this->waiting($shopper)->update(['state' => OdooStockHold::LETTING_GO]);
            }
        });
    }

    /** @param array{customer_id: int, is_guest: bool} $shopper */
    public function keepFor(string $attemptId, array $shopper, DateTimeInterface $until): void
    {
        $this->forAPayment(fn (): int => $this->waiting($shopper)->where('expires_at', '>', now())->update(['attempt_id' => $attemptId, 'expires_at' => $until]));
    }

    public function keepOnlyUntil(string $attemptId, DateTimeInterface $until): void
    {
        $this->forAPayment(fn (): int => $this->keptFor($attemptId)->where('expires_at', '>', $until)->update(['expires_at' => $until]));
    }

    /** That payment is over. Where the customer is paying for the same units another way by now, they stay theirs for as long as the store keeps them. */
    public function letGoOfAttempt(string $attemptId): void
    {
        $this->forAPayment(fn () => $this->keptFor($attemptId)->get()->each(function (OdooStockHold $hold): void {
            $shopper = ['customer_id' => $hold->customer_id, 'is_guest' => $hold->is_guest];
            $until = DB::table('checkout_holds')->where($shopper)->whereNull('attempt_id')->where('expires_at', '>', now())->whereIn('product_id', array_column($hold->lines, 'product'))->max('expires_at');
            $isTheirs = $until !== null && $this->waiting($shopper)->where('place_id', $hold->place_id)->doesntExist();
            $hold->update($isTheirs ? ['attempt_id' => null, 'expires_at' => $until] : ['state' => OdooStockHold::LETTING_GO]);
        }));
    }

    /** The units that were kept are those of this order now: they are counted once, as the order's. */
    public function becameTheOrder(SaleOfTheShop $sale): void
    {
        if ($sale->orderId === null || !$this->places->areInUse()) {
            return;
        }
        $order = DB::table('orders')->where('id', $sale->orderId)->first(['customer_id', 'is_guest', 'created_at']);
        $holds = $this->ofThePaymentOf(orderId: $sale->orderId)->where(['customer_id' => (int) $order->customer_id, 'is_guest' => (bool) $order->is_guest, 'state' => OdooStockHold::HELD])
            ->where('created_at', '<=', $order->created_at)->where('expires_at', '>=', $order->created_at)->lockForUpdate()->get();
        foreach ($holds as $hold) {
            $isOfIt = array_intersect(array_column($hold->lines, 'product'), $sale->productIds()) !== [];
            if ($isOfIt && !in_array($sale->orderId, $hold->placed_orders ?? [], true)) {
                $hold->update(['placed_orders' => [...($hold->placed_orders ?? []), $sale->orderId]]);
            }
        }
    }

    /** The step that gives the units back, for the one who is about to reserve them for the order itself. */
    public function lettingGo(OdooStockHold $hold): StepInOdoo
    {
        return StepInOdoo::press(
            name: StepsDeclared::LET_HOLD_GO, domain: OdooDomain::Stock, on: new RemoteRef(model: Refs::PICKING, id: $hold->remote_id), method: 'action_cancel', of: Refs::hold(id: $hold->id), endsIn: ['cancel'],
        );
    }

    /** Gives the units back now. What Odoo does not answer stays to be let go, and is tried again every minute. */
    public function drop(OdooStockHold $hold): bool
    {
        $hold->update(['state' => OdooStockHold::LETTING_GO]);
        $scope = $this->scopes->byId($hold->scope_id);
        try {
            $remote = $hold->remote_id ?? ($scope === null ? null : $this->lookFor($scope, $hold));
            if ($remote !== null) {
                $hold->remote_id = $remote;
                if ($scope === null || !$this->writer->perform($scope, $this->lettingGo($hold))->isDone()) {
                    $hold->save();

                    return false;
                }
            } elseif ($hold->created_at->gt(now()->subMinutes(10))) {
                return false;    // it may still arrive there
            }
        } catch (OdooStoppedHere) {
            return false;
        }
        $hold->update(['state' => OdooStockHold::GONE]);

        return true;
    }

    /**
     * @param list<array{product: int, variant: string, units: int}> $units
     * @param array{customer_id: int, is_guest: bool} $shopper
     */
    private function hold(OdooStockPlace $place, array $units, array $shopper, int $minutes): bool
    {
        $scope = $this->scopes->byId($place->scope_id);
        $hold = OdooStockHold::query()->create($shopper + ['scope_id' => $place->scope_id, 'place_id' => $place->id, 'lines' => $units, 'state' => OdooStockHold::ASKED, 'expires_at' => now()->addMinutes($minutes)]);
        try {
            $state = $scope === null ? null : $this->askOdoo(scope: $scope, place: $place, hold: $hold);
            $reason = $state === null ? 'odoo_is_silent' : ($state === 'assigned' ? null : 'not_enough_left');
        } catch (OdooStoppedHere $stopped) {
            [$state, $reason] = [null, $stopped->reason];
        } catch (Throwable $failure) {
            report($failure);
            [$state, $reason] = [null, 'part_failed'];
        }
        if ($state === 'assigned') {
            $hold->update(['state' => OdooStockHold::HELD]);

            return true;
        }
        $hold->update(['state' => OdooStockHold::LETTING_GO, 'reason' => $reason]);

        return $state === null && $this->maySellUnasked($place, $units);
    }

    /** @param Closure(): bool $work with a customer waiting for it */
    private function inAHurry(Closure $work): bool
    {
        $usual = ['odoo.timeout' => config('odoo.timeout'), 'odoo.connect_timeout' => config('odoo.connect_timeout')];
        config(array_map(static fn (mixed $seconds): int => min((int) $seconds, self::SECONDS_A_CALL), $usual));
        try {
            return $work();
        } finally {
            config($usual);
        }
    }

    /** The state of the transfer, or null when it was not answered in time. */
    private function askOdoo(OdooScope $scope, OdooStockPlace $place, OdooStockHold $hold): ?string
    {
        $until = microtime(true) + self::SECONDS_IN_ALL;
        $of = Refs::hold(id: $hold->id);
        $made = $this->writer->perform($scope, $this->making(scope: $scope, place: $place, hold: $hold));
        if (!$made->isDone()) {
            return null;
        }
        $hold->update(['remote_id' => $made->ref->id]);
        foreach ([
            [StepsDeclared::CONFIRM_HOLD, 'action_confirm', ['waiting', 'confirmed', 'assigned'], ['draft']],
            // Odoo refuses to reserve what it reserved by itself when it was confirmed.
            [StepsDeclared::RESERVE_HOLD, 'action_assign', ['assigned'], ['waiting', 'confirmed']],
        ] as [$name, $method, $endsIn, $from]) {
            $state = $this->odoo->one($scope, $made->ref, ['state'])?->values['state'];
            if (microtime(true) > $until) {
                return null;
            }
            if (in_array($state, $from, true) && !$this->writer->perform($scope, StepInOdoo::press(name: $name, domain: OdooDomain::Stock, on: $made->ref, method: $method, of: $of, endsIn: $endsIn))->isDone()) {
                return null;
            }
        }
        $state = $this->odoo->one($scope, $made->ref, ['state'])?->values['state'];
        if ($state !== 'assigned') {
            return $state;
        }
        // A transfer with a part of its goods calls itself ready where its kind is set to ship what there is.
        return $this->odoo->count($scope, Refs::MOVE, [['picking_id', '=', $made->ref->id], ['state', '!=', 'assigned']]) === 0 ? $state : 'confirmed';
    }

    private function making(OdooScope $scope, OdooStockPlace $place, OdooStockHold $hold): StepInOdoo
    {
        $origin = $this->references->referenceOf($scope, Refs::hold(id: $hold->id));
        $hasName = $this->odoo->has($scope, Refs::MOVE, ['name']);
        $route = ['location_id' => $place->remote_location_id, 'location_dest_id' => $place->remote_customer_location_id];
        $moves = array_map(fn (array $line): array => [0, 0, $route + ($hasName ? ['name' => $origin] : []) + [
            'product_id' => $this->links->remoteOf($scope, Refs::product(id: $line['product'], variant: $line['variant']), Refs::PRODUCT)?->id ?? throw new OdooStoppedHere('product_not_tied'),
            'product_uom_qty' => $line['units'],
        ]], $hold->lines);

        return new StepInOdoo(
            name: StepsDeclared::MAKE_HOLD, domain: OdooDomain::Stock, model: Refs::PICKING, method: 'create', of: Refs::hold(id: $hold->id),
            mayFill: ['company_id', 'picking_type_id', 'location_id', 'location_dest_id', 'origin', 'move_ids', ...array_map(static fn (string $field): string => 'move_ids.' . $field, self::MOVE)],
            values: $route + ['company_id' => $scope->companyId, 'picking_type_id' => $place->remote_delivery_type_id, 'origin' => $origin, 'move_ids' => $moves],
            foundBy: [['origin', '=', $origin]], is: static fn (RemoteRecord $found): bool => ($found->values['origin'] ?? null) === $origin,
        );
    }

    private function lookFor(OdooScope $scope, OdooStockHold $hold): ?int
    {
        foreach ($this->odoo->all($scope, Refs::PICKING, [['origin', '=', $this->references->referenceOf($scope, Refs::hold(id: $hold->id))]], ['state']) as $found) {
            return $found->ref->id;
        }

        return null;
    }

    /** Blindly only as far as the margin of the shelf leaves units for whoever else sells them. @param list<array{product: int, variant: string, units: int}> $units */
    private function maySellUnasked(OdooStockPlace $place, array $units): bool
    {
        if ($place->when_silent !== WhenOdooIsSilent::SellDownToMargin) {
            return false;
        }
        foreach (array_unique(array_column($units, 'product')) as $productId) {
            // The store has kept the units of this basket among the others already, so this is what is left after them.
            $standing = (int) Product::withoutGlobalScopes()->whereKey($productId)->value('current_stock') - (int) DB::table('checkout_holds')->where('product_id', $productId)->where('expires_at', '>', now())->sum('quantity');
            if ($standing < $place->silent_margin) {
                return false;
            }
        }

        return true;
    }

    /** @param array{customer_id: int, is_guest: bool} $shopper */
    private function waiting(array $shopper): Builder
    {
        return $this->ofNoPayment(OdooStockHold::query()->where($shopper)->where('state', OdooStockHold::HELD)->whereNull('placed_orders'));
    }

    /** What this customer had and gave up a moment ago is free before it is asked for again. @param array{customer_id: int, is_guest: bool} $shopper @return Collection<int, OdooStockHold> */
    private function lettingGoNow(array $shopper): Collection
    {
        return OdooStockHold::query()->where($shopper)->where('state', OdooStockHold::LETTING_GO)->whereNotNull('remote_id')->whereNull('placed_orders')->get();
    }

    private function keptFor(string $attemptId): Builder
    {
        return OdooStockHold::query()->where(['attempt_id' => $attemptId, 'state' => OdooStockHold::HELD])->whereNull('placed_orders');
    }

    private function ofNoPayment(Builder $holds): Builder
    {
        return $this->namesPayments() ? $holds->whereNull('attempt_id') : $holds;
    }

    /** What was kept for the payment of an order is its own; where nothing was, it is what its customer held. */
    private function ofThePaymentOf(int $orderId): Builder
    {
        $attempts = $this->namesPayments() ? $this->paidFor->attemptsThatWrote(orderId: $orderId) : [];
        $isKept = $attempts !== [] && OdooStockHold::query()->whereIn('attempt_id', $attempts)->exists();

        return $isKept ? OdooStockHold::query()->whereIn('attempt_id', $attempts) : $this->ofNoPayment(OdooStockHold::query());
    }

    /**
     * @param list<string> $attempts
     * @param array<string, array{product: int, variant: string, units: int}> $units
     */
    private function isKeptByThese(array $attempts, OdooStockPlace $place, array $units): bool
    {
        if ($attempts === [] || !$this->namesPayments()) {
            return false;
        }

        return OdooStockHold::query()->where(['place_id' => $place->id, 'state' => OdooStockHold::HELD])->whereIn('attempt_id', $attempts)->whereNull('placed_orders')->where('expires_at', '>', now())->get()
            ->contains(static fn (OdooStockHold $hold): bool => collect($units)->every(static fn (array $asked): bool => collect($hold->lines)
                ->contains(static fn (array $kept): bool => $kept['product'] === $asked['product'] && $kept['variant'] === $asked['variant'] && $kept['units'] >= $asked['units'])));
    }

    private function forAPayment(Closure $work): void
    {
        $this->beside->try(function () use ($work): void {
            if ($this->places->areInUse() && $this->namesPayments()) {
                $work();
            }
        });
    }

    private function namesPayments(): bool
    {
        return $this->tables->hasColumn('odoo_stock_holds', 'attempt_id');
    }
}
