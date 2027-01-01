<?php

namespace App\Services\Odoo\Documents\Invoicing;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\InvoiceIssuer;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\Data\LineTax;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DayOfAMarket;
use App\Services\Odoo\Documents\DocumentStep;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\OdooAnswer;
use App\Services\Odoo\Documents\Orders\OrdersOfAScope;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Documents\State\DocumentBook;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\InvoiceNumberAllocator;
use Illuminate\Support\Facades\DB;

/** One invoice for one sale. What Odoo made of the sales order is tied; only where there is none is one made, as a draft, and posted by a step of its own. */
class TellsInvoices implements TellsOdoo
{
    /** Asked again when the money comes in and when the goods are handed over: the first of the two makes the invoice, the second finds it. */
    public const HEARS = [RecordsMoney::MOVED, RecordsMoney::ASKED_AGAIN];

    public function __construct(
        private readonly OrdersOfAScope $orders,
        private readonly MoveLines $lines,
        private readonly InvoiceSteps $steps,
        private readonly CustomerThere $customers,
        private readonly DocumentWrites $writes,
        private readonly DocumentBook $book,
        private readonly LinkBook $links,
        private readonly PolicyBook $policies,
        private readonly InvoiceNumberAllocator $numbers,
        private readonly ShopOutbox $outbox,
        private readonly OpenChoices $openChoices,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Invoicing;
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
        if ($event->of->type !== 'order' || !$this->writes->isOpen(name: DocumentWrites::CREATE_INVOICE, scope: $scope)) {
            return;
        }

        $of = new LocalRef(type: 'order', id: $event->of->id);
        try {
            $order = $this->orders->of(scope: $scope, orderId: (int) $of->id);
            if ($order === null || !$order->isASale || !$this->isSince(scope: $scope, order: $order) || !$this->issuer(scope: $scope)->makesOneInOdoo()) {
                return;
            }
            $there = $this->standing(scope: $scope, of: $of, order: $order);
            if ($there === null) {
                yield $this->draftOf(scope: $scope, of: $of, order: $order);
                $there = $this->standing(scope: $scope, of: $of, order: $order);
            }
        } catch (DocumentWaits $because) {
            $this->book->waits(scope: $scope, kind: DocumentKind::Invoice, of: $of, because: $because, orderId: (int) $of->id);

            return;
        }

        if ($there === null) {
            return;
        }
        $document = $this->book->saw(scope: $scope, kind: DocumentKind::Invoice, of: $of, there: $there, told: $order->total, orderId: $order->id);
        if ($document->state !== DocumentState::Draft || !$this->writes->isOpen(name: DocumentWrites::POST_INVOICE, scope: $scope)) {
            return;
        }

        yield $this->steps->post(name: DocumentWrites::POST_INVOICE, domain: OdooDomain::Invoicing, scope: $scope, of: $of, draft: $there, total: $order->total, currency: $order->currency);

        $posted = $this->steps->read(scope: $scope, document: $there->ref);
        if ($posted !== null && $this->book->saw(scope: $scope, kind: DocumentKind::Invoice, of: $of, there: $posted, told: $order->total, orderId: $order->id)->state === DocumentState::Posted) {
            $this->outbox->record($this->isPosted(order: $order, event: $event));
        }
    }

    /** What waited for the invoice may go on: the money that pays it and the notes that correct it. */
    private function isPosted(PaidOrder $order, ShopEvent $event): ShopEvent
    {
        return new ShopEvent(
            domain: OdooDomain::Invoicing,
            name: 'invoice.posted',
            of: new LocalRef(type: 'order', id: (string) $order->id),
            storefrontCountry: $event->storefrontCountry,
            legalEntityId: $event->legalEntityId,
            channel: $event->channel,
        );
    }

    private function isSince(OdooScope $scope, PaidOrder $order): bool
    {
        $startsOn = $this->policies->startsOn($scope, OdooDomain::Invoicing);

        return $startsOn !== null && substr($order->placedAt, 0, 10) >= $startsOn;
    }

    private function issuer(OdooScope $scope): InvoiceIssuer
    {
        return InvoiceIssuer::tryFrom((string) $this->policies->setting($scope, OdooDomain::Invoicing, 'issuer')) ?? throw new DocumentWaits(reason: DocumentWaits::NO_ISSUER);
    }

