<?php

namespace App\Services\Orders;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Platform\Policy;
use App\Services\Storefront\HomeCountry;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What a person should know of an order before its parcel is sent, each mark with the figure it rests on. As shipped no mark is asked for.
 *
 * Nothing is worked out twice or kept: a mark is read from the orders themselves when the page is opened, and looks back no further than the owner said. It holds
 * no order and refuses none. Whoever reads it calls the customer or asks to be paid first, and what they decided is a line of the audit log.
 */
final class MarksOfAnOrder
{
    public const REFUSED_PARCELS = 'refused_parcels';

    public const ACCOUNTS_ON_A_PHONE = 'accounts_on_a_phone';

    public const LARGE_FIRST_ORDER = 'large_first_order';

    public const SELLER_IS_THE_BUYER = 'seller_is_the_buyer';

    public const CONFIRMED_BY_PHONE = 'confirmed_by_phone';

    public const PAYS_FIRST = 'pays_first';

    public const DECISIONS = [self::CONFIRMED_BY_PHONE, self::PAYS_FIRST];

    private const ACTION = 'order.marks_answered';

    /** While the parcel is still in the house. */
    private const NOT_SENT_YET = ['pending', 'confirmed', 'processing'];

    /** The parcel went out and came back without having been paid. */
    private const NOT_TAKEN = ['failed', 'returned'];

    /** A phone is the same phone however its country is written before it. */
    private const DIGITS_THAT_TELL_A_PHONE = 8;

    public function __construct(private readonly Policy $policy, private readonly AuditLogger $audit)
    {
    }

    /** @return array<string, int|float|string> the marks of this order, each with its figure */
    public function of(Order $order): array
    {
        if (!in_array($order->order_status, self::NOT_SENT_YET, true) || $order->order_type === 'POS') {
            return [];
        }

        $isPaidInCash = $order->payment_method === 'cash_on_delivery';

        return array_filter([
            self::REFUSED_PARCELS => $isPaidInCash ? $this->from('mark_refused_parcels_of_a_phone', fn (): int => $this->parcelsNotTaken($order)) : null,
            self::ACCOUNTS_ON_A_PHONE => $isPaidInCash ? $this->from('mark_accounts_on_a_phone', fn (): int => $this->accountsOnThePhone($order)) : null,
            self::LARGE_FIRST_ORDER => $isPaidInCash ? $this->from('mark_first_cash_order_amount', fn (): float => $this->amountOfAFirstOrder($order)) : null,
            self::SELLER_IS_THE_BUYER => $this->policy->get('mark_a_seller_who_buys_from_their_shop') && $this->isBoughtByItsSeller($order) ? $order->seller?->shop?->name ?? '' : null,
        ], static fn (mixed $figure): bool => $figure !== null);
    }

    public function decide(Order $order, string $decision): void
    {
        $this->audit->record(action: self::ACTION, subject: $order, after: ['decision' => $decision, 'marks' => array_keys($this->of($order))]);
    }

    public function decisionOn(Order $order): ?AuditLog
    {
        return AuditLog::query()->where(['action' => self::ACTION, 'subject_id' => (string) $order->id])->latest('id')->first();
    }

    /** The figure when it reaches what the owner wrote. A rule of zero is off, and is not worked out. */
    private function from(string $rule, Closure $figure): int|float|null
    {
        $line = $this->policy->get($rule);
        $found = $line > 0 ? $figure() : 0;

        return $line > 0 && $found >= $line ? $found : null;
    }

    private function parcelsNotTaken(Order $order): int
    {
        $phones = $this->phonesOf($order);

        return $phones === [] ? 0 : DB::table('orders')
            ->where('created_at', '>=', $this->since())->where('id', '!=', $order->id)
            ->where('payment_method', 'cash_on_delivery')->whereIn('order_status', self::NOT_TAKEN)
            ->where(fn (Builder $orders): Builder => $orders
                ->whereIn('shipping_address', $this->withOneOf($phones, DB::table('shipping_addresses'))->select('id'))
                ->orWhere(fn (Builder $own): Builder => $own->where('is_guest', 0)->whereIn('customer_id', $this->withOneOf($phones, DB::table('users'))->select('id'))))
            ->count();
    }

    private function accountsOnThePhone(Order $order): int
    {
        $phones = $this->phonesOf($order);
        if ($phones === []) {
            return 0;
        }

        $addressed = $this->withOneOf($phones, DB::table('shipping_addresses'))->where('is_guest', 0)->where('created_at', '>=', $this->since())->distinct()->pluck('customer_id');

        return $this->withOneOf($phones, DB::table('users'))->pluck('id')->concat($addressed)->map(intval(...))->filter()->unique()->count();
    }

    /** Nothing for a customer who took and paid an order before, or for one whose amounts are not in the money the owner wrote the line in. */
    private function amountOfAFirstOrder(Order $order): float
    {
        $isInTheShopsMoney = in_array($order->currency_code, [null, HomeCountry::currency()], true);
        $hasBought = !$order->is_guest && DB::table('orders')->where(['customer_id' => $order->customer_id, 'is_guest' => 0, 'order_status' => 'delivered'])->exists();

        return $isInTheShopsMoney && !$hasBought ? (float) orderAmount(order: $order, amount: $order->order_amount) : 0.0;
    }

    private function isBoughtByItsSeller(Order $order): bool
    {
        if ($order->seller_is !== 'seller' || $order->seller === null) {
            return false;
        }

        $customer = $order->is_guest ? null : $order->customer;
        $mails = array_filter([$customer?->email, $order->shipping_address_data->email ?? null]);
        $phonesOfTheShop = array_filter([$this->tail($order->seller->phone), $this->tail($order->seller->shop?->contact)]);

        return in_array(mb_strtolower((string) $order->seller->email), array_map(mb_strtolower(...), $mails), true) || array_intersect($this->phonesOf($order), $phonesOfTheShop) !== [];
    }

    /** @return list<string> the last digits of the phones the order names */
    private function phonesOf(Order $order): array
    {
        $customer = $order->is_guest || $order->customer?->email === User::EMAIL_OF_THE_TILLS_OWN_ACCOUNT ? null : $order->customer;

        return array_values(array_unique(array_filter([$this->tail($order->shipping_address_data->phone ?? null), $this->tail($customer?->phone)])));
    }

    private function tail(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) < self::DIGITS_THAT_TELL_A_PHONE ? null : substr($digits, -self::DIGITS_THAT_TELL_A_PHONE);
    }

    /** @param list<string> $phones */
    private function withOneOf(array $phones, Builder $rows): Builder
    {
        return $rows->where(static function (Builder $any) use ($phones): void {
            foreach ($phones as $phone) {
                $any->orWhere('phone', 'like', '%' . $phone);
            }
        });
    }

    private function since(): string
    {
        return now()->subDays($this->policy->int('marks_look_back_days'))->toDateTimeString();
    }
}
