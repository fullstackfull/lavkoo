<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\StockMovement;
use App\Models\VendorLedgerEntry;
use App\Services\Customer\WalletPosting;
use App\Services\RefundStatusService;
use Carbon\CarbonImmutable;

/**
 * The sales of a market, the oldest first, each in the state it would be in today, with every row a sale leaves behind it.
 *
 * All the arithmetic is in the smallest unit of the market's money, so an order is its lines and its tax and its sending less what was taken off, to the last unit. What each
 * row looks like was taken from the books the shop itself wrote (tests/Fixtures/the-books-of-a-sale-as-shipped.json).
 */
final class MarketSales
{
    private const CASH = 'cash_on_delivery';

    private const CARD = 'paytabs';

    private const WALLET = 'pay_by_wallet';

    private const TRANSFER = 'offline_payment';

    private const LATER = 'tabby';

    /** Of every hundred checkouts, how each is paid. */
    private const PAID_BY = [self::CASH => 48, self::CARD => 27, self::WALLET => 9, self::TRANSFER => 8, self::LATER => 8];

    /** What becomes of an order that is paid when it is placed, and of one that is not. */
    private const ENDS_WHEN_PAID = ['confirmed' => 14, 'processing' => 12, 'out_for_delivery' => 12, 'delivered' => 62];

    private const ENDS_WHEN_UNPAID = ['pending' => 14, 'confirmed' => 8, 'processing' => 8, 'out_for_delivery' => 9, 'delivered' => 43, 'canceled' => 10, 'failed' => 3, 'returned' => 5];

    /** The steps an order has been through, the last of them where it is. */
    private const STEPS = [
        'pending' => ['pending'], 'confirmed' => ['pending', 'confirmed'], 'processing' => ['pending', 'confirmed', 'processing'], 'out_for_delivery' => ['pending', 'confirmed', 'processing', 'out_for_delivery'],
        'delivered' => ['pending', 'confirmed', 'processing', 'out_for_delivery', 'delivered'], 'canceled' => ['pending', 'canceled'], 'failed' => ['pending', 'confirmed', 'processing', 'out_for_delivery', 'failed'],
        'returned' => ['pending', 'confirmed', 'processing', 'out_for_delivery', 'returned'],
    ];

    /** Orders whose goods went back to the shelf. */
    private const BACK_ON_THE_SHELF = ['canceled', 'failed', 'returned'];

    private const TILL_SALES_IN_A_HUNDRED = 10;

    private const DAYS_A_SALE_CAN_COME_BACK = 14;

    /** One point for every unit of the platform's own currency an order is worth, twentieth part of it. */
    private const POINTS_SHARE = 0.05;

    private const ONE_COMES_BACK_OF = 9;

    private const ANSWERS_IN_TURN = ['refunded', 'pending', 'refunded', 'rejected', 'refunded', 'approved'];

    private const REFUND_STATES = ['pending' => 1, 'approved' => 2, 'rejected' => 3, 'refunded' => 4];

    private readonly Dice $dice;

    private int $couldComeBack = 0;

    /** @var list<int> the places of the goods that can be bought, by the seller they are of */
    private array $goodsOf = [];

    private int $vat = 0;

    private int $taxSetup = 0;

    public function __construct(private readonly MarketStage $stage, private readonly Ledgers $ledgers)
    {
        $this->dice = $stage->dice('sales');
    }

    public function sell(?int $vat, ?int $taxSetup): void
    {
        $this->vat = $vat ?? 0;
        $this->taxSetup = $taxSetup ?? 0;
        foreach ($this->stage->products as $place => $product) {
            if ($product->isOnSale) {
                $this->goodsOf[$product->seller][] = $place;
            }
        }
        $this->openTheWallets();

        for ($left = $this->stage->size->orders(); $left > 0;) {
            $elapsed = 1 - $left / $this->stage->size->orders();
            $at = $this->stage->daysAgo((int) floor($this->stage->size->days() * (1 - $elapsed)), $this->dice);
            $at = $at->greaterThan($this->stage->now) ? $this->stage->now->subMinutes($this->dice->between(5, 600)) : $at;

            $left -= $this->dice->happens(self::TILL_SALES_IN_A_HUNDRED) ? $this->atTheTill($at) : $this->checkout(at: $at, atMost: min(2, $left));
        }
    }

    /** Four of ten customers hold money here before they buy; some of it was given, some paid in. */
    private function openTheWallets(): void
    {
        foreach ($this->stage->customers as $customer) {
            if ($this->dice->happens(40)) {
                $isGiven = $this->dice->happens(60);
                $this->ledgers->wallet(customer: $customer['id'], at: $customer['since']->addHours(3), credit: $this->stage->market->priceOf($this->dice->between(20, 400)), debit: 0, type: $isGiven ? 'add_fund_by_admin' : 'add_fund', reference: $isGiven ? 'test world' : 'add_funds_to_wallet', method: $isGiven ? null : self::CARD);
            }
        }
    }

