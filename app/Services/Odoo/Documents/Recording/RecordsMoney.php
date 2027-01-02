<?php

namespace App\Services\Odoo\Documents\Recording;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\Installation;
use App\Services\Payments\WhatAPaymentCovered;
use App\Services\Storefront\OrderLegalEntitySnapshot;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Notes that the money of an order moved, in the transaction that moved it. Nobody is called here, and nothing is read while Odoo is off. */
class RecordsMoney
{
    public const MOVED = 'order.money_moved';

    public const ASKED_AGAIN = 'documents.asked_again';

    public function __construct(
        private readonly Installation $installation,
        private readonly MoneyOfAnOrder $money,
        private readonly OrderLegalEntitySnapshot $companies,
        private readonly ShopOutbox $outbox,
        private readonly ConcurrencyErrorDetector $deadlocks,
        private readonly WhatAPaymentCovered $covered,
    ) {
    }

    public function orderMoved(int|string|null $orderId): void
    {
        if ($orderId === null || !$this->installation->isOn()) {
            return;
        }
        try {
            $order = DB::table('orders')->where('id', $orderId)->first();
            $version = $order === null ? null : $this->money->version(order: $order);
            if ($version !== null) {
                $this->record(name: self::MOVED, order: $order, version: $version);
            }
        } catch (Throwable $failure) {
            // A deadlock has already taken the order back, so whoever writes it has to know. For anything else the sale goes on, and the hourly look finds it again.
            if ($this->deadlocks->causedByConcurrencyError($failure)) {
                throw $failure;
            }
            report($failure);
        }
    }

    /** Of every order the payment paid for. */
    public function paymentMoved(?string $paymentId): void
    {
        if ($paymentId === null || !$this->installation->isOn()) {
            return;
        }
        foreach ($this->covered->byThePayment(WhatAPaymentCovered::GATEWAY, $paymentId)->pluck('order_id') as $orderId) {
            $this->orderMoved(orderId: $orderId);
        }
    }

    /** The documents of an order are looked at once more, once for each version. Without one each time is a time of its own. */
    public function askAgain(int $orderId, ?string $version = null): void
    {
        $order = DB::table('orders')->where('id', $orderId)->first();
        if ($order !== null) {
            $this->record(name: self::ASKED_AGAIN, order: $order, version: $version ?? (string) Str::ulid());
        }
    }

    private function record(string $name, object $order, string $version): void
    {
        $this->outbox->record(new ShopEvent(
            domain: OdooDomain::Invoicing,
            name: $name,
            of: new LocalRef(type: 'order', id: (string) $order->id, version: $version),
            storefrontCountry: ($order->storefront_country ?? '') ?: null,
            legalEntityId: $this->companies->companyOf(orderId: $order->id),
        ));
    }
}
