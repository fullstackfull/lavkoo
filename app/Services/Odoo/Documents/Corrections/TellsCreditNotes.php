<?php

namespace App\Services\Odoo\Documents\Corrections;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Models\OdooDocument;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\Data\GivenMoney;
use App\Services\Odoo\Documents\Data\LineTax;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DayOfAMarket;
use App\Services\Odoo\Documents\DocumentStep;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Invoicing\CustomerThere;
use App\Services\Odoo\Documents\Invoicing\InvoiceSteps;
use App\Services\Odoo\Documents\Invoicing\MoveLines;
use App\Services\Odoo\Documents\OdooAnswer;
use App\Services\Odoo\Documents\Orders\OrdersOfAScope;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Documents\State\DocumentBook;
use App\Services\Odoo\Documents\Tills\TillDays;
use App\Services\OperationalCosts\Support\Money;

/**
 * One credit note for each time money of an invoiced order was given back. It corrects the invoice and nothing else: the goods come back by the return and the
 * money goes back by the refund, each told by itself.
 */
class TellsCreditNotes implements TellsOdoo
{
    public const HEARS = [RecordsMoney::MOVED, 'invoice.posted', RecordsMoney::ASKED_AGAIN];

    private const TYPE = 'out_refund';

    public function __construct(
        private readonly OrdersOfAScope $orders,
        private readonly TillDays $days,
        private readonly GivenMoneyReader $given,
        private readonly CreditedLines $credited,
        private readonly MoveLines $lines,
        private readonly InvoiceSteps $steps,
        private readonly CustomerThere $customers,
        private readonly DocumentWrites $writes,
        private readonly DocumentBook $book,
        private readonly LinkBook $links,
        private readonly PolicyBook $policies,
        private readonly ShopOutbox $outbox,
        private readonly NamesReferences $references,
        private readonly OpenChoices $openChoices,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Returns;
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
        if ($orderId === null || !$this->writes->isOpen(name: DocumentWrites::CREATE_CREDIT_NOTE, scope: $scope)) {
            return;
        }
        $invoice = $this->book->of(scope: $scope, kind: DocumentKind::Invoice, of: new LocalRef(type: 'order', id: (string) $orderId));
        try {
            $ticket = $invoice === null ? $this->orders->ticket(scope: $scope, orderId: $orderId) : null;
            $isToldByItsDay = $ticket !== null && $this->orders->isToldByItsDay(scope: $scope, orderId: $orderId);
            $invoice ??= $isToldByItsDay ? $this->days->invoiceOf(scope: $scope, orderId: $orderId) : null;
            // An order that never came to an invoice has nothing to correct. A ticket comes to one when its day is over.
            if ($invoice === null && !$isToldByItsDay) {
                return;
            }
            $order = $isToldByItsDay ? $ticket : $this->orders->of(scope: $scope, orderId: $orderId);
        } catch (DocumentWaits) {
            return;
        }
        $given = $order === null ? [] : array_values(array_filter($this->given->of(order: $order), static fn (GivenMoney $one): bool => $one->correctsTheInvoice()));
        foreach ($given as $one) {
            if ($this->isSince(scope: $scope, order: $order, given: $one)) {
                yield from $this->stepsOf(scope: $scope, order: $order, invoice: $invoice, given: $given, one: $one, event: $event);
            }
        }
    }

    /** @param list<GivenMoney> $given */
    private function stepsOf(OdooScope $scope, PaidOrder $order, ?OdooDocument $invoice, array $given, GivenMoney $one, ShopEvent $event): iterable
    {
        try {
            $this->refuseWithoutItsInvoice(scope: $scope, order: $order, invoice: $invoice);
            $amounts = $this->credited->of(order: $order, given: $given, wanted: $one, taxes: $this->lines->taxesOf(scope: $scope, order: $order));
            $total = Money::sum(array_map(static fn (array $amount): Money => $amount['net']->plus($amount['tax']), $amounts));
            $there = $this->standing(scope: $scope, invoice: $invoice, given: $given, one: $one, total: $total);
            if ($there === null) {
                yield $this->draftOf(scope: $scope, order: $order, invoice: $invoice, amounts: $amounts, total: $total, one: $one);
                $there = $this->standing(scope: $scope, invoice: $invoice, given: $given, one: $one, total: $total);
            }
        } catch (DocumentWaits $because) {
            $this->book->waits(scope: $scope, kind: DocumentKind::CreditNote, of: $one->ref, because: $because, orderId: $order->id);

            return;
        }

        if ($there === null) {
            return;
        }
        $document = $this->book->saw(scope: $scope, kind: DocumentKind::CreditNote, of: $one->ref, there: $there, told: $total, orderId: $order->id);
        if ($document->state !== DocumentState::Draft || !$this->writes->isOpen(name: DocumentWrites::POST_CREDIT_NOTE, scope: $scope)) {
            return;
        }

        yield $this->steps->post(name: DocumentWrites::POST_CREDIT_NOTE, domain: OdooDomain::Returns, scope: $scope, of: $one->ref, draft: $there, total: $total, currency: $order->currency);

        $posted = $this->steps->read(scope: $scope, document: $there->ref);
        if ($posted !== null && $this->book->saw(scope: $scope, kind: DocumentKind::CreditNote, of: $one->ref, there: $posted, told: $total, orderId: $order->id)->state === DocumentState::Posted) {
            $this->outbox->record(new ShopEvent(
                domain: OdooDomain::Returns,
                name: 'credit_note.posted',
                of: $one->ref,
                storefrontCountry: $event->storefrontCountry,
                legalEntityId: $event->legalEntityId,
                channel: $event->channel,
            ));
        }
    }

