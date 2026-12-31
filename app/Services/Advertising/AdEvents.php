<?php

namespace App\Services\Advertising;

use App\Models\Product;
use App\Services\Catalogue\PriceAfterDiscount;
use App\Services\Platform\Policy;
use Closure;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * What the houses the shop advertises with are told besides the pages: a product that was looked at, one that went into the basket, and an order.
 *
 * The browser tells all three, and only after the yes that starts the scripts of these houses: {@see \resources\views\system-partials\_consent}. The order is told
 * by the server too ({@see AdSales}), under the same event id, so that a house counts it once and a sale paid on the page of a bank is not lost.
 *
 * What happens in an answer that is no page waits in the session for the next one. Nothing here may stop a page, a basket or an order.
 */
#[Scoped]
final class AdEvents
{
    public const SWITCH = 'tell_the_advertisers_what_is_sold';

    public const VIEW = 'view';
    public const CART = 'cart';
    public const PURCHASE = 'purchase';

    private const WAITS_AS = 'ad_events';
    private const AT_MOST = 20;
    private const KEPT_WITH_A_PAYMENT = 'ad_marks:';
    private const DAYS_A_PAYMENT_MAY_TAKE = 3;

    /** @var array{marks: array<string, string|null>|null}|null the buyer of a payment that is reported now, by somebody who is not them */
    private ?array $buyer = null;

    public function __construct(
        private readonly Policy $policy,
        private readonly AdvertisedGoods $goods,
        private readonly AdMarks $marks,
        private readonly AdSales $sales,
    ) {
    }

    public function areTold(): bool
    {
        return (bool) $this->policy->get(self::SWITCH) && $this->goods->isSettled();
    }

    public function productOpened(Product $product): void
    {
        $this->quietly(function () use ($product): void {
            if ($this->marksOfTheVisitor() !== null && $this->goods->may(product: $product)) {
                $this->put($this->ofGoods(name: self::VIEW, productId: (int) $product->id, quantity: 1, value: PriceAfterDiscount::of(product: $product)));
            }
        });
    }

    /** @param array<string, mixed> $row the row of the basket as it was written */
    public function putInTheBasket(array $row): void
    {
        $this->quietly(function () use ($row): void {
            $productId = (int) ($row['product_id'] ?? 0);
            $quantity = max(1, (int) ($row['quantity'] ?? 1));
            if ($this->marksOfTheVisitor() !== null && $this->goods->among(ids: [$productId]) !== []) {
                $this->put($this->ofGoods(name: self::CART, productId: $productId, quantity: $quantity, value: ((float) ($row['price'] ?? 0) - (float) ($row['discount'] ?? 0)) * $quantity));
            }
        });
    }

    public function orderPlaced(int $orderId, ?string $market): void
    {
        $this->quietly(function () use ($orderId, $market): void {
            $marks = $this->marksOfTheVisitor();
            if ($marks === null) {
                return;
            }
            $this->put(['name' => self::PURCHASE, 'order' => (string) $orderId]);
            $this->sales->remember(orderId: $orderId, market: $market, marks: $marks);
        });
    }

    /** @return list<array<string, mixed>> what waits, told once */
    public function take(): array
    {
        $waiting = request()->hasSession() ? (array) session()->pull(self::WAITS_AS, []) : [];

        return array_values(array_filter(array_map(
            static fn (array $event): ?array => $event['name'] === self::PURCHASE ? app(SalesInFigures::class)->of(orderId: (int) $event['order']) : $event,
            $waiting,
        )));
    }

    /** @return array<string, string> what a payment carries, so that the order it pays for is told of its buyer and not of the bank */
    public function toKeepWithAPayment(): array
    {
        $marks = rescue($this->marksOfTheVisitor(...), report: false);
        if ($marks === null) {
            return [];
        }
        $name = (string) Str::ulid();
        Cache::put(self::KEPT_WITH_A_PAYMENT . $name, encrypt($marks), now()->addDays(self::DAYS_A_PAYMENT_MAY_TAKE));

        return ['ads' => $name];
    }

    /** @param array<string, mixed> $kept what {@see self::toKeepWithAPayment()} left with the payment */
    public function duringThePayment(array $kept, Closure $callback): mixed
    {
        $before = $this->buyer;
        $marks = is_string($kept['ads'] ?? null) ? rescue(static fn (): mixed => decrypt(Cache::get(self::KEPT_WITH_A_PAYMENT . $kept['ads'])), report: false) : null;
        $this->buyer = ['marks' => is_array($marks) ? $marks : null];

        try {
            return $callback();
        } finally {
            $this->buyer = $before;
        }
    }

    /** @return array<string, string|null>|null */
    private function marksOfTheVisitor(): ?array
    {
        return match (true) {
            !$this->areTold() => null,
            $this->buyer !== null => $this->buyer['marks'],
            default => $this->marks->of(request: request()),
        };
    }

    /** @return array<string, mixed> */
    private function ofGoods(string $name, int $productId, int $quantity, float $value): array
    {
        return [
            'name' => $name,
            'id' => (string) Str::ulid(),
            'value' => round($value, moneyDecimals()),
            'currency' => getCurrencyCode(),
            'items' => [['id' => (string) $productId, 'quantity' => $quantity]],
        ];
    }

    /** @param array<string, mixed> $event */
    private function put(array $event): void
    {
        if (request()->hasSession()) {
            session()->put(self::WAITS_AS, array_slice([...(array) session(self::WAITS_AS, []), $event], -self::AT_MOST));
        }
    }

    private function quietly(Closure $callback): void
    {
        try {
            $callback();
        } catch (Throwable $fault) {
            report($fault);
        }
    }
}