    /** One checkout: one order, or two when the basket held the goods of two shops. How many orders it made. */
    private function checkout(CarbonImmutable $at, int $atMost): int
    {
        $method = $this->dice->weighed(self::PAID_BY);
        $isGuest = $method === self::CASH && $this->dice->happens(12);
        $customer = $this->dice->oneOf($this->stage->customers);
        $shops = $this->shopsWithGoods();
        $chosen = array_unique($atMost > 1 && $this->dice->happens(12) ? [$this->dice->oneOf($shops), $this->dice->oneOf($shops)] : [$this->dice->oneOf($shops)]);
        $isPaidAtOnce = in_array($method, [self::CARD, self::WALLET, self::LATER], true);
        $group = "{$customer['id']}-" . substr($this->dice->uuid(), 0, 8) . "-{$at->timestamp}";
        $reference = match ($method) {
            self::CARD => 'TST' . strtoupper(substr(str_replace('-', '', $this->dice->uuid()), 0, 14)),
            self::LATER => $this->dice->uuid(),
            default => null,
        };
        $buyer = $isGuest ? $this->guest(customer: $customer, at: $at) : ['id' => $customer['id'], 'address' => $customer['address'], 'isGuest' => false];
        $orders = [];

        foreach ($chosen as $place => $shop) {
            $status = $this->endOf(at: $at, ends: $isPaidAtOnce ? self::ENDS_WHEN_PAID : self::ENDS_WHEN_UNPAID);
            $coupon = $place === 0 && !$isGuest ? $this->couponFor(shop: $shop, at: $at) : null;
            $orders[] = $this->order(at: $at, customer: $customer, buyer: $buyer, shop: $shop, method: $method, status: $status, isPaidAtOnce: $isPaidAtOnce, group: $group, reference: $reference, coupon: $coupon);
        }

        $this->paidTogether(orders: $orders, customer: $customer, method: $method, group: $group, reference: $reference, at: $at);

        return count($orders);
    }

    /** What an order placed at this moment has come to: a fresh one is still on its way, and an old one is over. */
    private function endOf(CarbonImmutable $at, array $ends): string
    {
        $age = $at->diffInDays($this->stage->now);
        $isStillOpen = ['pending', 'confirmed', 'processing', 'out_for_delivery'];
        $possible = match (true) {
            $age < 3 => array_diff_key($ends, array_flip(['delivered', 'failed', 'returned'])),
            $age > 21 => array_diff_key($ends, array_flip($isStillOpen)),
            default => $ends,
        };

        return $this->dice->weighed($possible);
    }

    /** @return array{id: int, address: int, isGuest: bool} */
    private function guest(array $customer, CarbonImmutable $at): array
    {
        $guest = $this->stage->rows->add('guest_users', ['ip_address' => '127.0.0.1'] + MarketStage::at($at));
        $address = $this->stage->rows->add('shipping_addresses', $this->addressRow(customer: (string) $guest, isGuest: true, of: $customer) + MarketStage::at($at));

        return ['id' => $guest, 'address' => $address, 'isGuest' => true];
    }

    /** @return array<string, mixed> */
    private function addressRow(string $customer, bool $isGuest, array $of): array
    {
        return [
            'customer_id' => $customer, 'is_guest' => (int) $isGuest, 'contact_person_name' => $of['name'], 'email' => $isGuest ? 'guest.' . $of['mail'] : $of['mail'], 'address_type' => 'home', 'address' => $of['place']['address'], 'city' => $of['place']['city'],
            'zip' => $of['place']['zip'], 'phone' => $of['phone'], 'country' => $this->stage->market->countryOfAnAddress(), 'is_billing' => 0, 'latitude' => '', 'longitude' => '',
        ];
    }

    /** @return list<int> the shops that have something left to sell: nobody orders from an empty one */
    private function shopsWithGoods(): array
    {
        return array_keys(array_filter($this->goodsOf, fn (array $goods): bool => array_sum(array_map(fn (int $place): int => $this->stage->products[$place]->stock, $goods)) > 0));
    }

    /** @return array{0: ProductOnSale, 1: ?int, 2: int}|null a product with something left on the shelf, which of its shapes, and how many of it */
    private function pick(int $shop): ?array
    {
        $left = array_values(array_filter($this->goodsOf[$shop], fn (int $place): bool => $this->stage->products[$place]->stock > 0));

        if ($left === []) {
            return null;
        }
        $product = $this->stage->products[$this->dice->oneOf($left)];
        $shapes = array_keys(array_filter($product->choices, static fn (array $choice): bool => $choice['stock'] > 0));
        $choice = $shapes === [] ? null : $this->dice->oneOf($shapes);

        return [$product, $choice, min($choice === null ? $product->stock : $product->choices[$choice]['stock'], $this->dice->oneOf([1, 1, 1, 2, 2, 3]))];
    }

