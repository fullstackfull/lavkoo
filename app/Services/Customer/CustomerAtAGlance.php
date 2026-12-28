<?php

namespace App\Services\Customer;

use App\Models\RefundRequest;
use App\Models\SupportTicket;
use App\Models\User;

/** What is read of a customer beside their list. Nothing here writes: whatever is changed about a customer is changed in their own file. */
final readonly class CustomerAtAGlance
{
    /** What {@see self::of()} reads of the customer, loaded with them. */
    public const RELATIONS = ['orders'];

    private const LAST = 4;

    public function __construct(private WhatACustomerHolds $holds)
    {
    }

    /** @return array<string, mixed> */
    public function of(User $customer): array
    {
        $tickets = SupportTicket::query()->where(['customer_id' => $customer['id'], 'status' => 'open'])->latest('id');

        return [
            'customer' => $customer,
            'bought' => WhatACustomerBought::of(orders: $customer->orders),
            'lastOrders' => $customer->orders->sortByDesc('id')->take(self::LAST),
            'returns' => RefundRequest::query()->where('customer_id', $customer['id'])->count(),
            'openTickets' => $tickets->clone()->count(),
            'lastTicket' => $tickets->first(['id', 'subject', 'created_at']),
            'holds' => $this->holds->of(customer: $customer),
        ];
    }
}
