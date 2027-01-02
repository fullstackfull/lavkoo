<?php

namespace App\Http\Controllers\Admin\Odoo\Purchases;

use App\Enums\DirectSupply\DirectOrderState;
use App\Http\Controllers\Admin\OperationalCosts\DecimalRules;
use App\Http\Controllers\Controller;
use App\Repositories\DirectSupply\DirectSupplyRepository;
use App\Services\DirectSupply\DirectCollections;
use App\Services\DirectSupply\DirectDeliveries;
use App\Services\DirectSupply\DirectOrders;
use App\Services\DirectSupply\SupplierClaims;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The requests to suppliers: asked, accepted, sent to the customer, called off, and what was collected for them. */
class DirectOrderController extends Controller
{
    use SaysWhyNot;

    private const PAGE_SIZE = 25;

    public function __construct(
        private readonly DirectOrders $orders,
        private readonly DirectDeliveries $deliveries,
        private readonly SupplierClaims $claims,
        private readonly DirectCollections $collections,
        private readonly DirectSupplyRepository $supply,
    ) {
    }

    public function index(Request $request): View
    {
        $state = DirectOrderState::tryFrom($request->string('state')->toString());
        $search = trim($request->string('search')->toString());
        $supplierId = $request->integer('supplier_id') ?: null;

        return view('admin-views.odoo.purchases.orders', [
            'orders' => $this->supply->orders(state: $state?->value, supplierId: $supplierId, search: $search === '' ? null : $search, perPage: self::PAGE_SIZE),
            'counts' => $this->supply->ordersByState(),
            'state' => $state,
            'supplierId' => $supplierId,
            'suppliers' => $this->supply->suppliers(),
        ]);
    }

    public function show(int $order): View
    {
        $held = $this->supply->order(orderId: $order);

        return view('admin-views.odoo.purchases.order', [
            'order' => $held,
            'state' => DirectOrderState::from($held->state),
            'collectors' => DirectCollections::BY,
            'claimReasons' => SupplierClaims::REASONS,
        ]);
    }

    public function sent(Request $request, int $order): RedirectResponse
    {
        $number = $request->validate(['supplier_order_number' => ['nullable', 'string', 'max:120']])['supplier_order_number'] ?? null;

        return $this->done(fn () => $this->orders->sent(order: $this->supply->order(orderId: $order), supplierNumber: $number, adminId: $this->adminId()), translate('request_was_marked_sent'));
    }

    public function accepted(Request $request, int $order): RedirectResponse
    {
        $number = $request->validate(['supplier_order_number' => ['required', 'string', 'max:120']])['supplier_order_number'];

        return $this->done(fn () => $this->orders->accepted(order: $this->supply->order(orderId: $order), supplierNumber: $number, adminId: $this->adminId()), translate('request_was_accepted'));
    }

    public function callOff(Request $request, int $order): RedirectResponse
    {
        $asked = $request->validate(['why' => ['required', 'string', 'max:500'], 'quantities' => ['nullable', 'array', 'max:200'], 'quantities.*' => DecimalRules::amount()]);

        return $this->done(fn () => $this->orders->callOff(order: $this->supply->order(orderId: $order), quantities: array_filter($asked['quantities'] ?? [], filled(...)), why: $asked['why'], supplierAgreed: $request->boolean('supplier_agreed'), adminId: $this->adminId()), translate('request_was_called_off'));
    }

    public function cost(Request $request, int $order, int $line): RedirectResponse
    {
        $cost = $request->validate(['unit_cost' => DecimalRules::amount(required: true)])['unit_cost'];

        return $this->done(fn () => $this->orders->costSaid(line: $this->supply->order(orderId: $order)->lines->findOrFail($line), unitCost: $cost, adminId: $this->adminId()), translate('cost_was_kept'));
    }

    public function delivery(Request $request, int $order, int $line): RedirectResponse
    {
        $asked = $request->validate([
            'kind' => ['required', Rule::in([DirectDeliveries::SHIPPED, DirectDeliveries::DELIVERED, DirectDeliveries::RETURNED])],
            'quantity' => DecimalRules::positiveAmount(),
            'reference' => ['required', 'string', 'max:120'],
            'happened_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'carrier' => ['nullable', 'string', 'max:80'],
        ]);

        return $this->done(fn () => $this->deliveries->tell(
            line: $this->supply->order(orderId: $order)->lines->findOrFail($line), kind: $asked['kind'], quantity: $asked['quantity'], reference: $asked['reference'], toldBy: 'person', adminId: $this->adminId(),
            happenedAt: isset($asked['happened_on']) ? CarbonImmutable::parse($asked['happened_on']) : null, trackingNumber: $asked['tracking_number'] ?? null, carrier: $asked['carrier'] ?? null,
        ), translate('delivery_was_kept'));
    }

    public function claim(Request $request, int $order, int $line): RedirectResponse
    {
        $asked = $request->validate(['reason' => ['required', Rule::in(SupplierClaims::REASONS)], 'quantity' => DecimalRules::positiveAmount(), 'reference' => ['required', 'string', 'max:120'], 'amount' => DecimalRules::amount()]);

        return $this->done(fn () => $this->claims->open(line: $this->supply->order(orderId: $order)->lines->findOrFail($line), reason: $asked['reason'], quantity: $asked['quantity'], reference: $asked['reference'], adminId: $this->adminId(), amount: $asked['amount'] ?? null), translate('claim_was_opened'));
    }

    public function collection(Request $request, int $order): RedirectResponse
    {
        $asked = $request->validate([
            'kind' => ['required', Rule::in(DirectCollections::KINDS)], 'collected_by' => ['required', Rule::in(DirectCollections::BY)], 'amount' => DecimalRules::positiveAmount(),
            'currency' => ['required', 'regex:/^[A-Za-z]{3}\z/'], 'happened_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'reference' => ['required', 'string', 'max:120'],
        ]);

        return $this->done(fn () => $this->collections->tell(order: $this->supply->order(orderId: $order), kind: $asked['kind'], collectedBy: $asked['collected_by'], amount: $asked['amount'], currency: strtoupper($asked['currency']), happenedOn: $asked['happened_on'], reference: $asked['reference'], adminId: $this->adminId()), translate('collection_was_kept'));
    }
}