    /**
     * @param array{id: int, address: int, isGuest: bool} $buyer
     * @return array{id: int, amount: int}
     */
    private function order(CarbonImmutable $at, array $customer, array $buyer, int $shop, string $method, string $status, bool $isPaidAtOnce, string $group, ?string $reference, ?array $coupon): array
    {
        $market = $this->stage->market;
        $seller = $shop < 0 ? null : $this->stage->sellers[$shop];
        $order = $this->stage->rows->idFor('orders');
        $isDelivered = $status === 'delivered';
        $isPaid = $isPaidAtOnce || $isDelivered;
        $changed = $this->momentOf(at: $at, step: count(self::STEPS[$status]) - 1);
        $asked = $isDelivered && !$buyer['isGuest'] && $changed->diffInDays($this->stage->now) > 2 ? $this->askedBack() : null;
        $coupon = $asked === null ? $coupon : null;
        $lines = $this->lines(order: $order, shop: $shop, seller: $seller, at: $at, status: $status, isPaid: $isPaid, asked: $asked);
        $goods = array_sum(array_column($lines, 'net'));
        $tax = array_sum(array_column($lines, 'tax'));
        $taken = $coupon === null ? 0 : $this->worthOf(coupon: $coupon, goods: $goods);
        $sentBy = $this->dice->oneOf(array_keys($this->stage->sendingCosts));
        $sending = $this->stage->sendingCosts[$sentBy];
        $amount = $goods + $tax + $sending - $taken;
        $commission = $seller === null ? 0 : $market->percentOf($goods - $taken, $seller['commission']);
        $address = json_encode(['id' => $buyer['address']] + $this->addressRow(customer: (string) $buyer['id'], isGuest: $buyer['isGuest'], of: $customer), JSON_UNESCAPED_UNICODE);

        $this->stage->rows->addWithoutId('orders', [
            'id' => $order, 'verification_code' => (string) $this->dice->between(100000, 999999), 'customer_id' => $buyer['id'], 'is_guest' => (int) $buyer['isGuest'], 'customer_type' => 'customer', 'seller_id' => $seller['id'] ?? 1, 'seller_is' => $seller === null ? 'admin' : 'seller',
            'payment_status' => $isPaid ? 'paid' : 'unpaid', 'order_status' => $status, 'payment_method' => $method, 'transaction_ref' => $reference, 'order_group_id' => $group, 'order_type' => 'default_type',
            'discount_amount' => $market->written($taken), 'discount_type' => $taken > 0 ? 'coupon_discount' : null, 'coupon_code' => $taken > 0 ? $coupon['code'] : '0', 'coupon_discount_bearer' => $taken > 0 && $coupon['seller'] !== null ? 'seller' : 'inhouse',
            'order_amount' => $market->written($amount), 'init_order_amount' => $market->written($amount), 'paid_amount' => 0, 'total_tax_amount' => $market->written($tax), 'tax_type' => $this->vat === 0 ? 'no_tax' : 'order_wise', 'tax_model' => 'exclude',
            'admin_commission' => $market->written($commission), 'shipping_address' => (string) $buyer['address'], 'shipping_address_data' => $address, 'billing_address' => $buyer['address'], 'billing_address_data' => $address, 'shipping_responsibility' => 'inhouse_shipping',
            'shipping_cost' => $market->written($sending), 'shipping_method_id' => $sentBy, 'shipping_type' => 'order_wise', 'is_shipping_free' => 0, 'extra_discount' => 0, 'extra_discount_type' => null, 'delivery_type' => $status === 'out_for_delivery' ? 'self_delivery' : null,
            'delivery_man_id' => $status === 'out_for_delivery' ? $this->dice->oneOf($this->stage->couriers) : null, 'checked' => (int) ($status !== 'pending'), 'storefront_country' => $market->code, 'currency_code' => $market->currency, 'currency_rate' => 1,
            'legal_entity_id' => $this->stage->company, 'entity_snapshot' => $this->stage->companyOnPaper,
        ] + MarketStage::at($at, $changed));

        $this->steps(order: $order, status: $status, at: $at, buyer: $buyer['id']);
        $this->books(order: $order, seller: $seller, customer: $buyer['id'], method: $method, status: $status, amount: $amount, goods: $goods - $taken, tax: $tax, sending: $sending, commission: $commission, coupon: $taken > 0 && $coupon['seller'] === null ? $taken : 0, at: $at, changed: $changed, isPaidAtOnce: $isPaidAtOnce);
        $this->owedToTheSeller(order: $order, seller: $seller, lines: $lines, status: $status, at: $at);
        $this->pointsOf(order: $order, lines: $lines, amount: $amount - $sending, customer: $buyer, isDelivered: $isDelivered, at: $at, delivered: $changed);

        if ($method === self::TRANSFER) {
            $this->stage->rows->add('offline_payments', ['order_id' => $order, 'payment_info' => json_encode(['method_id' => 1, 'method_name' => 'Test bank transfer', 'reference_number' => "TEST-{$order}"])] + MarketStage::at($at));
        }
        if ($taken > 0) {
            $this->stage->rows->add('coupon_redemptions', ['coupon_id' => $coupon['id'], 'coupon_code' => $coupon['code'], 'order_group_id' => $group, 'customer_id' => $buyer['id'], 'storefront_country' => $market->code, 'discount' => $market->written($taken), 'currency_code' => $market->currency] + MarketStage::at($at));
        }
        foreach ($lines as $line) {
            if ($line['asked'] !== null) {
                $this->askedToTakeBack(order: $order, seller: $seller, customer: $buyer['id'], method: $method, line: $line, at: $changed->addDay());
            }
        }

        return ['id' => $order, 'amount' => $amount];
    }

