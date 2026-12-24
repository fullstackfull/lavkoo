<?php

namespace App\Services\Storefront;

use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\PaymentBelongsToOrder;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * D1-10, criteria 2 and 4, prepared and not adopted: what a refund gives back when it is worked out from what the customer actually paid, in the currency they paid in, and
 * not by converting the order's stored amount again at the rate of the day of the refund. The stored amount only says which share of the order is given back; the money is
 * that share of the original payment.
 *
 * The original payment is, in this order: the gateway record of the order (`payment_requests`, found by the transaction reference the order keeps, paid, and the only one
 * with that reference), whose amount and currency are what the gateway took; else the order's own record of what it was sold in (its currency and the rate that turns a
 * stored amount into it); else nothing, and the answer is null: an order that recorded neither is not guessed at, and the conversion the platform makes today stays what
 * decides. A payment that covered several orders of one cart is shared among them by their stored amounts.
 *
 * Refunds of one order add up to exactly its share of the payment: each refund is the difference of two roundings of the cumulative share, in the decimals of the currency, so
 * no minor unit is lost or made up whatever the number of refunds, and a refund that would take more than the order's amount is capped at it.
 *
 * A share is only a share while the stored amounts still describe what the payment covered. The order is joined to its payment by one mutable text column and the denominator
 * is summed on the day of the refund, so three states refuse the GATEWAY RECORD rather than take a figure from it: the payment's own stamp names a market or a company that is
 * not the order's (App\Services\Payments\PaymentBelongsToOrder); an order under the reference has been edited since it was paid for (`edited_status`), which moves the amounts
 * the share is taken of and leaves a second payment for the difference that this reference does not name; or the orders under the reference are not one cart (more than one
 * selling company, market or order group among them), or do not add up to at least the order being refunded. Each of those once gave back money that was never paid, or kept
 * back money that was.
 *
 * Refusing the gateway record is not the same as answering null, and measuring that is what round 25-Z was for: the order's OWN record is the second source, so an order that
 * records its currency and its rate — which is every order a storefront places — is still answered, on the ORDER_RECORD basis, at the rate it was sold at and not at the rate
 * of the day. Null is what an order gets that recorded neither. Every refusal is named rather than collapsed, through `refusalFor()`, because the one reader of a null told
 * its reader that no payment was recorded at all, which is false of all three of those states: the paid record is sitting under the order's own reference.
 *
 * Nothing is written and nothing is paid here. Which of the two figures a refund SHOULD give back, and the policy around it (the original amount, or the amount at today's
 * rate; credit notes; the merchant account it returns to) is the owner's and the finance review's to adopt.
 */
#[Singleton]
final class RefundFromOriginalPayment
{
    public const GATEWAY_RECORD = 'gateway_record';

    public const ORDER_RECORD = 'order_record';

    /**
     * Why no original payment could be worked out, for the one reader that has to tell somebody.
     *
     * Each is the sentence of one `return null` in this class, and there is exactly one of each: a reader that re-derived them would be a second copy of
     * the rules, which is how the two halves of one question come to disagree. They are read through `refusalFor()` and never decide anything.
     */
    public const NO_ORDER_AMOUNT = 'the order records no amount for a refund to be a share of';

    public const NO_REFERENCE = 'the order carries no payment reference';

    public const NO_GATEWAY_LEDGER = 'this database has no gateway payment ledger to look the reference up in';

    public const NO_PAID_PAYMENT = 'no paid payment carries the order\'s reference';

    public const TWO_PAID_PAYMENTS = 'two paid payments carry the order\'s reference, and nothing records which of them paid for it';

    public const ANOTHER_MARKETS_PAYMENT = 'the payment under that reference was started for another market';

    public const NO_MONEY_ON_THE_PAYMENT = 'the paid payment under that reference records no amount or no currency';

    public const AN_ORDER_WAS_EDITED = 'an order carrying that reference has been edited since it was paid for';

    public const MORE_THAN_ONE_COMPANY = 'the orders carrying that reference belong to more than one selling company';

    public const MORE_THAN_ONE_MARKET = 'the orders carrying that reference were sold from more than one market';

    public const MORE_THAN_ONE_CART = 'the orders carrying that reference belong to more than one cart';

    public const NO_ORDERS_UNDER_THE_REFERENCE = 'nothing answers for the orders carrying that reference';

    public const A_CART_SMALLER_THAN_THE_ORDER = 'the orders carrying that reference add up to less than this order';

    public const NO_CURRENCY_OF_ITS_OWN = 'the order records no currency and rate of its own either';

    /** The sentence for each signal App\Services\Payments\PaymentBelongsToOrder judges a cart by. */
    private const NOT_ONE_CART = [
        'edited' => self::AN_ORDER_WAS_EDITED,
        'companies' => self::MORE_THAN_ONE_COMPANY,
        'markets' => self::MORE_THAN_ONE_MARKET,
        'carts' => self::MORE_THAN_ONE_CART,
    ];

