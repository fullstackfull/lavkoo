<?php

namespace App\Services;

use App\Models\DeliveryMan;
use App\Models\DeliveryManTransaction;
use App\Models\DeliverymanBalance;
use App\Models\DeliverymanWallet;
use App\Services\Money\MoneyOfABalance;
use App\Services\Money\TheStoresExchangeRate;
use App\Services\Storefront\StorefrontCurrency;
use App\Traits\PreciseNumber;
use App\Utils\Convert;
use Closure;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Which row holds a rider's money of one currency, and what a rider holds in each (i:140).
 *
 * The row every rider has, `deliveryman_wallets`, is the platform's own money: that is what every balance already on it is, and nothing rewrites it. Money of
 * any other currency has a row of `deliveryman_balances` for that currency. The columns have the same names, so one rule moves either, and no figure is ever
 * the sum of two.
 *
 * A currency is written here as null for the platform's own money and as its code for any other. Everything answers null while
 * `gcc.couriers.cash_is_kept_per_currency` is off, or before its migration has run, without asking the database anything.
 */
#[Scoped]
class DeliveryManBalanceService
{
    use PreciseNumber;

    private const FIGURES = ['current_balance', 'cash_in_hand', 'pending_withdraw', 'total_withdraw'];

    private ?bool $hasSomewhereToKeepIt = null;

    public function __construct(private readonly StorefrontCurrency $storefrontCurrency)
    {
    }

    public function isKeptPerCurrency(): bool
    {
        return config('gcc.couriers.cash_is_kept_per_currency') === true && $this->hasSomewhereToKeepIt();
    }

    /** What an order's amounts are in, as the order records it. A rate other than one says nothing that is honoured, as on every document of an order. */
    public function currencyOfOrder(object|array|null $order): ?string
    {
        return $this->isKeptPerCurrency() && $this->recordsItsCurrency(order: $order)
            ? $this->otherThanThePlatforms(currencyCode: data_get($order, 'currency_code'))
            : null;
    }

    /** The code itself where it names money other than the platform's own, or null where it names that or nothing. */
    public function otherThanThePlatforms(mixed $currencyCode): ?string
    {
        $code = is_string($currencyCode) ? strtoupper(trim($currencyCode)) : '';

        return $code === '' || $code === $this->platformCurrencyCode() ? null : $code;
    }

    /**
     * What a row of the ledger or a withdrawal request records of its currency: nothing while money is not kept apart. Where the store converts, its own
     * money is counted in a unit of rates, which has no code to record.
     *
     * @return array{currency_code?: string|null}
     */
    public function recordedAs(?string $currencyCode): array
    {
        if ($currencyCode === null && !$this->isKeptPerCurrency()) {
            return [];
        }

        return ['currency_code' => $currencyCode ?? ($this->storeConverts() ? null : $this->platformCurrencyCode())];
    }

    /**
     * An amount of an order, in the unit of the balance it is added to. Another currency's is that amount to its smallest coin, the least a person can hand
     * over.
     *
     * A store that converts counts its own money in a unit of rates. An order that records the store's OWN currency is counted in that currency, so its
     * amounts are brought to the unit the wallet is in, by the rate every screen shows the wallet at.
     */
    public function asItIsKept(string $amount, object|array|null $order): string
    {
        if (!$this->isKeptPerCurrency()) {
            return $amount;
        }

        $currencyCode = $this->currencyOfOrder(order: $order);

        if ($currencyCode !== null) {
            return $this->toTheCoin(amount: $amount, currencyCode: $currencyCode);
        }

        return $this->namesTheStoresOwnCurrency(order: $order) && $this->storeConverts() && TheStoresExchangeRate::isUsable()
            ? self::normalize($this->inTheStoresOwnMoney(static fn (): float => (float) Convert::toStoredUnits(amount: $amount)))
            : $amount;
    }

    private function toTheCoin(mixed $amount, string $currencyCode): string
    {
        return self::round($amount, $this->storefrontCurrency->decimalsKeptIn($currencyCode));
    }

    /** An amount a person typed in another currency, or null where it is no number or that currency has no coin small enough for it. */
    public function amountInCoins(mixed $amount, string $currencyCode): ?string
    {
        if (!is_numeric($amount) || (float) $amount <= 0) {
            return null;
        }

        $inCoins = $this->toTheCoin(amount: (float) $amount, currencyCode: $currencyCode);

        return abs((float) $amount - (float) $inCoins) < 1.0e-9 ? $inCoins : null;
    }

