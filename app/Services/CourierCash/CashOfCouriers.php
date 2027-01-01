<?php

namespace App\Services\CourierCash;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\PaymentMode;
use App\Models\BusinessSetting;
use App\Models\CourierCashLine;
use App\Models\Order;
use App\Models\CarrierDesk;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\OwnGoods\CarrierParcelSchema;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Statements\StatementsOfACarrier;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\WhatTheCourierCollects;
use App\Services\Platform\Policy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The cash that couriers of other companies took at the doors and have still to pay over. A courier is a connected company, or a name that was written on the
 * parcels; the riders of the shop have a page of their own. It reads the books and moves no money.
 *
 * An order a shop sends out itself is left out: its courier pays that shop, and nobody here waits for the money.
 */
final class CashOfCouriers
{
    public const RULE = 'cash_of_couriers_is_matched';

    /** The day the counting begins with: what was settled before it was never written down here. */
    public const SINCE = 'cash_of_couriers_since';

    private const CONNECTED = 'connected:';

    private const NAMED = 'named:';

    private const AT_A_TIME = 500;

    public function __construct(private readonly Policy $policy, private readonly ProviderRegistry $companies)
    {
    }

    public function isOn(): bool
    {
        return (bool) $this->policy->get(self::RULE);
    }

    public function since(): ?Carbon
    {
        $day = getWebConfig(name: self::SINCE);

        return is_string($day) && $day !== '' ? Carbon::parse($day)->startOfDay() : null;
    }

    public function countFrom(?string $day): void
    {
        BusinessSetting::query()->updateOrCreate(['type' => self::SINCE], ['value' => (string) $day]);
    }

    /** @return array<string, string> the name of every courier that ever took cash */
    public function couriers(): array
    {
        $connected = ProviderFulfillment::query()->where('payment_mode', PaymentMode::CashOnDelivery->value)->distinct()->pluck('provider')
            ->mapWithKeys(fn (string $company): array => [self::CONNECTED . $company => $this->nameOf(self::CONNECTED . $company)]);
        $named = $this->handedToANamedCourier()->toBase()
            ->selectRaw('LOWER(TRIM(delivery_service_name)) as courier, MIN(TRIM(delivery_service_name)) as name')
            ->groupByRaw('LOWER(TRIM(delivery_service_name))')->pluck('name', 'courier')
            ->mapWithKeys(static fn (string $name, string $courier): array => [self::NAMED . $courier => $name]);

        return $connected->merge($named)->sort()->all();
    }

    public function nameOf(string $courier): string
    {
        [$isConnected, $name] = self::partsOf($courier);

        return $isConnected ? ($this->companies->identity($name)?->label() ?? $name) : $name;
    }

    /** @return Builder<Order> every order the courier carried, delivered or not */
    public function ordersOf(string $courier): Builder
    {
        [$isConnected, $name] = self::partsOf($courier);

        return $isConnected
            ? Order::query()->whereHas('providerFulfillments', static fn (Builder $parcel): Builder => $parcel->where('provider', $name))
            : $this->handedToANamedCourier()->whereRaw('LOWER(TRIM(delivery_service_name)) = ?', [$name]);
    }

    /** @return Builder<Order> the orders that arrived and whose cash is not here in full; with `$isNamed`, only those a sheet does or does not name */
    public function open(string $courier, ?bool $isNamed = null): Builder
    {
        [$isConnected, $name] = self::partsOf($courier);
        $lines = static fn (QueryBuilder $line): QueryBuilder => $line->from('courier_cash_lines')->selectRaw('1')
            ->whereColumn('courier_cash_lines.order_id', 'orders.id')->where('courier_cash_lines.courier', $courier)->where('is_in_force', true);
        $arrived = $isConnected
            ? $this->ordersOf($courier)->whereHas('providerFulfillments', static fn (Builder $parcel): Builder => self::withItsCash($parcel->where('provider', $name)))
                ->where(fn (Builder $mine): Builder => $mine->whereNotIn('orders.id', $this->keptAtTheDesk($name)->select('order_id'))->orWhereExists($lines))
            : WhatTheCourierCollects::narrow($this->ordersOf($courier)->where('order_status', 'delivered'));

        return $arrived
            ->when($this->since(), static fn (Builder $orders, Carbon $day): Builder => $orders->where('orders.created_at', '>=', $day))
            ->whereNotExists(static fn (QueryBuilder $line): QueryBuilder => $lines($line)->where('is_settled', true))
            ->when($isNamed !== null, static fn (Builder $orders): Builder => $orders->whereExists($lines, not: !$isNamed));
    }

    /** Whether the company's own statements are taken on the page of one of its accounts: the cash of its parcels is followed there and not a second time here. */
    public function isKeptAtTheDesk(string $courier): bool
    {
        [$isConnected, $name] = self::partsOf($courier);

        return $isConnected && $this->accountsWithStatements($name) !== [];
    }

    /**
     * @param list<int> $orders
     * @return list<int> those of them whose cash is followed on the page of the account
     */
    public function amongThoseOfTheDesk(string $courier, array $orders): array
    {
        [$isConnected, $name] = self::partsOf($courier);

        return $isConnected ? $this->keptAtTheDesk($name)->whereIn('order_id', $orders)->distinct()->pluck('order_id')->all() : [];
    }