    private ?bool $paymentsHaveTheStamp = null;

    public function __construct(
        private readonly StorefrontCurrency $currency,
        private readonly PaymentBelongsToOrder $belongsToOrder,
    ) {
    }

    /**
     * @param object|array<string, mixed> $order the order, with its amount, its transaction reference and, when it has them, its currency and rate
     * @param string|int|float $refundAmount the amount of this refund, in the amounts the order is stored in
     * @param string|int|float $alreadyRefunded what the earlier refunds of the same order gave back, in the same amounts
     *
     * @return array{currency: string, amount: string, paid: string, basis: string, transaction: ?string, capped: bool}|null null when the order has no original payment to work from
     *
     * @throws InvalidArgumentException when an amount is not a plain number that is not negative
     */
    public function of(object|array $order, string|int|float $refundAmount, string|int|float $alreadyRefunded = 0): ?array
    {
        $refund = $this->amountOf(amount: $refundAmount, name: 'refund');
        $before = $this->amountOf(amount: $alreadyRefunded, name: 'already refunded');
        $original = $this->paymentOf(order: $order);

        if ($original === null) {
            return null;
        }

        $orderAmount = $original['covered'];
        $decimals = $this->currency->decimalsOf($original['currency']);
        $upToBefore = $before->min($orderAmount);
        $upToNow = $before->plus($refund)->min($orderAmount);

        return [
            'currency' => $original['currency'],
            'amount' => $this->portion(paid: $original['paid'], part: $upToNow, whole: $original['whole'], decimals: $decimals)
                ->minus($this->portion(paid: $original['paid'], part: $upToBefore, whole: $original['whole'], decimals: $decimals))
                ->toScale($decimals),
            'paid' => $original['paid']->toScale($decimals),
            'basis' => $original['basis'],
            'transaction' => $original['transaction'],
            'capped' => $before->plus($refund)->compareTo($orderAmount) > 0,
        ];
    }

    /**
     * The payment a refund of this order is a share of, and what it covered, as the order and its gateway record say today. Null when neither does.
     *
     * @param object|array<string, mixed> $order
     *
     * @return array{currency: string, paid: Money, whole: Money, covered: Money, basis: string, transaction: ?string}|null
     */
    public function paymentOf(object|array $order): ?array
    {
        $orderAmount = Money::ofNullable($this->plainOrNull(data_get($order, 'order_amount')));

        if ($orderAmount === null || !$orderAmount->isPositive()) {
            return null;
        }

        $original = $this->gatewayRecord(order: $order, orderAmount: $orderAmount)['record']
            ?? $this->orderRecord(order: $order, orderAmount: $orderAmount)['record'];

        return $original === null ? null : [...$original, 'covered' => $orderAmount];
    }

    /** Whether the database has the gateway ledger the first source reads. */
    public function readsGatewayRecords(): bool
    {
        return Schema::hasTable('payment_requests');
    }

    /**
     * Why `of()` would answer nothing for this order, or null when it would answer a figure.
     *
     * This exists because the one reader of a null -- the read-only preview -- told its reader that no payment was recorded, which is false of every
     * shape but one: an order edited since it was paid for, a reference paid twice, and a reference whose orders are not one cart all have a paid
     * gateway record sitting under the order's own reference, and each has its own remedy. It decides nothing and is read by no money path: which figure
     * a refund gives back stays the owner's question, and this only says why the second figure cannot be worked out.
     *
     * The gateway record's refusal is the one reported, because when both sources refuse the order's own is always the same sentence, and it is added to
     * the end rather than named instead.
     *
     * @param object|array<string, mixed> $order the order a refund of which would be worked out
     */
    public function refusalFor(object|array $order): ?string
    {
        $orderAmount = Money::ofNullable($this->plainOrNull(data_get($order, 'order_amount')));

        if ($orderAmount === null || !$orderAmount->isPositive()) {
            return self::NO_ORDER_AMOUNT;
        }

        $gateway = $this->gatewayRecord(order: $order, orderAmount: $orderAmount);

        if ($gateway['record'] !== null || $this->orderRecord(order: $order, orderAmount: $orderAmount)['record'] !== null) {
            return null;
        }

        return $gateway['refusal'] . '; ' . self::NO_CURRENCY_OF_ITS_OWN;
    }

