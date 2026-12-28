<?php

namespace App\Services\Support;

use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\User;
use App\Services\Customer\CustomerAtAGlance;
use App\Services\Staff\StaffCountryScope;
use App\Utils\Helpers;
use Illuminate\Http\Request;

/** What stands beside a conversation about the person at its other end. The orders and the money are of the countries of the employee who reads, as in the person's own file. */
final readonly class WhatIsKnownOfWhoWrites
{
    private const LAST = 4;

    private const ON_THE_WAY = ['confirmed', 'processing', 'out_for_delivery'];

    public function __construct(private CustomerAtAGlance $customers, private StaffCountryScope $scope, private Request $request)
    {
    }

    /** @return array<string, mixed>|null */
    public function ofCustomer(?User $customer): ?array
    {
        if (!$customer) {
            return null;
        }
        $this->readForTheEmployee();

        return $this->customers->of(customer: $customer->loadMissing(CustomerAtAGlance::RELATIONS));
    }

    /** @return array<string, mixed>|null */
    public function ofDeliveryMan(?DeliveryMan $deliveryMan): ?array
    {
        if (!$deliveryMan) {
            return null;
        }
        $this->readForTheEmployee();
        $mayReadOrders = Helpers::module_permission_check('orders');
        $orders = Order::query()->where('delivery_man_id', $deliveryMan['id']);

        return [
            'deliveryMan' => $deliveryMan,
            'onTheWay' => $mayReadOrders ? $orders->clone()->whereIn('order_status', self::ON_THE_WAY)->count() : null,
            'delivered' => $mayReadOrders ? $orders->clone()->where('order_status', 'delivered')->count() : null,
            'lastOrders' => $mayReadOrders ? $orders->clone()->latest('id')->limit(self::LAST)->get() : collect(),
        ];
    }

    private function readForTheEmployee(): void
    {
        if ($this->scope->bind(request: $this->request, admin: auth('admin')->user()) !== null) {
            $this->scope->narrowTo(request: $this->request, subjects: [
                StaffCountryScope::SUBJECT_ORDERS, StaffCountryScope::SUBJECT_REFUNDS, StaffCountryScope::SUBJECT_WALLET_TRANSACTIONS, StaffCountryScope::SUBJECT_LOYALTY_TRANSACTIONS,
            ]);
        }
    }
}
