<?php

namespace App\Services\SellerCenter\Lists;

use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Models\Order;
use App\Services\Marketplace\OperationsPolicy;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Marketplace\SlaService;
use App\Services\SellerCenter\Status;
use App\Services\SellerCenter\TableFilters;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The order queue behind `/seller/orders`.
 *
 * It reads through the same `OrderRepositoryInterface` the seller app's API uses, with the same
 * seller scoping and the same status vocabulary. That is not a convenience: the panel and the app
 * must return the same orders for the same question, and two hand-written queries would eventually
 * disagree about what "ready to ship" means.
 *
 * Saved views are pre-set filter combinations, not separate screens (handoff 01 §6). Their counts
 * are computed by the same query that renders the list, so the number on the tab and the number in
 * the toolbar can never drift apart.
 */
class OrderList
{
    private const CASH_ON_DELIVERY = 'cash_on_delivery';

    private const BEFORE_THE_FIRST_ORDER = '2000-01-01';

    /** Marketplace-provided views. Read-only: a seller may duplicate one, never delete it. */
    public const VIEWS = [
        'ship_today' => ['label' => 'ship_today', 'tone' => 'high', 'statuses' => ['confirmed', 'processing']],
        'sla_risk' => ['label' => 'sla_risk', 'tone' => 'high', 'statuses' => ['pending', 'confirmed', 'processing']],
        'late' => ['label' => 'late', 'tone' => 'critical', 'statuses' => ['pending', 'confirmed', 'processing']],
        'new_orders' => ['label' => 'pending', 'tone' => 'neutral', 'statuses' => ['pending']],
        'ready_to_ship' => ['label' => 'packaging', 'tone' => 'neutral', 'statuses' => ['processing']],
        'shipped' => ['label' => 'out_for_delivery', 'tone' => 'neutral', 'statuses' => ['out_for_delivery']],
        'delivered' => ['label' => 'delivered', 'tone' => 'neutral', 'statuses' => ['delivered']],
        'cancelled' => ['label' => 'cancelled_or_not_delivered', 'tone' => 'neutral', 'statuses' => ['canceled', 'failed']],
        'cod' => ['label' => 'cod', 'tone' => 'neutral', 'statuses' => null],
        'all' => ['label' => 'all', 'tone' => 'neutral', 'statuses' => null],
    ];

    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly SlaService $sla,
        private readonly OperationsPolicy $policy,
        private readonly SellerMarketScope $markets,
    ) {
    }

    public function paginate(int $sellerId, Request $request): LengthAwarePaginator
    {
        $result = $this->ordersOf(sellerId: $sellerId, request: $request, dataLimit: $this->pageSize($request));

        return $result instanceof LengthAwarePaginator
            ? $result->withQueryString()
            : new LengthAwarePaginator($result, $result->count(), $this->pageSize($request));
    }

    /**
     * Every order of the tab and the filters the screen shows, on all of its pages.
     *
     * @return Collection<int, Order>
     */
    public function all(int $sellerId, Request $request): Collection
    {
        return $this->ordersOf(sellerId: $sellerId, request: $request, dataLimit: 'all');
    }

    /**
     * The orders of the page on the screen that wait to be packed and carried to somebody.
     *
     * @return Collection<int, Order>
     */
    public function waitingForACarrier(int $sellerId, Request $request): Collection
    {
        return collect($this->paginate($sellerId, $request)->items())
            ->filter(self::waitsForACarrier(...))
            ->values();
    }

    /**
     * Those of the named orders that wait to be packed and carried to somebody, in the order they were named. It is what a phone asks of the list it shows.
     *
     * @param list<int> $orderIds
     * @return Collection<int, Order>
     */
    public function waitingAmong(int $sellerId, array $orderIds): Collection
    {
        return $this->markets->narrowOrders(Order::with(['seller.shop', 'orderDetails', 'shippingAddress']))
            ->where(['seller_is' => 'seller', 'seller_id' => $sellerId])
            ->whereKey($orderIds)
            ->get()
            ->filter(self::waitsForACarrier(...))
            ->sortBy(static fn (Order $order): int|false => array_search($order->id, $orderIds, true))
            ->values();
    }

    private static function waitsForACarrier(Order $order): bool
    {
        return in_array($order->order_status, self::VIEWS['ship_today']['statuses'], true)
            && $order->order_type !== 'POS'
            && ($order->shippingAddressSnapshot() !== null || $order->shippingAddress !== null);
    }

    /** @return Collection<int, Order>|LengthAwarePaginator<int, Order> */
    private function ordersOf(int $sellerId, Request $request, int|string $dataLimit): Collection|LengthAwarePaginator
    {
        $view = (string) $request->query('view', 'all');
        $payment = $view === 'cod' ? self::CASH_ON_DELIVERY : $request->query('payment');
        $isBetweenDays = $request->query('date_from') || $request->query('date_to');

        return $this->orders->getListWhereIn(
            orderBy: $this->orderBy($request),
            searchValue: trim((string) $request->query('q', '')) ?: null,
            filters: array_filter([
                'filter' => 'all',
                'seller_id' => $sellerId,
                'seller_is' => 'seller',
                'whereIn_order_status' => $this->statusesFor($view, $request) ?: null,
                'placed_until' => $this->placedUntilFor($view),
                'from' => $isBetweenDays ? $request->query('date_from') ?: self::BEFORE_THE_FIRST_ORDER : null,
                'to' => $isBetweenDays ? $request->query('date_to') ?: now()->toDateString() : null,
                'date_type' => $isBetweenDays ? 'custom_date' : null,
                'other_than_payment_method' => $payment === 'digital_payment' ? self::CASH_ON_DELIVERY : null,
            ], static fn ($value) => $value !== null),
            whereIn: array_filter([
                'payment_method' => $payment === self::CASH_ON_DELIVERY ? [self::CASH_ON_DELIVERY] : [],
                'id' => TableFilters::idsOf($request->query('ids')),
            ]),
            relations: ['customer', 'shipping', 'deliveryMan', 'orderDetails', 'shippingAddress', 'seller.shop'],
            dataLimit: $dataLimit,
            servedBySeller: $sellerId,
        );
    }

    /**
     * The view tabs with their counts.
     *
     * A count that fails to load renders as no badge, never `0` (handoff 05 B4) — so a view whose
     * count query cannot run keeps its tab and loses only its number.
     *
     * @return array<int, array<string, mixed>>
     */
    public function views(int $sellerId, Request $request, string $baseUrl): array
    {
        $current = (string) $request->query('view', 'all');

        return collect(self::VIEWS)->map(function (array $view, string $key) use ($sellerId, $baseUrl, $current) {
            $query = array_filter(['view' => $key === 'all' ? null : $key]);

            return [
                'key' => $key,
                'label' => translate($view['label']),
                'href' => $query === [] ? $baseUrl : $baseUrl . '?' . http_build_query($query),
                'count' => $this->countFor($sellerId, $key),
                'tone' => $view['tone'],
                'current' => $key === $current,
            ];
        })->values()->all();
    }

    /**
     * How an order's ship-by deadline reads (handoff 06 §5).
     *
     * The deadline itself comes from `SlaService`, which is also what raises the SLA issues on the
     * Control Tower — so the alert's count and this column can never tell different stories.
     *
     * @return array{tone: string, glyph: string, state: string, minutes: ?int, deadline: ?Carbon}
     */
    public function slaFor(object $order): array
    {
        if (!$this->sla->awaitsSeller($order->order_status ?? null)) {
            $met = in_array($order->order_status ?? '', ['delivered', 'out_for_delivery'], true);

            return Status::sla(null, $met) + ['deadline' => null];
        }

        $deadline = $this->sla->processingDeadline($order->created_at ?? null);

        return Status::sla($deadline) + ['deadline' => $deadline];
    }

    /** The filter fields this screen offers, in the panel's grouping order (handoff 05 B2). */
    public function filterFields(): array
    {
        return [
            'status' => ['label' => 'status', 'type' => 'enum', 'group' => 'order', 'options' => [
                ['value' => 'pending', 'label' => translate('pending')],
                ['value' => 'confirmed', 'label' => translate('confirmed')],
                ['value' => 'processing', 'label' => translate('packaging')],
                ['value' => 'out_for_delivery', 'label' => translate('out_for_delivery')],
                ['value' => 'delivered', 'label' => translate('delivered')],
                ['value' => 'canceled', 'label' => translate('canceled')],
                ['value' => 'returned', 'label' => translate('returned')],
            ]],
            'payment' => ['label' => 'payment', 'type' => 'enum', 'group' => 'finance', 'options' => [
                ['value' => 'cash_on_delivery', 'label' => translate('cod')],
                ['value' => 'digital_payment', 'label' => translate('card')],
            ]],
            'ids' => ['label' => 'the_ones_you_came_for', 'type' => TableFilters::IDS],
            'date_from' => ['label' => 'placed_from', 'type' => 'date', 'group' => 'dates'],
            'date_to' => ['label' => 'placed_to', 'type' => 'date', 'group' => 'dates'],
        ];
    }

    /** @return array<int, string>|null */
    private function statusesFor(string $view, Request $request): ?array
    {
        $explicit = $request->query('status');
        if ($explicit !== null && $explicit !== '') {
            return is_array($explicit) ? $explicit : [$explicit];
        }

        return self::VIEWS[$view]['statuses'] ?? null;
    }

    /** What makes an order at risk or late is its deadline, not its status alone. The window is the one in which {@see slaFor()} colours the row. */
    private function placedUntilFor(string $view): ?Carbon
    {
        return match ($view) {
            'sla_risk' => $this->sla->placedUntilForMinutesLeft(minutes: $this->policy->slaBands()['soon']),
            'late' => $this->sla->placedUntilForMinutesLeft(minutes: 0),
            default => null,
        };
    }

    private function countFor(int $sellerId, string $view): ?int
    {
        $statuses = self::VIEWS[$view]['statuses'] ?? null;

        $result = $this->orders->getListWhereIn(
            filters: array_filter([
                'filter' => 'all',
                'seller_id' => $sellerId,
                'seller_is' => 'seller',
                'whereIn_order_status' => $statuses,
                'placed_until' => $this->placedUntilFor($view),
            ], static fn ($value) => $value !== null),
            whereIn: $view === 'cod' ? ['payment_method' => [self::CASH_ON_DELIVERY]] : [],
            dataLimit: 1,
        );

        return $result instanceof LengthAwarePaginator ? $result->total() : $result->count();
    }

    private function orderBy(Request $request): array
    {
        $sort = (string) $request->query('sort', '');
        $direction = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        return match ($sort) {
            'placed' => ['created_at' => $direction],
            'total' => ['order_amount' => $direction],
            'order' => ['id' => $direction],
            // The screen a seller lives in opens on the newest work, not the oldest.
            default => ['id' => 'desc'],
        };
    }

    private function pageSize(Request $request): int
    {
        $size = (int) $request->query('size', 25);

        return in_array($size, [25, 50, 100], true) ? $size : 25;
    }
}
