<?php

namespace App\Services\Odoo\Documents\Payments;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\Data\TakenMoney;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Orders\OrdersOfAScope;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Documents\State\DocumentBook;

/** Every payment that paid for an order, once each. One that paid for several orders is one payment there too, set against the invoice of each. */
class TellsPayments implements TellsOdoo
{
    public const HEARS = [RecordsMoney::MOVED, 'invoice.posted', RecordsMoney::ASKED_AGAIN];

    public function __construct(
        private readonly OrdersOfAScope $orders,
        private readonly TakenMoneyReader $taken,
        private readonly WritesPaymentsDown $payments,
        private readonly DocumentWrites $writes,
        private readonly DocumentBook $book,
        private readonly OpenChoices $openChoices,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Payments;
    }

    public function hears(): array
    {
        return self::HEARS;
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        return $this->openChoices->holding(scope: $scope, domain: $this->domain(), event: $event, steps: $this->documentsOf(scope: $scope, event: $event));
    }

    private function documentsOf(OdooScope $scope, ShopEvent $event): iterable
    {
        if ($event->of->type !== 'order' || !$this->writes->isOpen(name: DocumentWrites::CREATE_PAYMENT, scope: $scope)) {
            return;
        }

        $of = new LocalRef(type: 'order', id: $event->of->id);
        try {
            $order = $this->orders->of(scope: $scope, orderId: (int) $of->id);
            $taken = $order === null ? [] : $this->taken->of(order: $order);
        } catch (DocumentWaits $because) {
            $this->book->waits(scope: $scope, kind: DocumentKind::Payment, of: $of, because: $because, orderId: (int) $of->id);

            return;
        }

        foreach ($taken as $one) {
            $reason = self::whyNot(one: $one, currency: $order->currency);
            if ($reason !== null) {
                $this->book->waits(scope: $scope, kind: DocumentKind::Payment, of: $one->ref, because: new DocumentWaits(reason: $reason, about: $one->way), orderId: $order->id);
                continue;
            }
            yield from $this->payments->steps(
                scope: $scope,
                order: $order,
                of: $one->ref,
                type: PaymentSteps::TAKEN,
                amount: $one->amount,
                share: $one->ofTheOrder,
                way: $one->way,
                moment: $one->takenAt,
                against: DocumentKind::Invoice,
                counterpart: $of,
            );
        }
    }

    private static function whyNot(TakenMoney $one, string $currency): ?string
    {
        return match (true) {
            $one->amount === null => DocumentWaits::AUTHORISED_NOT_CAPTURED,
            $one->currency !== $currency => DocumentWaits::PAID_IN_ANOTHER_CURRENCY,
            default => null,
        };
    }
}
