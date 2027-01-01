<?php

namespace App\Services\Odoo\Documents\Dues;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Invoicing\InvoiceSteps;
use App\Services\Odoo\Documents\Payments\PaymentSteps;
use App\Services\Odoo\Documents\Payments\WritesPaymentsDown;
use App\Services\Odoo\Documents\Recording\RecordsDues;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Documents\State\DocumentBook;

/** Money a seller or a creator was paid, after it has left. It pays nobody: it writes down what two people agreed has happened. */
class TellsPayouts implements TellsOdoo
{
    public function __construct(
        private readonly DuesOfTheShop $dues,
        private readonly PartnerOfADue $partners,
        private readonly WritesPaymentsDown $payments,
        private readonly PaymentSteps $steps,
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
        return [RecordsDues::PAID, TellsDues::POSTED, RecordsMoney::ASKED_AGAIN];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        return $this->openChoices->holding(scope: $scope, domain: $this->domain(), event: $event, steps: $this->documentsOf(scope: $scope, event: $event));
    }

    private function documentsOf(OdooScope $scope, ShopEvent $event): iterable
    {
        $of = new LocalRef(type: $event->of->type, id: $event->of->id);
        $whose = $this->dues->partnerAndCompany(of: $of);
        if ($whose === null || $this->dues->payment(of: $of, partnerId: 0) === null || !$this->writes->isOpen(name: DocumentWrites::CREATE_PAYOUT, scope: $scope)) {
            return;
        }

        try {
            $movement = $this->dues->payment(of: $of, partnerId: $this->partners->of(scope: $scope, partner: $whose[0], legalEntityId: $whose[1]));
            if (!$this->payments->isSince(scope: $scope, day: $movement->day)) {
                return;
            }
            $payment = yield from $this->payments->writeDown(scope: $scope, movement: $movement);
            $bill = $payment === null ? null : $this->book->of(scope: $scope, kind: DocumentKind::CreatorStatement, of: $of);
            if ($bill?->state !== DocumentState::Posted || !$this->writes->isOpen(name: DocumentWrites::MATCH_PAYOUT, scope: $scope)) {
                return;
            }
            $step = $this->steps->match(
                name: DocumentWrites::MATCH_PAYOUT,
                scope: $scope,
                of: $of,
                payment: $payment,
                document: new RemoteRef(model: InvoiceSteps::MODEL, id: $bill->odoo_id),
                share: $movement->amount,
                currency: $movement->currency,
                isAllOfIt: true,
            );
            if ($step !== null) {
                yield $step;
            }
        } catch (DocumentWaits $because) {
            $this->book->waits(scope: $scope, kind: DocumentKind::Payout, of: $of, because: $because);
        }
    }
}
