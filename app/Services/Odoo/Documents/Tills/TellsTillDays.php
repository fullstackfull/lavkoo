<?php

namespace App\Services\Odoo\Documents\Tills;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\InvoiceIssuer;
use App\Enums\Odoo\OdooDomain;
use App\Models\OdooDocument;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DocumentStep;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Invoicing\CustomerThere;
use App\Services\Odoo\Documents\Invoicing\InvoiceSteps;
use App\Services\Odoo\Documents\Invoicing\MoveLines;
use App\Services\Odoo\Documents\Orders\OrdersOfAScope;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Documents\State\DocumentBook;
use App\Services\OperationalCosts\Support\Money;

/** The sales of a closed day of the tills as one invoice to the partner of guests, each line under the number of its ticket. */
class TellsTillDays implements TellsOdoo
{
    public const HEARS = [RecordsTillDays::CLOSED, RecordsMoney::ASKED_AGAIN];

    public const POSTED = 'till.posted';

    public function __construct(
        private readonly TillDays $days,
        private readonly MoveLines $lines,
        private readonly InvoiceSteps $steps,
        private readonly CustomerThere $customers,
        private readonly DocumentWrites $writes,
        private readonly DocumentBook $book,
        private readonly LinkBook $links,
        private readonly PolicyBook $policies,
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
        if ($event->of->type !== TillDays::TYPE || !$this->writes->isOpen(name: DocumentWrites::CREATE_TILL_INVOICE, scope: $scope)
            || $this->policies->setting($scope, OdooDomain::Invoicing, 'tills') !== OrdersOfAScope::BY_THE_SESSION) {
            return;
        }
        [$day, $currency] = explode('.', $event->of->id);
        $startsOn = $this->policies->startsOn($scope, OdooDomain::Invoicing);
        $issuer = InvoiceIssuer::tryFrom((string) $this->policies->setting($scope, OdooDomain::Invoicing, 'issuer'));
        if ($startsOn === null || $day < $startsOn || $issuer?->makesOneInOdoo() === false) {
            return;
        }
        foreach ($this->days->partsOf(scope: $scope, day: $day, currency: $currency) as $part) {
            try {
                if ($issuer === null) {
                    throw new DocumentWaits(reason: DocumentWaits::NO_ISSUER);
                }
                yield from $this->tell(scope: $scope, part: $part, day: $day, currency: $currency, event: $event);
            } catch (DocumentWaits $because) {
                $this->book->waits(scope: $scope, kind: DocumentKind::TillSession, of: $part, because: $because);
            }
        }
    }

    private function tell(OdooScope $scope, LocalRef $part, string $day, string $currency, ShopEvent $event): iterable
    {
        $total = $this->days->totalOf(scope: $scope, part: $part);
        $ref = $this->links->remoteOf($scope, $part, InvoiceSteps::MODEL);
        if ($ref === null) {
            yield $this->draftOf(scope: $scope, part: $part, day: $day, currency: $currency, total: $total);
            $ref = $this->links->remoteOf($scope, $part, InvoiceSteps::MODEL);
        }
        $there = $ref === null ? null : $this->steps->read(scope: $scope, document: $ref);
        if ($there === null) {
            return;
        }
        if ($this->book->saw(scope: $scope, kind: DocumentKind::TillSession, of: $part, there: $there, told: $total)->state !== DocumentState::Draft
            || !$this->writes->isOpen(name: DocumentWrites::POST_TILL_INVOICE, scope: $scope)) {
            return;
        }

        yield $this->steps->post(name: DocumentWrites::POST_TILL_INVOICE, domain: OdooDomain::Invoicing, scope: $scope, of: $part, draft: $there, total: $total, currency: $currency);

        $posted = $this->steps->read(scope: $scope, document: $ref);
        if ($posted !== null && $this->book->saw(scope: $scope, kind: DocumentKind::TillSession, of: $part, there: $posted, told: $total)->state === DocumentState::Posted) {
            $this->goOn(scope: $scope, part: $part, event: $event);
        }
    }

    /** What waited for it: the money of the day, and the notes of tickets whose goods came back before the day was told. */
    private function goOn(OdooScope $scope, LocalRef $part, ShopEvent $event): void
    {
        $orders = $this->days->ticketsOf(scope: $scope, part: $part)->pluck('order_id');
        $waiting = OdooDocument::query()->where('scope_id', $scope->id)->where('kind', DocumentKind::CreditNote)->whereNull('odoo_id')->whereIn('order_id', $orders)->distinct()->pluck('order_id');
        $events = [[self::POSTED, $part], ...$waiting->map(static fn (int $order): array => ['invoice.posted', new LocalRef(type: 'order', id: (string) $order)])];
        foreach ($events as [$name, $of]) {
            $this->outbox->record(new ShopEvent(
                domain: OdooDomain::Invoicing, name: $name, of: $of, storefrontCountry: $event->storefrontCountry, legalEntityId: $event->legalEntityId, channel: $event->channel,
            ));
        }
    }

    private function draftOf(OdooScope $scope, LocalRef $part, string $day, string $currency, Money $total): DocumentStep
    {
        $lines = [];
        foreach ($this->days->ordersOf(scope: $scope, part: $part) as $order) {
            array_push($lines, ...$this->linesOf(scope: $scope, order: $order));
        }

        return $this->steps->draft(
            name: DocumentWrites::CREATE_TILL_INVOICE,
            domain: OdooDomain::Invoicing,
            scope: $scope,
            of: $part,
            type: 'out_invoice',
            total: $total,
            currency: $currency,
            values: [
                'partner_id' => $this->customers->of(scope: $scope, customerId: null),
                'journal_id' => $this->steps->journal(scope: $scope, domain: OdooDomain::Invoicing, setting: 'sale_journal'),
                'invoice_date' => $day,
                'invoice_origin' => $part->id,
                'invoice_line_ids' => $lines,
            ],
        );
    }

    /** @return list<array{0: int, 1: int, 2: array<string, mixed>}> */
    private function linesOf(OdooScope $scope, PaidOrder $order): array
    {
        $taxes = $this->lines->taxesOf(scope: $scope, order: $order);
        $amounts = array_map(static fn (PaidLine $line): array => [
            'line' => $line, 'quantity' => $line->quantity, 'net' => Money::of($taxes[$line->line]->net), 'tax' => Money::of($taxes[$line->line]->tax), 'of' => $taxes[$line->line],
        ], $order->lines);

        return array_map(
            static fn (array $command): array => [0, 0, ['name' => trim("{$order->id} " . ($command[2]['name'] ?? ''))] + $command[2]],
            [...$this->lines->of(scope: $scope, order: $order, amounts: $amounts, areTiedToTheSale: true), ...$this->lines->discountsOfTheSale(scope: $scope, order: $order)],
        );
    }
}