    /** @return Builder<ProviderFulfillment> the parcels of the accounts whose statements are taken on their own page */
    private function keptAtTheDesk(string $company): Builder
    {
        $accounts = $this->accountsWithStatements($company);
        $parcels = ProviderFulfillment::query()->whereNotNull('order_id');

        return $accounts === [] ? $parcels->whereRaw('1 = 0') : $parcels->where(static function (Builder $any) use ($accounts, $company): void {
            foreach ($accounts as $account) {
                $any->orWhereIn('id', CarrierDesks::parcelsOf($company, $account)->select('id'));
            }
        });
    }

    /** @return list<string> */
    private function accountsWithStatements(string $company): array
    {
        return CarrierDesks::isReady() && CarrierParcelSchema::ready() ? CarrierDesk::query()->where('provider', $company)->where(StatementsOfACarrier::SWITCH, true)->pluck('account_key')->all() : [];
    }

    /** @return array<string, array{owed: Money, missing: int, short: int}> by currency, what the courier has still to pay over */
    public function owedBy(string $courier): array
    {
        $sums = [];
        $this->open($courier)->chunkById(self::AT_A_TIME, function (Collection $orders) use ($courier, &$sums): void {
            foreach ($this->of(orders: $orders, courier: $courier) as $cash) {
                if (!$cash->left()->isPositive()) {
                    continue;
                }

                $sums[$cash->currency] ??= ['owed' => Money::zero(), 'missing' => 0, 'short' => 0];
                $sums[$cash->currency]['owed'] = $sums[$cash->currency]['owed']->plus($cash->left());
                $sums[$cash->currency][$cash->received->isZero() ? 'missing' : 'short']++;
            }
        }, 'orders.id', 'id');
        ksort($sums);

        return $sums;
    }

    /**
     * @param Collection<int, Order> $orders
     * @return array<int, CashOfAnOrder> by the number of the order
     */
    public function of(Collection $orders, string $courier): array
    {
        [$isConnected, $name] = self::partsOf($courier);
        $orders->loadMissing(['latestEditHistory'] + ($isConnected ? ['providerFulfillments' => static fn (HasMany $parcels): HasMany => $parcels->where('provider', $name)] : []));
        $received = DB::table('courier_cash_lines')->where('courier', $courier)->where('is_in_force', true)->whereIn('order_id', $orders->modelKeys())
            ->groupBy('order_id', 'currency')->selectRaw('order_id, currency, SUM(collected) as collected')->get()->groupBy('order_id');

        $cash = [];
        foreach ($orders as $order) {
            [$currency, $taken, $hasArrived, $tracking] = $isConnected ? $this->ofItsParcels($order) : $this->ofItself($order);
            $cash[$order->id] = new CashOfAnOrder(
                order: $order,
                currency: $currency,
                taken: $taken,
                received: Money::sum(($received[$order->id] ?? collect())->where('currency', $currency)->pluck('collected')),
                hasArrived: $hasArrived,
                tracking: $tracking,
            );
        }

        return $cash;
    }

    /** @return array{string, Money, bool, ?string} */
    private function ofItsParcels(Order $order): array
    {
        $arrived = $order->providerFulfillments->filter(static fn (ProviderFulfillment $parcel): bool => $parcel->status === FulfillmentStatus::Delivered);
        $parcels = $arrived->isEmpty() ? $order->providerFulfillments : $arrived;

        return [
            CurrencyCode::canonical($parcels->last()?->currency) ?? CurrencyCode::provider(),
            Money::sum($arrived->map(static fn (ProviderFulfillment $parcel): string => (string) $parcel->getRawOriginal('cod_amount'))),
            $arrived->isNotEmpty(),
            $parcels->last()?->tracking_number ?? $parcels->last()?->provider_reference,
        ];
    }

    /** @return array{string, Money, bool, ?string} */
    private function ofItself(Order $order): array
    {
        return [
            CurrencyCode::canonical(orderCurrencyCode(order: $order)) ?? CurrencyCode::provider(),
            Money::of((float) orderAmount(order: $order, amount: WhatTheCourierCollects::amountTaken($order))),
            $order->order_status === 'delivered',
            $order->third_party_delivery_tracking_id,
        ];
    }

    /** @return Builder<Order> */
    private function handedToANamedCourier(): Builder
    {
        return Order::query()->where('delivery_type', 'third_party_delivery')->whereNotNull('delivery_service_name')->where('delivery_service_name', '<>', '')
            ->where(static fn (Builder $either): Builder => $either->whereNull('shipping_responsibility')->orWhere('shipping_responsibility', '<>', 'sellerwise_shipping'))
            ->whereDoesntHave('providerFulfillments', static fn (Builder $parcel): Builder => $parcel->where('payment_mode', PaymentMode::CashOnDelivery->value));
    }

    private static function withItsCash(Builder $parcel): Builder
    {
        return $parcel->where('payment_mode', PaymentMode::CashOnDelivery->value)->where('status', FulfillmentStatus::Delivered->value)->where('cod_amount', '>', 0);
    }

    /** @return array{bool, string} */
    private static function partsOf(string $courier): array
    {
        $isConnected = str_starts_with($courier, self::CONNECTED);

        return [$isConnected, substr($courier, strlen($isConnected ? self::CONNECTED : self::NAMED))];
    }
}