    /** @return array{state: string, isWhole: bool}|null what a customer asked to give back and what was answered, or nothing for most of them. The answers take turns, so that a small market has them all. */
    private function askedBack(): ?array
    {
        $turn = $this->couldComeBack++;

        return $turn % self::ONE_COMES_BACK_OF !== 0 ? null : ['state' => self::ANSWERS_IN_TURN[intdiv($turn, self::ONE_COMES_BACK_OF) % count(self::ANSWERS_IN_TURN)], 'isWhole' => $this->dice->happens(40)];
    }

    /**
     * @param array{state: string, isWhole: bool}|null $asked
     * @return list<array{id: int, product: int, net: int, tax: int, commission: int, asked: ?string}>
     */
    private function lines(int $order, int $shop, ?array $seller, CarbonImmutable $at, string $status, bool $isPaid, ?array $asked): array
    {
        $market = $this->stage->market;
        $lines = [];
        $wanted = $this->dice->oneOf([1, 1, 2, 2, 3, 4]);
        $isBack = in_array($status, self::BACK_ON_THE_SHELF, true);

        for ($count = 0; $count < $wanted; $count++) {
            $picked = $this->pick($shop);
            if ($picked === null) {
                continue;
            }
            [$product, $which, $quantity] = $picked;
            $choice = $which === null ? null : $product->choices[$which];
            $price = $choice['price'] ?? $product->price;
            $off = min($price, $product->row['discount_type'] === 'percent' ? $market->percentOf($price, (float) $product->row['discount']) : $product->discount) * $quantity;
            $net = $price * $quantity - $off;
            $tax = $market->percentOf($net, $market->taxPercent);
            $askedOfThis = $asked !== null && ($asked['isWhole'] || $lines === []) ? $asked['state'] : null;
            $line = $this->stage->rows->add('order_details', [
                'order_id' => $order, 'product_id' => $product->id(), 'seller_id' => $seller['id'] ?? 1, 'product_details' => $product->copyForAnOrder, 'qty' => $quantity, 'price' => $market->written($price), 'discount' => $market->written($off), 'discount_type' => 'discount_on_product',
                'tax' => $market->written($tax), 'tax_model' => 'exclude', 'variant' => $choice['type'] ?? '', 'variation' => json_encode($choice === null ? [] : [$product->choiceTitle === 'Colour' ? 'color' : $product->choiceTitle => $choice['label']]),
                'delivery_status' => $status, 'payment_status' => $isPaid ? 'paid' : 'unpaid', 'is_stock_decreased' => (int) !$isBack, 'refund_request' => self::REFUND_STATES[$askedOfThis] ?? 0, 'refund_started_at' => $status === 'delivered' ? $at->addDays(3)->toDateTimeString() : null, 'currency_code' => $market->currency, 'currency_rate' => 1,
            ] + MarketStage::at($at));
            $this->takeFromTheShelf(product: $product, which: $which, quantity: $quantity, line: $line, seller: $seller, at: $at, isBack: $isBack);

            if ($tax > 0) {
                $this->stage->rows->add('order_taxes', [
                    'tax_name' => 'VAT', 'tax_type' => 'order_wise', 'tax_on' => 'basic', 'tax_rate' => $market->taxPercent, 'tax_amount' => $market->written($tax), 'before_tax_amount' => $market->written($net), 'after_tax_amount' => $market->written($net + $tax), 'tax_payer' => 'vendor', 'order_id' => $order,
                    'order_type' => 'order', 'quantity' => $quantity, 'tax_id' => $this->vat, 'seller_id' => $seller['id'] ?? 1, 'seller_type' => $seller === null ? 'admin' : 'seller', 'system_tax_setup_id' => $this->taxSetup, 'tax_for' => 'tax_for_orders', 'currency_code' => $market->currency, 'currency_rate' => 1,
                ] + MarketStage::at($at));
            }

            $lines[] = ['id' => $line, 'product' => $product->id(), 'net' => $net, 'tax' => $tax, 'commission' => $seller === null ? 0 : $market->percentOf($net, $seller['commission']), 'asked' => $askedOfThis];
        }

        return $lines;
    }

    private function takeFromTheShelf(ProductOnSale $product, ?int $which, int $quantity, int $line, ?array $seller, CarbonImmutable $at, bool $isBack): void
    {
        $this->stage->rows->add('stock_movements', [
            'product_id' => $product->id(), 'seller_id' => $seller['id'] ?? null, 'type' => StockMovement::TYPE_SALE, 'qty_change' => -$quantity, 'balance_after' => $product->stock - $quantity, 'reason' => null, 'reference_type' => 'order_details', 'reference_id' => $line, 'note' => null, 'created_by' => null, 'created_by_type' => 'system',
        ] + MarketStage::at($at));

        if (!$isBack) {
            $product->stock -= $quantity;
            if ($which !== null) {
                $product->choices[$which]['stock'] -= $quantity;
            }
        }
    }

