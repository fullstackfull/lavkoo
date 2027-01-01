<?php

namespace App\Services\Odoo\Documents\Payments;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Models\OdooDocument;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Documents\Data\Movement;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DayOfAMarket;
use App\Services\Odoo\Documents\DocumentStep;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Invoicing\CustomerThere;
use App\Services\Odoo\Documents\Invoicing\InvoiceSteps;
use App\Services\Odoo\Documents\State\DocumentBook;
use App\Services\OperationalCosts\Support\Money;
use Generator;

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
        private readonly DocumentWrites $writes,
    ) {
    }

    /**
     * @param Money $amount all of the payment
     * @param Money $share what of it is of this document
     * @param DocumentKind $against the kind of document it is set against, which stands for `$counterpart` here
     * @param bool $partnerOfAGuest a ticket was told to the partner of guests, whoever bought
     */
    public function steps(OdooScope $scope, PaidOrder $order, LocalRef $of, string $type, Money $amount, Money $share, string $way, string $moment, DocumentKind $against, LocalRef $counterpart, bool $partnerOfAGuest = false): iterable
    {
        [$kind, $create, $post, $match] = $type === PaymentSteps::TAKEN
            ? [DocumentKind::Payment, DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT]
            : [DocumentKind::Refund, DocumentWrites::CREATE_REFUND, DocumentWrites::POST_REFUND, DocumentWrites::MATCH_REFUND];
        $day = DayOfAMarket::of(moment: $moment, country: $order->country);
        if (!$this->isSince(scope: $scope, day: $day)) {
            return;
        }

        try {
            $movement = new Movement(
                of: $of,
                kind: $kind,
                type: $type,
                partnerId: $this->customers->of(scope: $scope, customerId: $partnerOfAGuest ? null : $order->customerId),
                amount: $amount,
                currency: $order->currency,
                way: $way,
                day: $day,
                create: $create,
                post: $post,
                orderId: $order->id,
            );
        } catch (DocumentWaits $because) {
            $this->book->waits(scope: $scope, kind: $kind, of: $of, because: $because, orderId: $order->id);

            return;
        }

        yield from $this->writeAndMatch(scope: $scope, movement: $movement, match: $match, share: $share, against: $against, counterpart: $counterpart);
    }

    /** Made, posted and set against a document, each where its own switch is open. */
    public function writeAndMatch(OdooScope $scope, Movement $movement, string $match, Money $share, DocumentKind $against, LocalRef $counterpart): iterable
    {
        try {
            $payment = yield from $this->writeDown(scope: $scope, movement: $movement);
            $document = $payment === null ? null : $this->book->of(scope: $scope, kind: $against, of: $counterpart);
            if ($document?->state !== DocumentState::Posted || !$this->writes->isOpen(name: $match, scope: $scope)) {
                return;
            }
            $there = new RemoteRef(model: InvoiceSteps::MODEL, id: $document->odoo_id);
            $line = implode('.', array_filter([$movement->of->line, $counterpart->type, $counterpart->id]));
            $step = $this->steps->match(
                name: $match,
                scope: $scope,
                of: new LocalRef(type: $movement->of->type, id: $movement->of->id, line: $line),
                payment: $payment,
                document: $there,
                share: $share,
                currency: $movement->currency,
                isAllOfIt: $share->equals($movement->amount),
            );
            if ($step !== null) {
                yield $step;
            }
            $settled = $this->documents->read(scope: $scope, document: $there);
            if ($settled !== null) {
                $this->book->saw(scope: $scope, kind: $against, of: $counterpart, there: $settled, orderId: $movement->orderId);
            }
        } catch (DocumentWaits $because) {
            $this->book->waits(scope: $scope, kind: $movement->kind, of: $movement->of, because: $because, orderId: $movement->orderId);
        }
    }

    public function isSince(OdooScope $scope, string $day): bool
    {
        $startsOn = $this->policies->startsOn($scope, OdooDomain::Payments);

        return $startsOn !== null && $day >= $startsOn;
    }

    /**
     * Made once and posted, each where its own switch is open.
     *
     * @return Generator<int, DocumentStep, mixed, ?RemoteRecord> the payment as it stands in Odoo, once it is posted there
     */
    public function writeDown(OdooScope $scope, Movement $movement): Generator
    {
        $saw = fn (RemoteRecord $there): OdooDocument => $this->book->saw(scope: $scope, kind: $movement->kind, of: $movement->of, there: $there, told: $movement->amount, orderId: $movement->orderId);
        $ref = $this->links->remoteOf($scope, $movement->of, PaymentSteps::MODEL);
        if ($ref === null) {
            yield $this->steps->create(scope: $scope, movement: $movement, currencyId: $this->documents->currency(scope: $scope, code: $movement->currency));
            $ref = $this->links->remoteOf($scope, $movement->of, PaymentSteps::MODEL);
        }
        $payment = $ref === null ? null : $this->steps->read(scope: $scope, payment: $ref);
        if ($payment === null) {
            return null;
        }
        if ($saw($payment)->state === DocumentState::Draft && $this->writes->isOpen(name: $movement->post, scope: $scope)) {
            yield $this->steps->post(scope: $scope, movement: $movement, draft: $payment);
            $payment = $this->steps->read(scope: $scope, payment: $ref);
        }

        return $payment !== null && $saw($payment)->state === DocumentState::Posted ? $payment : null;
    }
}
