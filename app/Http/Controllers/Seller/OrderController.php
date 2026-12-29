<?php

namespace App\Http\Controllers\Seller;

use App\Exports\SellerCenterSheet;
use App\Models\Order;
use App\Models\Shop;
use App\Services\Documents\SheetFacts;
use App\Services\Marketplace\SellerOrderBreakdownService;
use App\Services\Marketplace\SellerOrderTimelineService;
use App\Services\SellerCenter\Lists\OrderList;
use App\Services\SellerCenter\ShippingLabels;
use App\Services\SellerCenter\TableFilters;
use Generator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The order queue and one order's detail.
 *
 * Ready to ship, Shipped, Delivered and Cancelled are saved views of this one list, not separate
 * screens with their own tables (handoff 01 §6) — the same query, the same columns, one set of
 * filters in the URL.
 */
class OrderController extends SellerCenterController
{
    public function __construct(
        private readonly OrderList $orders,
        private readonly SellerOrderTimelineService $timeline,
        private readonly SellerOrderBreakdownService $breakdown,
    ) {
    }

    public function index(Request $request): View
    {
        $sellerId = $this->sellerId($request);
        $filters = new TableFilters($request, $this->orders->filterFields(), route('seller.orders.index'));

        $orders = $this->orders->paginate($sellerId, $request);

        return view('seller-views.orders.index', [
            'orders' => $orders,
            'filters' => $filters,
            'views' => $this->orders->views($sellerId, $request, route('seller.orders.index')),
            'currentView' => (string) $request->query('view', 'all'),
            'list' => $this->orders,
            'pictures' => $this->picturesOf($orders->getCollection()->flatMap(static fn (Order $order): array => $order->orderDetails->take(3)->pluck('product_id')->all())),
            'state' => $this->listState($orders->total(), $filters->isFiltered() || $request->query('view')),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $orders = $this->orders->all($this->sellerId($request), $request);

        return Excel::download(new SellerCenterSheet(
            title: translate('order_List'),
            facts: $this->factsOfTheSheet(request: $request, orders: $orders),
            headings: $this->headingsOfTheSheet(),
            rows: $this->rowsOfTheSheet($orders),
        ), 'orders.xlsx');
    }

    public function labels(Request $request, ShippingLabels $labels): Response|RedirectResponse
    {
        $orders = $this->orders->waitingForACarrier($this->sellerId($request), $request);
        if ($orders->isEmpty()) {
            return redirect()->route('seller.orders.index', $request->query())
                ->with('warning', translate('no_order_on_this_page_is_waiting_to_be_shipped'));
        }

        return response($labels->pdf($orders), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="shipping-labels.pdf"',
        ]);
    }

    public function show(Request $request, int $orderId): View
    {
        $principal = $this->principal($request);

        $order = Order::with(['customer', 'shipping', 'deliveryMan', 'orderDetails.product'])
            ->where(['seller_is' => 'seller', 'seller_id' => $principal->sellerId()])
            ->find($orderId);

        // Another shop's order is not found, not forbidden: an id must not be a way to learn that
        // an order exists somewhere else.
        abort_if($order === null, 404);

        return view('seller-views.orders.show', [
            'order' => $order,
            'pictures' => $this->picturesOf($order->orderDetails->pluck('product_id')),
            'timeline' => $this->timeline->timelineFor($orderId, $principal->sellerId()),
            // The earnings block requires finance read; without it the card is absent rather than
            // blanked, and the order total stays visible (handoff 07.6).
            'breakdown' => $principal->can('finance.view')
                ? $this->breakdown->breakdownFor($orderId, $principal->sellerId())
                : null,
            'canSeeEarnings' => $principal->can('finance.view'),
            'sla' => $this->orders->slaFor($order),
        ]);
    }

    /**
     * What the screen was narrowed to when the sheet was asked for.
     *
     * @param Collection<int, Order> $orders
     * @return array<string, ?string>
     */
    private function factsOfTheSheet(Request $request, Collection $orders): array
    {
        $chips = (new TableFilters($request, $this->orders->filterFields(), route('seller.orders.index')))->chips();
        $view = OrderList::VIEWS[$request->query('view', 'all')] ?? OrderList::VIEWS['all'];

        return [
            translate('store') => Shop::query()->where('seller_id', $this->sellerId($request))->value('name'),
            translate('orders') => translate($view['label']),
            ...array_column(array_filter($chips, static fn (array $chip): bool => !in_array($chip['key'], ['date_from', 'date_to'], true)), 'value', 'label'),
            translate('placed_from') => $this->dayAsked(day: $request->query('date_from')),
            translate('placed_to') => $this->dayAsked(day: $request->query('date_to')),
            translate('search') => requestString('q'),
            translate('orders_on_this_sheet') => (string) $orders->count(),
        ];
    }

    private function dayAsked(mixed $day): ?string
    {
        return is_string($day) && strtotime($day) !== false ? SheetFacts::day(date: $day) : null;
    }

    /** @return list<string> */
    private function headingsOfTheSheet(): array
    {
        return [
            translate('order'),
            translate('placed'),
            translate('Customer_Name'),
            translate('city'),
            translate('items'),
            translate('currency'),
            translate('total'),
            translate('payment'),
            translate('payment_status'),
            translate('shipping'),
            translate('delivery_man'),
            translate('ship_by'),
            translate('status'),
        ];
    }

    /**
     * @param Collection<int, Order> $orders
     * @return Generator<int, list<string|int|float|null>>
     */
    private function rowsOfTheSheet(Collection $orders): Generator
    {
        foreach ($orders as $order) {
            $customer = $order->is_guest ? null : $order->customer;
            yield [
                $order->id,
                $order->created_at?->format('Y-m-d H:i'),
                $customer ? trim($customer->f_name . ' ' . $customer->l_name) : translate('walk_in_customer'),
                $order->deliveryCity(),
                $order->orderDetails->count(),
                orderCurrencyCode(order: $order),
                orderMoney(order: $order, amount: $order->order_amount),
                translate($order->payment_method === 'cash_on_delivery' ? 'cod' : 'card'),
                translate((string) $order->payment_status),
                $order->shipping_type ? translate($order->shipping_type) : null,
                $order->deliveryMan ? trim($order->deliveryMan->f_name . ' ' . $order->deliveryMan->l_name) : null,
                $this->orders->slaFor($order)['deadline']?->format('Y-m-d H:i'),
                translate($order->order_status === 'canceled' ? 'cancelled' : (string) $order->order_status),
            ];
        }
    }
}