    private function momentOf(CarbonImmutable $at, int $step): CarbonImmutable
    {
        return min($at->addHours(18 * $step), $this->stage->now);
    }

    private function steps(int $order, string $status, CarbonImmutable $at, int $buyer): void
    {
        foreach (self::STEPS[$status] as $step => $name) {
            $this->stage->rows->add('order_status_histories', ['order_id' => $order, 'user_id' => $step === 0 ? $buyer : 1, 'user_type' => $step === 0 ? 'customer' : 'admin', 'status' => $name, 'cause' => $name === 'canceled' ? 'Changed my mind' : null] + MarketStage::at($this->momentOf(at: $at, step: $step)));
        }
    }

    /** What the sale leaves in the books of the seller and of the platform. */
    private function books(int $order, ?array $seller, int $customer, string $method, string $status, int $amount, int $goods, int $tax, int $sending, int $commission, int $coupon, CarbonImmutable $at, CarbonImmutable $changed, bool $isPaidAtOnce): void
    {
        $market = $this->stage->market;
        $isDelivered = $status === 'delivered';

        if ($isPaidAtOnce || $isDelivered) {
            // A payment taken at checkout is recorded without the sending; money that comes with the goods is recorded whole.
            $recorded = $isPaidAtOnce ? $amount - $sending : $amount;
            $this->stage->rows->add('order_transactions', [
                'transaction_id' => "{$order}" . $this->dice->between(1000, 9999), 'customer_id' => $customer, 'seller_id' => $seller['id'] ?? 1, 'shop_id' => $seller['shop'] ?? 1, 'seller_is' => $seller === null ? 'admin' : 'seller', 'order_id' => $order, 'order_amount' => $market->written($recorded),
                'seller_amount' => $market->written($isPaidAtOnce ? $recorded - $commission : $amount - $sending - $commission - $tax), 'admin_commission' => $market->written($commission), 'received_by' => 'admin', 'status' => $isDelivered ? 'disburse' : 'hold', 'delivery_charge' => $market->written($sending),
                'tax' => $market->written($tax), 'delivered_by' => 'admin', 'payment_method' => $method, 'currency_code' => $market->currency, 'currency_rate' => 1,
            ] + MarketStage::at($isPaidAtOnce ? $at : $changed, $changed));
            $this->ledgers->aSaleWasRecordedOn(day: $isPaidAtOnce ? $at : $changed);
        }
        if ($isPaidAtOnce && !$isDelivered) {
            $this->ledgers->ofThePlatform(figure: 'pending_amount', amount: $amount);
        }
        if (!$isDelivered) {
            return;
        }

        $this->ledgers->ofThePlatform(figure: 'delivery_charge_earned', amount: $sending);
        if ($seller === null) {
            $this->ledgers->ofThePlatform(figure: 'inhouse_earning', amount: $goods + $tax);
            $this->ledgers->ofThePlatform(figure: 'total_tax_collected', amount: $tax);

            return;
        }
        $this->ledgers->ofThePlatform(figure: 'commission_earned', amount: $commission);
        $this->ledgers->ofTheShop(seller: $seller['id'], figure: 'commission_given', amount: $commission);
        $this->ledgers->ofTheShop(seller: $seller['id'], figure: 'total_tax_collected', amount: $tax);
        // A coupon the platform pays for costs the seller nothing, so what it took off is given to them.
        $this->ledgers->ofTheShop(seller: $seller['id'], figure: 'total_earning', amount: $goods + $tax - $commission + $coupon);

        if ($coupon > 0) {
            $this->stage->rows->add('transactions', [
                'order_id' => $order, 'payment_for' => 'coupon_discount', 'payer_id' => 1, 'payment_receiver_id' => $seller['id'], 'paid_by' => 'admin', 'paid_to' => 'seller', 'payment_status' => 'disburse', 'payment_method' => substr($method, 0, 15), 'amount' => $market->written($coupon), 'transaction_type' => 'expense',
                'order_details_id' => null, 'currency_code' => $market->currency, 'currency_rate' => 1,
            ] + MarketStage::at($changed));
        }
    }

    /** The points an order is worth, on its lines; the ones of a delivered order are the customer's. */
    private function pointsOf(int $order, array &$lines, int $amount, array $customer, bool $isDelivered, CarbonImmutable $at, CarbonImmutable $delivered): void
    {
        $market = $this->stage->market;
        $points = (int) floor($amount / 10 ** $market->decimals / $market->priceOfOne * self::POINTS_SHARE);

        if ($points < 1 || $customer['isGuest']) {
            return;
        }

        $this->stage->rows->add('order_details_rewards', [
            'order_id' => $order, 'order_details_id' => $lines[0]['id'], 'reward_type' => 'loyalty_point', 'reward_amount' => $points, 'reward_details' => json_encode(['individual_loyalty_point' => $points]), 'reward_delivered' => (int) $isDelivered, 'currency_code' => $market->currency, 'currency_rate' => 1,
        ] + MarketStage::at($at, $delivered));

        if ($isDelivered) {
            $this->ledgers->points(customer: $customer['id'], at: $delivered, credit: $points, debit: 0, type: 'order_place', reference: (string) $order, source: 'order', sourceId: $order);
        }
    }