    /**
     * Outside a transaction and before the lock, so that two first deliveries at once meet on one row. A rider paid in another currency still gets the wallet
     * every rider has: the apps already installed read their figures from it, and it says zero rather than nothing.
     */
    public function open(int|string $deliveryManId, ?string $currencyCode): void
    {
        $empty = array_fill_keys(self::FIGURES, 0);
        DeliverymanWallet::query()->firstOrCreate(['delivery_man_id' => $deliveryManId], $empty);

        if ($currencyCode !== null) {
            DeliverymanBalance::query()->firstOrCreate(['delivery_man_id' => $deliveryManId, 'currency_code' => $currencyCode], $empty);
        }
    }

    /**
     * The one row a movement is made on, for the caller to read under its lock. It is found whether or not the setting is on: money already recorded in a
     * currency is still that currency's when it is settled.
     */
    public function rowOf(int|string $deliveryManId, ?string $currencyCode): Builder
    {
        return $currencyCode === null
            ? DeliverymanWallet::query()->where('delivery_man_id', $deliveryManId)
            : DeliverymanBalance::query()->where('delivery_man_id', $deliveryManId)->where('currency_code', $currencyCode);
    }

    /** Whether the rider has any of this figure in a currency other than the platform's own. */
    public function holdsOtherMoney(int|string $deliveryManId, string $figure = 'cash_in_hand'): bool
    {
        return $this->isKeptPerCurrency()
            && DeliverymanBalance::query()->where('delivery_man_id', $deliveryManId)->get()
                ->contains(fn (DeliverymanBalance $balance): bool => self::compare($this->figureOf(row: $balance, figure: $figure), '0') > 0);
    }

    /** Riders of one shop who still hold cash or earnings in a currency other than the platform's own, which no figure of their wallet shows. */
    public function countOfRidersNotClearInAnotherCurrency(int|string $sellerId): int
    {
        return !$this->isKeptPerCurrency() ? 0 : DeliverymanBalance::query()
            ->whereIn('delivery_man_id', DeliveryMan::query()->where('seller_id', $sellerId)->select('id'))
            ->where(static fn (Builder $balance): Builder => $balance->where('current_balance', '!=', 0)->orWhere('cash_in_hand', '!=', 0))
            ->distinct()
            ->count('delivery_man_id');
    }

    /**
     * What the rider has in each currency, the platform's own first, and never a sum of two: null while money is not kept apart. A currency with nothing on it
     * is left out while there is another to show.
     *
     * @param list<string>|null $only the codes a reader may see, or null for all of them
     *
     * @return Collection<int, array<string, mixed>>|null
     */
    public function accountOf(int|string|null $deliveryManId, ?array $only = null): ?Collection
    {
        if (!$this->isKeptPerCurrency()) {
            return null;
        }

        return $this->accountFrom(
            wallet: DeliverymanWallet::query()->where('delivery_man_id', $deliveryManId)->first(),
            others: DeliverymanBalance::query()->where('delivery_man_id', $deliveryManId)->orderBy('currency_code')->get(),
            only: $only,
        );
    }

    /**
     * {@see accountOf()} for the riders of a list, whose wallets are loaded and whose other balances are asked for once.
     *
     * @param Collection<int, DeliveryMan> $riders
     *
     * @return Collection<int, Collection<int, array<string, mixed>>|null> by rider
     */
    public function accountOfEach(Collection $riders): Collection
    {
        $riders->loadMissing('wallet');
        $isKeptApart = $this->isKeptPerCurrency();
        $others = $isKeptApart
            ? DeliverymanBalance::query()->whereIn('delivery_man_id', $riders->pluck('id'))->orderBy('currency_code')->get()->groupBy('delivery_man_id')
            : collect();

        return $riders->mapWithKeys(fn (DeliveryMan $rider): array => [
            $rider['id'] => $isKeptApart ? $this->accountFrom(wallet: $rider->wallet, others: $others->get($rider['id'], collect()), only: null) : null,
        ]);
    }

