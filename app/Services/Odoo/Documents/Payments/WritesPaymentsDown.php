<?php

namespace App\Services\Odoo\Documents\Payments;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DayOfAMarket;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\Invoicing\CustomerThere;
use App\Services\Odoo\Documents\Invoicing\InvoiceSteps;
use App\Services\Odoo\Documents\State\DocumentBook;
use App\Services\OperationalCosts\Support\Money;

/** The way of one payment, in or out: made once, posted, and set against its document as soon as that is posted. */
class WritesPaymentsDown
{
    public function __construct(
        private readonly PaymentSteps $steps,
        private readonly InvoiceSteps $documents,
        private readonly CustomerThere $customers,
        private readonly DocumentBook $book,
        private readonly LinkBook $links,
        private readonly PolicyBook $policies,
    ) {
    }

    /**
     * @param Money $amount all of the payment
     * @param Money $share what of it is of this document
     * @param DocumentKind $against the kind of document it is set against, which stands for `$counterpart` here
     */
    public function steps(OdooScope $scope, PaidOrder $order, LocalRef $of, string $type, Money $amount, Money $share, string $way, string $moment, DocumentKind $against, LocalRef $counterpart): iterable
    {
        [$kind, $word] = $type === PaymentSteps::TAKEN ? [DocumentKind::Payment, 'payment'] : [DocumentKind::Refund, 'refund'];
        $day = DayOfAMarket::of(moment: $moment, country: $order->country);
        $startsOn = $this->policies->startsOn($scope, OdooDomain::Payments);
        if ($startsOn === null || $day < $startsOn) {
            return;
        }

        try {
            $ref = $this->links->remoteOf($scope, $of, PaymentSteps::MODEL);
            if ($ref === null) {
                yield $this->steps->create(
                    name: "payments.create_{$word}",
                    scope: $scope,
                    of: $of,
                    type: $type,
                    partnerId: $this->customers->of(scope: $scope, customerId: $order->customerId),
                    amount: $amount,
                    currencyId: $this->documents->currency(scope: $scope, code: $order->currency),
                    day: $day,
                    way: $way,
                );
                $ref = $this->links->remoteOf($scope, $of, PaymentSteps::MODEL);
            }
            $payment = $ref === null ? null : $this->steps->read(scope: $scope, payment: $ref);
            if ($payment === null) {
                return;
            }
            if ($this->book->saw(scope: $scope, kind: $kind, of: $of, there: $payment, told: $amount, orderId: $order->id)->state === DocumentState::Draft) {
                yield $this->steps->post(name: "payments.post_{$word}", scope: $scope, of: $of, draft: $payment);
                $payment = $this->steps->read(scope: $scope, payment: $ref);
            }
            if ($payment === null || $this->book->saw(scope: $scope, kind: $kind, of: $of, there: $payment, told: $amount, orderId: $order->id)->state !== DocumentState::Posted) {
                return;
            }

            $document = $this->book->of(scope: $scope, kind: $against, of: $counterpart);
            if ($document?->state !== DocumentState::Posted) {
                return;
            }
            $match = $this->steps->match(
                name: "payments.match_{$word}",
                scope: $scope,
                of: $counterpart,
                payment: $payment,
                document: new RemoteRef(model: InvoiceSteps::MODEL, id: $document->odoo_id),
                share: $share,
                isAllOfIt: $share->equals($amount),
            );
            if ($match !== null) {
                yield $match;
            }
            $settled = $this->documents->read(scope: $scope, document: new RemoteRef(model: InvoiceSteps::MODEL, id: $document->odoo_id));
            if ($settled !== null) {
                $this->book->saw(scope: $scope, kind: $against, of: $counterpart, there: $settled, orderId: $order->id);
            }
        } catch (DocumentWaits $because) {
            $this->book->waits(scope: $scope, kind: $kind, of: $of, because: $because, orderId: $order->id);
        }
    }
}