    /** @return array{record: array{currency: string, paid: Money, whole: Money, basis: string, transaction: ?string}|null, refusal: ?string} */
    private function gatewayRecord(object|array $order, Money $orderAmount): array
    {
        $reference = trim((string) data_get($order, 'transaction_ref', ''));

        if ($reference === '') {
            return self::refused(self::NO_REFERENCE);
        }

        if (!$this->readsGatewayRecords()) {
            return self::refused(self::NO_GATEWAY_LEDGER);
        }

        $records = DB::table('payment_requests')->where('transaction_id', $reference)->where('is_paid', 1)->limit(2)->get($this->paymentColumns());

        if ($records->count() !== 1) {
            return self::refused($records->isEmpty() ? self::NO_PAID_PAYMENT : self::TWO_PAID_PAYMENTS);
        }

        if (!$this->belongsToOrder->payment(payment: (array) $records->first(), order: $order)) {
            return self::refused(self::ANOTHER_MARKETS_PAYMENT);
        }

        $paid = Money::ofNullable($this->plainOrNull($records->first()->payment_amount));
        $currency = strtoupper(trim((string) $records->first()->currency_code));

        if ($paid === null || !$paid->isPositive() || $currency === '') {
            return self::refused(self::NO_MONEY_ON_THE_PAYMENT);
        }

        $cart = $this->cartUnder(reference: $reference, orderAmount: $orderAmount);

        if ($cart['whole'] === null) {
            return self::refused($cart['refusal']);
        }

        return [
            'record' => ['currency' => $currency, 'paid' => $paid, 'whole' => $cart['whole'], 'basis' => self::GATEWAY_RECORD, 'transaction' => $reference],
            'refusal' => null,
        ];
    }

    /** @return array{record: null, refusal: string} */
    private static function refused(string $refusal): array
    {
        return ['record' => null, 'refusal' => $refusal];
    }

    /**
     * What is read of the payment: its money, and the stamp that says which market it was started for where the table keeps one.
     *
     * The column is asked for rather than assumed. A database without it is older than the stamp, so there is no market to disagree with; and asking a
     * real server for a column it has not got is an error, where SQLite quietly answers the column's own name as a string and the test passes.
     *
     * @return list<string>
     */
    private function paymentColumns(): array
    {
        $columns = ['payment_amount', 'currency_code'];

        if ($this->paymentsHaveTheStamp ??= Schema::hasColumn('payment_requests', 'additional_data')) {
            $columns[] = 'additional_data';
        }

        return $columns;
    }

    /**
     * The stored amounts the payment covered: the orders of the one cart that carries the reference, summed as they stand now.
     *
     * No whole when they are not one cart that still describes the payment (App\Services\Payments\PaymentBelongsToOrder), or when the total is smaller than the order
     * being refunded — which would hand that order a share of a payment larger than the whole it is a part of. Which of the two, and which of the four signals a cart
     * is judged by, is carried out as the refusal rather than collapsed into one null: the four have four different remedies.
     *
     * @return array{whole: ?Money, refusal: ?string}
     */
    private function cartUnder(string $reference, Money $orderAmount): array
    {
        $cart = $this->belongsToOrder->cartUnder(reference: $reference);
        $whole = $cart === null ? null : Money::ofNullable($this->plainOrNull($cart->whole));

        if ($whole === null || !$whole->isPositive()) {
            $signal = $this->belongsToOrder->whyNotOneCartUnder(reference: $reference);

            return ['whole' => null, 'refusal' => self::NOT_ONE_CART[$signal] ?? self::NO_ORDERS_UNDER_THE_REFERENCE];
        }

        return $whole->compareTo($orderAmount) < 0
            ? ['whole' => null, 'refusal' => self::A_CART_SMALLER_THAN_THE_ORDER]
            : ['whole' => $whole, 'refusal' => null];
    }

    /** @return array{record: array{currency: string, paid: Money, whole: Money, basis: string, transaction: ?string}|null, refusal: ?string} */
    private function orderRecord(object|array $order, Money $orderAmount): array
    {
        $currency = strtoupper(trim((string) data_get($order, 'currency_code', '')));
        $rate = Money::ofNullable($this->plainOrNull(data_get($order, 'currency_rate')));

        if ($currency === '' || $rate === null || !$rate->isPositive()) {
            return self::refused(self::NO_CURRENCY_OF_ITS_OWN);
        }

        return [
            'record' => ['currency' => $currency, 'paid' => $orderAmount->times($rate), 'whole' => $orderAmount, 'basis' => self::ORDER_RECORD, 'transaction' => null],
            'refusal' => null,
        ];
    }

    /** The share of the payment that a part of the amounts it covers stands for, rounded once, in the decimals of the currency. */
    private function portion(Money $paid, Money $part, Money $whole, int $decimals): Money
    {
        return $paid->times($part)->dividedBy($whole, $decimals);
    }

    private function amountOf(string|int|float $amount, string $name): Money
    {
        $plain = $this->plainOrNull($amount);

        if ($plain === null) {
            throw new InvalidArgumentException("The {$name} amount must be a plain number that is not negative.");
        }

        return Money::of($plain);
    }

    /** The value as text when it is a plain number that is not negative, else null. */
    private function plainOrNull(mixed $value): ?string
    {
        $text = is_int($value) || is_float($value) ? number_format((float) $value, 8, '.', '') : (is_string($value) ? trim($value) : '');

        return preg_match('/^\d+(\.\d+)?$/', $text) === 1 ? $text : null;
    }
}