    /**
     * @param Collection<int, DeliverymanBalance> $others
     * @param list<string>|null $only
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function accountFrom(?DeliverymanWallet $wallet, Collection $others, ?array $only): Collection
    {
        $lines = $this->inTheStoresOwnMoney(fn (): Collection => collect([$this->lineOf(row: $wallet, currencyCode: null)])
            ->concat($others->map(fn (DeliverymanBalance $balance): array => $this->lineOf(row: $balance, currencyCode: $balance->currency_code))))
            ->filter(static fn (array $line): bool => $only === null || in_array($line['currency_code'], $only, true));
        $held = $lines->filter(static fn (array $line): bool => collect(self::FIGURES)->contains(static fn (string $figure): bool => $line[$figure] !== 0.0));

        return ($held->isEmpty() ? $lines->take(1) : $held)->values();
    }

    /**
     * What an answer to an app gains: the list, beside every field it already had, and nothing at all while money is not kept apart. The old fields are the
     * platform's own money and never a sum. Each amount of the list is in the currency its line names: an app is told no unit of rates and applies no rate.
     *
     * @return array{balances_by_currency?: list<array<string, mixed>>}
     */
    public function forAnApp(int|string|null $deliveryManId, ?array $only = null): array
    {
        $account = $this->accountOf(deliveryManId: $deliveryManId, only: $only);

        return $account === null ? [] : ['balances_by_currency' => $account->map(fn (array $line): array => $this->inTheCurrencyItNames([
            ...$line,
            'total_deposit' => (float) $this->depositedBy(
                deliveryManId: $deliveryManId,
                currencyCode: $line['is_platform_money'] ? null : $line['currency_code'],
            ),
        ]))->all()];
    }

    /**
     * @param array<string, mixed> $line
     * @return array<string, mixed>
     */
    private function inTheCurrencyItNames(array $line): array
    {
        if (!$line['is_platform_money'] || !$this->storeConverts()) {
            return $line;
        }

        return $this->inTheStoresOwnMoney(static fn (): array => array_map(
            static fn (mixed $figure): mixed => is_float($figure) ? usdToDefaultCurrency(amount: $figure) : $figure,
            $line,
        ));
    }

    /** What the rider has handed over in one currency. While money is not kept apart every hand-over is of the platform's own, and all of them are counted. */
    public function depositedBy(int|string|null $deliveryManId, ?string $currencyCode = null): mixed
    {
        return DeliveryManTransaction::where(['delivery_man_id' => $deliveryManId, 'transaction_type' => 'cash_in_hand'])
            ->when($this->isKeptPerCurrency(), fn (Builder $rows): Builder => $currencyCode === null
                ? $rows->where(fn (Builder $own): Builder => $own->whereNull('currency_code')->orWhere('currency_code', $this->platformCurrencyCode()))
                : $rows->where('currency_code', $currencyCode))
            ->sum('credit');
    }

    /** @return array<string, mixed> */
    private function lineOf(DeliverymanWallet|DeliverymanBalance|null $row, ?string $currencyCode): array
    {
        $code = $currencyCode ?? $this->platformCurrencyCode();

        return [
            'currency_code' => $code,
            'currency_symbol' => (new MoneyOfABalance([(string) $currencyCode]))->sign(),
            'decimals' => $this->storefrontCurrency->decimalsKeptIn($code),
            'is_platform_money' => $currencyCode === null,
            ...collect(self::FIGURES)->mapWithKeys(static fn (string $figure): array => [$figure => (float) ($row?->{$figure} ?? 0)])->all(),
            'withdrawable_balance' => (float) $this->figureOf(row: $row, figure: 'withdrawable_balance'),
            'total_earn' => (float) self::add($row?->current_balance ?? 0, $row?->total_withdraw ?? 0),
        ];
    }

    private function figureOf(DeliverymanWallet|DeliverymanBalance|null $row, string $figure): string
    {
        return $figure === 'withdrawable_balance' ? app(DeliveryManWithdrawService::class)->withdrawableOf($row) : (string) $row?->{$figure};
    }

    /** Asked of the schema once in a request, and only with the setting on. */
    private function hasSomewhereToKeepIt(): bool
    {
        return $this->hasSomewhereToKeepIt ??= (
            Schema::hasTable((new DeliverymanBalance())->getTable())
            && Schema::hasColumn((new DeliveryManTransaction())->getTable(), 'currency_code')
            && Schema::hasColumn('withdraw_requests', 'currency_code')
        );
    }

    private function platformCurrencyCode(): string
    {
        return strtoupper(trim((string) $this->storefrontCurrency->platformCurrencyCode()));
    }

    private function storeConverts(): bool
    {
        return $this->inTheStoresOwnMoney(static fn (): bool => getWebConfig('currency_model') === MULTI_CURRENCY);
    }

    /** Whatever market the request is served from: a rider's own-money balance is the platform's in all of them. */
    private function inTheStoresOwnMoney(Closure $callback): mixed
    {
        return $this->storefrontCurrency->withinOrder(order: [], callback: $callback);
    }

    private function recordsItsCurrency(object|array|null $order): bool
    {
        return filled(data_get($order, 'currency_code')) && (float) data_get($order, 'currency_rate') === 1.0;
    }

    private function namesTheStoresOwnCurrency(object|array|null $order): bool
    {
        return $this->recordsItsCurrency(order: $order) && $this->currencyOfOrder(order: $order) === null;
    }
}
