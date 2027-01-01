<?php

namespace App\Services\Odoo\Documents\Entries;

use App\Services\Odoo\Data\LocalRef;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Wallet\WalletRowMoney;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The amounts of the shop that move between accounts, each read from the one row that recorded it. */
class EntriesOfTheShop
{
    /** Rows of `delivery_man_transactions`. */
    public const RIDER_CASH = 'rider_cash';

    public const RIDER_CHARGE = 'rider_charge';

    /** A row of `withdraw_requests`. */
    public const RIDER_PAYOUT = 'rider_payout';

    /** Rows of `wallet_transactions`. */
    public const GIFT = 'wallet_gift';

    public const POINTS_TURNED = 'points_turned';

    /** Rows of `loyalty_point_transactions`. Their amount is a count, until the scope says what a point is worth. */
    public const POINTS = 'points';

    public const POINTS_TAKEN_BACK = 'points_taken_back';

    public const COUNTS = [self::POINTS, self::POINTS_TAKEN_BACK];

    /** The word of the book of riders for each. */
    public const IN_THE_BOOK_OF_RIDERS = [self::RIDER_CASH => 'cash_in_hand', self::RIDER_CHARGE => 'deliveryman_charge'];

    public const IN_THE_BOOK_OF_POINTS = [self::POINTS => 'order_place', self::POINTS_TAKEN_BACK => 'refund_order'];

    private const PAID_OUT = 1;

    public function __construct(private readonly StorefrontCurrency $currencies, private readonly MarketOfACurrency $markets)
    {
    }

    /** Null where there is no such row, or it is not an amount of the company. */
    public function of(LocalRef $of): ?ShopEntry
    {
        $entry = match ($of->type) {
            self::RIDER_CASH, self::RIDER_CHARGE => $this->ofARider(of: $of),
            self::RIDER_PAYOUT => $this->paidToARider(of: $of),
            self::GIFT => $this->gift(of: $of),
            self::POINTS_TURNED => $this->pointsTurned(of: $of),
            self::POINTS, self::POINTS_TAKEN_BACK => $this->points(of: $of),
            default => null,
        };

        return $entry?->amount->isPositive() === true ? $entry : null;
    }

    /** What a seller collects from its own rider stays with the seller, and its rider is paid by it. */
    private function ofARider(LocalRef $of): ?ShopEntry
    {
        $row = DB::table('delivery_man_transactions')->join('delivery_men', 'delivery_men.id', '=', 'delivery_man_transactions.delivery_man_id')
            ->where('delivery_man_transactions.id', $of->id)->where('transaction_type', self::IN_THE_BOOK_OF_RIDERS[$of->type])
            ->first(['delivery_man_transactions.*', 'delivery_men.seller_id']);
        $isOfTheCompany = $of->type === self::RIDER_CASH ? $row?->user_type === 'admin' : (int) $row?->seller_id === 0;

        return $row !== null && $isOfTheCompany ? $this->riderEntry(of: $of, amount: $row->credit, currency: $row->currency_code ?? null, moment: $row->created_at, rider: $row->delivery_man_id) : null;
    }

    private function paidToARider(LocalRef $of): ?ShopEntry
    {
        $row = DB::table('withdraw_requests')->join('delivery_men', 'delivery_men.id', '=', 'withdraw_requests.delivery_man_id')
            ->where('withdraw_requests.id', $of->id)->where('approved', self::PAID_OUT)->first(['withdraw_requests.*', 'delivery_men.seller_id as shop_of_the_rider']);

        return $row !== null && (int) $row->shop_of_the_rider === 0
            ? $this->riderEntry(of: $of, amount: $row->amount, currency: $row->currency_code ?? null, moment: $row->updated_at, rider: $row->delivery_man_id)
            : null;
    }

    private function riderEntry(LocalRef $of, mixed $amount, ?string $currency, string $moment, int|string $rider): ShopEntry
    {
        $currency = filled($currency) ? $currency : $this->moneyOfTheShop();

        return new ShopEntry(
            of: $of, amount: $this->inCoins(amount: $amount, currency: $currency), currency: $currency, country: $this->markets->of($currency), legalEntityId: null, namesItsCompany: false, moment: $moment, text: "rider #{$rider}",
        );
    }

    /** The bonus on a top-up, or the reward for a referral. A credit by hand that is neither says not what it was for, and is none. */
    private function gift(LocalRef $of): ?ShopEntry
    {
        $row = DB::table('wallet_transactions')->where('id', $of->id)->first();
        if ($row === null) {
            return null;
        }
        $isAReward = Schema::hasTable('referral_reward_grants') && DB::table('referral_reward_grants')->where('wallet_transaction_id', $row->id)->exists();

        return $this->inTheWallet(of: $of, row: $row, amount: Money::of($row->admin_bonus ?? 0)->plus($isAReward ? (string) ($row->credit ?? 0) : 0));
    }

    private function pointsTurned(LocalRef $of): ?ShopEntry
    {
        $row = DB::table('wallet_transactions')->where(['id' => $of->id, 'transaction_type' => 'loyalty_point'])->first();

        return $row === null ? null : $this->inTheWallet(of: $of, row: $row, amount: Money::of($row->credit ?? 0));
    }

    private function inTheWallet(LocalRef $of, object $row, Money $amount): ShopEntry
    {
        $currency = WalletRowMoney::ofTheBalance($row)['currency_code'] ?? $this->moneyOfTheShop();

        return new ShopEntry(
            of: $of,
            amount: $this->inCoins(amount: (string) $amount, currency: $currency),
            currency: $currency,
            country: ($row->storefront_country ?? '') ?: null,
            legalEntityId: ((int) ($row->legal_entity_id ?? 0)) ?: null,
            namesItsCompany: true,
            moment: (string) $row->created_at,
            text: "wallet #{$row->id}",
        );
    }

    private function points(LocalRef $of): ?ShopEntry
    {
        $row = DB::table('loyalty_point_transactions')->where(['id' => $of->id, 'transaction_type' => self::IN_THE_BOOK_OF_POINTS[$of->type]])->first();
        $country = ($row->storefront_country ?? '') ?: null;

        return $row === null ? null : new ShopEntry(
            of: $of,
            amount: Money::of($row->credit ?? 0)->minus((string) ($row->debit ?? 0))->abs(),
            currency: $country === null ? null : $this->currencies->currencyOfSales($country)?->code,
            country: $country,
            legalEntityId: ((int) ($row->legal_entity_id ?? 0)) ?: null,
            namesItsCompany: true,
            moment: (string) $row->created_at,
            text: "points #{$row->id}",
        );
    }

    /** Null in a store that converts: its own money is a unit of rates there, and no currency anybody holds. */
    private function moneyOfTheShop(): ?string
    {
        return getWebConfig(name: 'currency_model') === MULTI_CURRENCY ? null : $this->currencies->platformCurrencyCode();
    }

    private function inCoins(mixed $amount, ?string $currency): Money
    {
        $amount = Money::of((string) $amount);

        return $currency === null ? $amount : $amount->round($this->currencies->decimalsKeptIn($currency));
    }
}