    /** The invoice that stands there already: the tied one, or the one Odoo made of the sales order, which is tied now. */
    private function standing(OdooScope $scope, LocalRef $of, PaidOrder $order): ?RemoteRecord
    {
        $tied = $this->links->remoteOf($scope, $of, InvoiceSteps::MODEL);
        if ($tied !== null) {
            return $this->steps->read(scope: $scope, document: $tied);
        }
        $sale = $this->links->remoteOf($scope, $of, 'sale.order');
        if ($sale === null) {
            return null;
        }

        $found = $this->steps->search(scope: $scope, where: [
            ['move_type', '=', 'out_invoice'], ['state', '!=', 'cancel'], ['company_id', '=', $scope->companyId], ['invoice_line_ids.sale_line_ids.order_id', '=', $sale->id],
        ]);
        if (count($found) > 1) {
            throw new DocumentWaits(reason: DocumentWaits::MORE_THAN_ONE_THERE, about: implode(',', array_map(static fn (RemoteRecord $one): int => $one->ref->id, $found)));
        }
        if ($found === []) {
            return null;
        }
        $isTheSame = !$order->isSoldForTheSeller && OdooAnswer::money(record: $found[0], field: 'amount_total')?->equals($order->total) === true
            && OdooAnswer::id(record: $found[0], field: 'currency_id') === $this->steps->currency(scope: $scope, code: $order->currency);
        if (!$isTheSame) {
            throw new DocumentWaits(reason: DocumentWaits::DIFFERS_THERE, about: (string) $found[0]->ref->id);
        }
        $this->links->tie($scope, $of, $found[0]->ref, ['amount_total' => $order->total->toStorage()]);

        return $found[0];
    }

    private function draftOf(OdooScope $scope, LocalRef $of, PaidOrder $order): DocumentStep
    {
        $taxes = $this->lines->taxesOf(scope: $scope, order: $order);
        $number = $this->issuer(scope: $scope) === InvoiceIssuer::Shop ? $this->numbers->of((object) ['id' => $order->id]) : null;

        return $this->steps->draft(
            name: DocumentWrites::CREATE_INVOICE,
            domain: OdooDomain::Invoicing,
            scope: $scope,
            of: $of,
            type: $order->moveType(),
            total: $order->total,
            currency: $order->currency,
            values: [
                'partner_id' => $this->customers->of(scope: $scope, customerId: $order->customerId),
                'journal_id' => $this->steps->journal(scope: $scope, domain: OdooDomain::Invoicing, setting: 'sale_journal'),
                'invoice_date' => $this->dayOf(order: $order),
                'invoice_origin' => (string) $order->id,
                'invoice_line_ids' => [...$this->lines->of(scope: $scope, order: $order, amounts: array_map(
                    static fn (PaidLine $line): array => self::whole(line: $line, tax: $taxes[$line->line]),
                    $order->lines,
                ), areTiedToTheSale: true), ...$this->lines->discountsOfTheSale(scope: $scope, order: $order)],
            ] + MoveLines::positionOf(taxes: $taxes) + ($number === null ? [] : ['payment_reference' => $number]),
        );
    }

    /** @return array{line: PaidLine, quantity: int, net: Money, tax: Money, of: LineTax} */
    private static function whole(PaidLine $line, LineTax $tax): array
    {
        return ['line' => $line, 'quantity' => $line->quantity, 'net' => Money::of($tax->net), 'tax' => Money::of($tax->tax), 'of' => $tax];
    }

    /** The day of the shop's own number where it gave one, else the first of the two that made it a sale: its money or its goods. */
    private function dayOf(PaidOrder $order): string
    {
        $moments = array_filter([
            DB::table('order_payment_shares')->where('order_id', $order->id)->min('created_at'),
            DB::table('order_status_histories')->where('order_id', $order->id)->where('status', 'delivered')->min('created_at'),
        ]);
        $issued = $this->numbers->issuedAt((object) ['id' => $order->id]);

        return DayOfAMarket::of(moment: $issued?->toDateTimeString() ?? ($moments === [] ? $order->placedAt : min($moments)), country: $order->country);
    }
}