    /**
     * The sale and the platform's share of every line of a seller, on the seller's own account: owed once the goods are delivered and can no longer come back.
     *
     * @param list<array{id: int, product: int, net: int, tax: int, commission: int, asked: ?string}> $lines
     */
    private function owedToTheSeller(int $order, ?array $seller, array $lines, string $status, CarbonImmutable $at): void
    {
        if ($seller === null) {
            return;
        }

        $market = $this->stage->market;
        $free = $at->addDays(self::DAYS_A_SALE_CAN_COME_BACK);
        $state = $status === 'delivered' && $free->lessThan($this->stage->now) ? VendorLedgerEntry::STATUS_AVAILABLE : VendorLedgerEntry::STATUS_PENDING;

        foreach ($lines as $line) {
            $this->stage->rows->add('order_item_commissions', [
                'order_id' => $order, 'order_details_id' => $line['id'], 'product_id' => $line['product'], 'seller_id' => $seller['id'], 'seller_is' => 'seller', 'commissionable_amount' => $market->written($line['net']), 'commission_amount' => $market->written($line['commission']),
                'seller_net_amount' => $market->written($line['net'] - $line['commission']), 'reversed_amount' => $line['asked'] === 'refunded' ? $market->written($line['commission']) : 0, 'currency' => $market->currency, 'commission_rule_id' => null, 'rule_scope_type' => null,
                'rule_label' => 'legacy_seller_percentage', 'rate_type' => 'percentage', 'percentage' => $seller['commission'], 'fixed_amount' => 0,
            ] + MarketStage::at($at));
            $this->ledgers->seller(seller: $seller['id'], at: $at, type: VendorLedgerEntry::TYPE_ORDER_EARNING, credit: $line['net'], debit: 0, status: $state, reference: 'order_details', referenceId: $line['id'], description: "Order #{$order}", availableAt: $free);
            if ($line['commission'] > 0) {
                $this->ledgers->seller(seller: $seller['id'], at: $at, type: VendorLedgerEntry::TYPE_COMMISSION_CHARGE, credit: 0, debit: $line['commission'], status: $state, reference: 'order_details', referenceId: $line['id'], description: 'legacy_seller_percentage', availableAt: $free);
            }
        }
    }

    /** @param array{id: int, product: int, net: int, tax: int, commission: int, asked: ?string} $line */
    private function askedToTakeBack(int $order, ?array $seller, int $customer, string $method, array $line, CarbonImmutable $at): void
    {
        $market = $this->stage->market;
        $answered = min($at->addDay(), $this->stage->now);
        $amount = $line['net'] + $line['tax'];
        $isGivenBack = $line['asked'] === 'refunded';
        $where = ['currency_code' => $market->currency, 'currency_rate' => 1, 'storefront_country' => $market->code, 'legal_entity_id' => $this->stage->company];
        $request = $this->stage->rows->add('refund_requests', [
            'order_details_id' => $line['id'], 'customer_id' => $customer, 'status' => $line['asked'], 'amount' => $market->written($amount), 'product_id' => $line['product'], 'order_id' => $order, 'refund_reason' => $this->dice->oneOf(['Damaged on arrival', 'Not the colour I ordered', 'Ordered by mistake']), 'images' => '[]',
            'approved_note' => in_array($line['asked'], ['approved', 'refunded'], true) ? 'The customer is sending it back' : null, 'rejected_note' => $line['asked'] === 'rejected' ? 'The package was opened' : null, 'payment_info' => $isGivenBack ? 'Given back by the test world' : null, 'change_by' => $line['asked'] === 'pending' ? null : 'admin',
        ] + $where + MarketStage::at($at, $line['asked'] === 'pending' ? $at : $answered));

        if (!$isGivenBack) {
            return;
        }

        $toTheWallet = $method !== self::CASH;
        $this->stage->rows->add('refund_transactions', [
            'order_id' => $order, 'payment_for' => 'Refund Request', 'payer_id' => $seller['id'] ?? 1, 'payment_receiver_id' => $customer, 'paid_by' => $seller === null ? 'admin' : 'seller', 'paid_to' => 'customer', 'payment_method' => $toTheWallet ? 'customer_wallet' : 'manual', 'payment_status' => 'paid',
            'amount' => $market->written($amount), 'transaction_type' => 'Refund', 'order_details_id' => $line['id'], 'refund_id' => $request, 'commission_given_back' => $market->written($line['commission']),
        ] + $where + MarketStage::at($answered));

        if ($toTheWallet) {
            $this->ledgers->wallet(customer: $customer, at: $answered, credit: $amount, debit: 0, type: WalletPosting::ORDER_REFUND, reference: RefundStatusService::REFUND_REFERENCE_PREFIX . $request, source: 'refund', sourceId: $request);
        }
        if ($seller === null) {
            $this->ledgers->ofThePlatform(figure: 'inhouse_earning', amount: -$amount);

            return;
        }

        $this->ledgers->seller(seller: $seller['id'], at: $answered, type: VendorLedgerEntry::TYPE_REFUND, credit: 0, debit: $line['net'], status: VendorLedgerEntry::STATUS_AVAILABLE, reference: 'refund_order_details', referenceId: $request, description: "Refund on order line #{$line['id']}");
        if ($line['commission'] > 0) {
            $this->ledgers->seller(seller: $seller['id'], at: $answered, type: VendorLedgerEntry::TYPE_RETURN_ADJUSTMENT, credit: $line['commission'], debit: 0, status: VendorLedgerEntry::STATUS_AVAILABLE, reference: 'refund_order_details', referenceId: $request, description: "Commission reversed on refund of line #{$line['id']}");
        }
        $this->ledgers->ofTheShop(seller: $seller['id'], figure: 'total_earning', amount: $line['commission'] - $amount);
        $this->ledgers->ofTheShop(seller: $seller['id'], figure: 'commission_given', amount: -$line['commission']);
        $this->ledgers->ofThePlatform(figure: 'commission_earned', amount: -$line['commission']);
    }

