<?php

namespace App\Services\Odoo\Documents\Payments;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\Corrections\EventOfAnOrder;
use App\Services\Odoo\Documents\Corrections\GivenMoneyReader;
use App\Services\Odoo\Documents\Data\GivenMoney;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Orders\OrdersOfAScope;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Documents\State\DocumentBook;

/** Money that went back to a customer, once it has gone. It writes that down in Odoo and gives nothing back itself. */
class TellsRefunds implements TellsOdoo
{
    public const HEARS = [RecordsMoney::MOVED, 'credit_note.posted', RecordsMoney::ASKED_AGAIN];

    public function __construct(
        private readonly OrdersOfAScope $orders,
        private readonly GivenMoneyReader $given,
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
        $orderId = EventOfAnOrder::orderOf(event: $event);
        if ($orderId === null || !$this->writes->isOpen(name: DocumentWrites::CREATE_REFUND, scope: $scope)) {
            return;
        }

        try {
            $ticket = $this->orders->ticket(scope: $scope, orderId: $orderId);
            $isToldByItsDay = $ticket !== null && $this->orders->isToldByItsDay(scope: $scope, orderId: $orderId);
            $order = $isToldByItsDay ? $ticket : $this->orders->of(scope: $scope, orderId: $orderId);
        } catch (DocumentWaits $because) {
            $this->book->waits(scope: $scope, kind: DocumentKind::Refund, of: $event->of, because: $because, orderId: $orderId);

            return;
        }

        foreach ($order === null ? [] : $this->given->of(order: $order) as $one) {
            $of = $this->book->nameOfTheMoney(scope: $scope, given: $one);
            $reason = $this->book->isToldAs(scope: $scope, kind: DocumentKind::Refund, of: $of) ? null : self::whyNot(one: $one);
            if ($reason !== null) {
                $this->book->waits(scope: $scope, kind: DocumentKind::Refund, of: $of, because: new DocumentWaits(reason: $reason), orderId: $order->id);
                continue;
            }
            yield from $this->payments->steps(
                scope: $scope,
                order: $order,
                of: $of,
                type: PaymentSteps::GIVEN,
                amount: $one->amount,
                share: $one->amount,
                way: $one->way,
                moment: $one->givenAt,
                against: DocumentKind::CreditNote,
                counterpart: $one->ref,
                partnerOfAGuest: $isToldByItsDay,
            );
        }
    }

    private static function whyNot(GivenMoney $one): ?string
    {
        return match (true) {
            $one->because !== null => $one->because,
            !$one->isCarriedOut => DocumentWaits::REFUND_NOT_CARRIED_OUT,
            $one->way === null => DocumentWaits::WAY_NOT_KNOWN,
            default => null,
        };
    }
}