    private function refuseWithoutItsInvoice(OdooScope $scope, PaidOrder $order, ?OdooDocument $invoice): void
    {
        if ($invoice === null || $invoice->state === DocumentState::Waiting || $invoice->state === DocumentState::Draft || $invoice->odoo_id === null) {
            throw new DocumentWaits(reason: DocumentWaits::INVOICE_NOT_POSTED);
        }
        $told = self::isOfADay(invoice: $invoice) ? $this->book->of(scope: $scope, kind: DocumentKind::TillTicket, of: new LocalRef(type: 'order', id: (string) $order->id))?->amount_told : $invoice->amount_total;
        if ($invoice->state !== DocumentState::Posted || $told === null || !Money::of($told)->equals($order->total)) {
            throw new DocumentWaits(reason: DocumentWaits::EDITED_AFTER_THE_INVOICE, about: (string) $invoice->number);
        }
    }

    /**
     * The tied note, the one an earlier attempt left behind, or one a person made of the same invoice for the same amount.
     *
     * @param list<GivenMoney> $given
     */
    private function standing(OdooScope $scope, OdooDocument $invoice, array $given, GivenMoney $one, Money $total): ?RemoteRecord
    {
        $tied = $this->links->remoteOf($scope, $one->ref, InvoiceSteps::MODEL);
        if ($tied !== null) {
            return $this->steps->read(scope: $scope, document: $tied);
        }

        $free = array_values(array_filter(
            $this->steps->search(scope: $scope, where: [
                ['move_type', '=', self::TYPE], ['state', '!=', 'cancel'], ['company_id', '=', $scope->companyId], ['reversed_entry_id', '=', $invoice->odoo_id],
            ]),
            fn (RemoteRecord $note): bool => $this->links->localOf($scope, $note->ref, 'refund') === null && $this->links->localOf($scope, $note->ref, 'cancellation') === null,
        ));
        $reference = $this->references->referenceOf($scope, $one->ref);
        $ours = array_values(array_filter($free, static fn (RemoteRecord $note): bool => OdooAnswer::text(record: $note, field: 'ref') === $reference));
        // Of a day other tickets have notes too, so only the reference says whose one is.
        $candidates = $ours === [] && !self::isOfADay(invoice: $invoice) ? $this->madeByHand(notes: $free, scope: $scope, given: $given) : $ours;
        if ($candidates === []) {
            return null;
        }
        $same = array_values(array_filter($candidates, static fn (RemoteRecord $note): bool => OdooAnswer::money(record: $note, field: 'amount_total')?->equals($total) === true));
        if (count($same) !== 1) {
            throw new DocumentWaits(reason: $same === [] ? DocumentWaits::DIFFERS_THERE : DocumentWaits::MORE_THAN_ONE_THERE, about: (string) $candidates[0]->ref->id);
        }
        $this->links->tie($scope, $one->ref, $same[0]->ref, ['amount_total' => $total->toStorage()]);

        return $same[0];
    }

    /**
     * A note that carries the reference of another refund of ours belongs to that one.
     *
     * @param list<RemoteRecord> $notes
     * @param list<GivenMoney> $given
     * @return list<RemoteRecord>
     */
    private function madeByHand(array $notes, OdooScope $scope, array $given): array
    {
        $ours = array_map(fn (GivenMoney $one): string => $this->references->referenceOf($scope, $one->ref), $given);

        return array_values(array_filter($notes, static fn (RemoteRecord $note): bool => !in_array(OdooAnswer::text(record: $note, field: 'ref'), $ours, true)));
    }

    /** @param list<array{line: PaidLine, quantity: int, net: Money, tax: Money, of: LineTax}> $amounts */
    private function draftOf(OdooScope $scope, PaidOrder $order, OdooDocument $invoice, array $amounts, Money $total, GivenMoney $one): DocumentStep
    {
        $hasItsOwnJournal = (int) $this->policies->setting($scope, OdooDomain::Returns, 'credit_note_journal') > 0;

        return $this->steps->draft(
            name: DocumentWrites::CREATE_CREDIT_NOTE,
            domain: OdooDomain::Returns,
            scope: $scope,
            of: $one->ref,
            type: self::TYPE,
            total: $total,
            currency: $order->currency,
            values: [
                'partner_id' => $this->customers->of(scope: $scope, customerId: self::isOfADay(invoice: $invoice) ? null : $order->customerId),
                'journal_id' => $hasItsOwnJournal
                    ? $this->steps->journal(scope: $scope, domain: OdooDomain::Returns, setting: 'credit_note_journal')
                    : $this->steps->journal(scope: $scope, domain: OdooDomain::Invoicing, setting: 'sale_journal'),
                'invoice_date' => DayOfAMarket::of(moment: $one->givenAt, country: $order->country),
                'invoice_origin' => (string) $order->id,
                'reversed_entry_id' => $invoice->odoo_id,
                'invoice_line_ids' => $this->lines->of(scope: $scope, order: $order, amounts: $amounts, areTiedToTheSale: true),
            ] + MoveLines::positionOf(taxes: array_column($amounts, 'of')),
        );
    }

    private static function isOfADay(OdooDocument $invoice): bool
    {
        return $invoice->kind === DocumentKind::TillSession;
    }

    private function isSince(OdooScope $scope, PaidOrder $order, GivenMoney $given): bool
    {
        $startsOn = $this->policies->startsOn($scope, OdooDomain::Returns);

        return $startsOn !== null && DayOfAMarket::of(moment: $given->givenAt, country: $order->country) >= $startsOn;
    }
}