    /** @param list<array{id: int, amount: int}> $orders what one payment paid for */
    private function paidTogether(array $orders, array $customer, string $method, string $group, ?string $reference, CarbonImmutable $at): void
    {
        $amount = array_sum(array_column($orders, 'amount'));

        if ($method === self::WALLET) {
            $coin = $this->stage->market->coin;
            $this->ledgers->wallet(customer: $customer['id'], at: $at->subMinutes(20), credit: (int) (ceil($amount / $coin) * $coin), debit: 0, type: 'add_fund_by_admin', reference: 'test world');
            $this->ledgers->wallet(customer: $customer['id'], at: $at, credit: 0, debit: $amount, type: 'order_place', reference: 'order payment', source: 'order_group', sourceId: $group);
        }
        if ($reference === null) {
            return;
        }

        $payment = $this->dice->uuid();
        $this->paymentRequest(id: $payment, amount: $amount, customer: $customer, method: $method, reference: $reference, at: $at, isPaid: true);

        if ($method === self::LATER) {
            $this->stage->rows->add('bnpl_payment_attempts', [
                'provider' => self::LATER, 'payment_request_id' => $payment, 'attempt_number' => 1, 'external_identifier' => "TEST-{$payment}", 'provider_reference' => $reference, 'storefront_country' => $this->stage->market->code, 'requested_amount' => $this->stage->market->written($amount), 'requested_currency' => $this->stage->market->currency,
                'authorised_amount' => $this->stage->market->written($amount), 'authorised_currency' => $this->stage->market->currency, 'captured_amount' => $this->stage->market->written($amount), 'refunded_amount' => 0, 'status' => AttemptStatus::Captured->value, 'mode' => 'test', 'platform' => 'web',
                'authorised_at' => $at->toDateTimeString(), 'hook_completed_at' => $at->toDateTimeString(), 'hook_attempts' => 1,
            ] + MarketStage::at($at));
        }
    }

    private function paymentRequest(string $id, int $amount, array $customer, string $method, ?string $reference, CarbonImmutable $at, bool $isPaid): void
    {
        $this->stage->rows->addWithoutId('payment_requests', [
            'id' => $id, 'payment_amount' => $this->stage->market->written($amount), 'currency_code' => $this->stage->market->currency, 'payment_method' => $method, 'is_paid' => (int) $isPaid, 'payer_id' => (string) $customer['id'], 'receiver_id' => '100', 'success_hook' => 'digital_payment_success', 'failure_hook' => 'digital_payment_fail',
            'additional_data' => json_encode(['customer_id' => $customer['id'], 'is_guest' => 0, 'payment_mode' => 'web']), 'payer_information' => json_encode(['name' => $customer['name'], 'email' => $customer['mail'], 'phone' => $customer['phone'], 'address' => '']),
            'receiver_information' => json_encode(['name' => 'LAVKOO', 'image' => '']), 'external_redirect_link' => null, 'attribute' => 'order', 'attribute_id' => (string) $at->timestamp, 'payment_platform' => 'web', 'transaction_id' => $reference, 'storefront_country' => $this->stage->market->code,
        ] + MarketStage::at($at));
    }

