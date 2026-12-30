<?php

namespace App\Services\Vendor;

use App\Models\Order;
use App\Services\Marketplace\SellerPermissionService;

/** The one step an order waits for from its shop, offered wherever the order is read. The page of the order offers the same ones, and the server asks everything again when it is taken. */
final class NextStepOfAParcel
{
    /** Whoever delivers an order takes it over the threshold: the later steps are the shop's only where it delivers itself. */
    private const STEPS = [
        'pending' => ['confirmed', 'confirm_the_order', false],
        'confirmed' => ['processing', 'start_packing', false],
        'processing' => ['out_for_delivery', 'hand_to_the_courier', true],
        'out_for_delivery' => ['delivered', 'mark_as_delivered', true],
    ];

    private ?bool $mayBeTaken = null;

    public function __construct(private readonly SellerPermissionService $permissions)
    {
    }

    /** @return array{status: string, words: string}|null null where the shop has nothing left to do, or whoever reads may not do it */
    public function of(Order $order): ?array
    {
        if (self::wasSoldOverTheCounter(order: $order)) {
            return $order['order_status'] === 'pending' && $this->mayBeTaken() ? ['status' => 'delivered', 'words' => translate('mark_as_delivered')] : null;
        }

        [$status, $words, $isOfTheShopThatDelivers] = self::STEPS[$order['order_status']] ?? [null, null, false];

        if ($status === null || !$this->mayBeTaken() || ($isOfTheShopThatDelivers && $order->shipping_responsibility !== 'sellerwise_shipping')) {
            return null;
        }

        return ['status' => $status, 'words' => translate($words)];
    }

    /** A till's sale that nobody ships: the customer stood there, so the shop that sold it says when it was handed over. */
    public static function wasSoldOverTheCounter(Order $order): bool
    {
        return $order['order_type'] === 'POS' && blank($order['shipping_responsibility']);
    }

    private function mayBeTaken(): bool
    {
        $staff = session('seller_staff_id');

        return $this->mayBeTaken ??= !$staff || $this->permissions->staffCan(staffId: $staff, permission: 'orders.manage');
    }
}