    /** A sale over the counter: paid and handed over at once, so it leaves no commission and nothing to settle. */
    private function atTheTill(CarbonImmutable $at): int
    {
        $market = $this->stage->market;
        $shop = $this->dice->oneOf($this->shopsWithGoods());
        $seller = $shop < 0 ? null : $this->stage->sellers[$shop];
        $customer = $this->dice->happens(35) ? $this->dice->oneOf($this->stage->customers) : null;
        $method = $customer === null ? $this->dice->oneOf(['cash', 'card']) : $this->dice->oneOf(['cash', 'card', 'wallet']);
        $order = $this->stage->rows->idFor('orders');
        $lines = $this->lines(order: $order, shop: $shop, seller: $seller, at: $at, status: 'delivered', isPaid: true, asked: null);
        $goods = array_sum(array_column($lines, 'net'));
        $tax = array_sum(array_column($lines, 'tax'));
        $off = $this->dice->happens(20) ? intdiv(intdiv($goods, 20), $market->coin) * $market->coin : 0;
        $amount = $goods + $tax - $off;

        $this->stage->rows->addWithoutId('orders', [
            'id' => $order, 'verification_code' => '0', 'customer_id' => $customer['id'] ?? 0, 'is_guest' => 0, 'customer_type' => 'customer', 'seller_id' => $seller['id'] ?? 1, 'seller_is' => $seller === null ? 'admin' : 'seller', 'payment_status' => 'paid', 'order_status' => 'delivered', 'payment_method' => $method,
            'transaction_ref' => null, 'order_group_id' => 'def-order-group', 'order_type' => 'POS', 'discount_amount' => 0, 'discount_type' => null, 'coupon_code' => null, 'coupon_discount_bearer' => 'inhouse', 'order_amount' => $market->written($amount), 'init_order_amount' => $market->written($amount),
            'paid_amount' => $market->written($method === 'cash' ? (int) (ceil($amount / $market->coin) * $market->coin) : $amount), 'total_tax_amount' => $market->written($tax), 'tax_type' => $this->vat === 0 ? 'no_tax' : 'order_wise', 'tax_model' => 'exclude', 'admin_commission' => 0, 'shipping_address' => null, 'shipping_address_data' => null,
            'billing_address' => null, 'billing_address_data' => '', 'shipping_responsibility' => null, 'shipping_cost' => 0, 'shipping_method_id' => 0, 'shipping_type' => null, 'is_shipping_free' => 0, 'extra_discount' => $market->written($off), 'extra_discount_type' => $off > 0 ? 'amount' : null, 'delivery_type' => null, 'delivery_man_id' => null,
            'checked' => 1, 'storefront_country' => $market->code, 'currency_code' => $market->currency, 'currency_rate' => 1, 'legal_entity_id' => $this->stage->company, 'entity_snapshot' => $this->stage->companyOnPaper,
        ] + MarketStage::at($at));

        if ($method === 'wallet') {
            $this->ledgers->wallet(customer: $customer['id'], at: $at->subMinutes(30), credit: (int) (ceil($amount / $market->coin) * $market->coin), debit: 0, type: 'add_fund_by_admin', reference: 'test world');
            $this->ledgers->wallet(customer: $customer['id'], at: $at, credit: 0, debit: $amount, type: 'order_place', reference: 'order_place_in_pos', source: 'order', sourceId: $order);
        }

        return 1;
    }

    /** Baskets whose card payment was started and never finished, and points that were turned into money. */
    public function finish(): void
    {
        for ($number = 0; $number < intdiv($this->stage->size->orders(), 40); $number++) {
            $at = $this->stage->daysAgo($this->dice->between(3, 30), $this->dice);
            $this->paymentRequest(id: $this->dice->uuid(), amount: $this->stage->market->priceOf($this->dice->between(40, 400)), customer: $this->dice->oneOf($this->stage->customers), method: self::CARD, reference: null, at: $at, isPaid: false);
        }

        foreach ($this->stage->customers as $customer) {
            $points = intdiv($this->ledgers->pointsOf($customer['id']), 10) * 10;
            if ($points >= 20 && $this->dice->happens(35)) {
                $conversion = $this->dice->uuid();
                $at = $this->stage->now->subHours($this->dice->between(2, 40));
                $this->ledgers->points(customer: $customer['id'], at: $at, credit: 0, debit: $points, type: 'point_to_wallet', reference: 'point to wallet', source: 'conversion', sourceId: $conversion);
                $this->ledgers->wallet(customer: $customer['id'], at: $at, credit: $this->stage->market->priceOf($points / 10), debit: 0, type: 'loyalty_point', reference: 'point_to_wallet', source: 'conversion', sourceId: $conversion);
            }
        }
    }

    /** @return array<string, mixed>|null a coupon that was open that day and that this shop takes */
    private function couponFor(int $shop, CarbonImmutable $at): ?array
    {
        if (!$this->dice->happens(16)) {
            return null;
        }

        $seller = $shop < 0 ? null : $this->stage->sellers[$shop]['id'];
        $open = array_filter($this->stage->coupons, static fn (array $coupon): bool => $coupon['open'] && $at->between($coupon['from'], $coupon['until']) && ($coupon['seller'] === null || $coupon['seller'] === $seller));

        return $open === [] ? null : $this->dice->oneOf($open);
    }

    /** @param array<string, mixed> $coupon */
    private function worthOf(array $coupon, int $goods): int
    {
        return match (true) {
            $goods < $coupon['least'] => 0,
            $coupon['percent'] > 0 => min($coupon['most'], $this->stage->market->percentOf($goods, $coupon['percent'])),
            default => min($coupon['amount'], $goods),
        };
    }
}
