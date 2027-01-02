<?php

namespace App\Services\Odoo\Documents\Tills;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Models\Odoo\OdooScopeRow;
use App\Models\OdooDocument;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\Orders\OrdersOfAScope;
use App\Services\Odoo\Documents\State\DocumentBook;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The tickets of a closed day of the tills, told in one document. The shop keeps no session of a counter, so the day of the market and the currency are what a session is.
 *
 * A ticket is given its place before anything is sent, and keeps it: what arrives later, from a till that was without a line, goes into a next part of the same day.
 */
class TillDays
{
    public const TYPE = 'till_day';

    private const ORDER = 'order';

    public function __construct(
        private readonly TicketsOfADay $tickets,
        private readonly OrdersOfAScope $orders,
        private readonly DocumentBook $book,
    ) {
    }

    /** @return list<LocalRef> every part of the day, oldest first */
    public function partsOf(OdooScope $scope, string $day, string $currency): array
    {
        return DB::transaction(function () use ($scope, $day, $currency): array {
            OdooScopeRow::query()->whereKey($scope->id)->lockForUpdate()->first();
            $parts = $this->ticketRows(scope: $scope)->where('reference', 'like', "{$day}.{$currency}.%")->distinct()->pluck('reference')->sort(SORT_NATURAL)->values();
            $next = "{$day}.{$currency}." . ($parts->count() + 1);
            $isThereMore = false;
            foreach ($this->tickets->idsOf(country: $scope->storefrontCountry, legalEntityId: $scope->legalEntityId, day: $day, currency: $currency) as $orderId) {
                $isThereMore = $this->place(scope: $scope, orderId: $orderId, part: $next) || $isThereMore;
            }

            return ($isThereMore ? $parts->push($next) : $parts)->map(static fn (string $id): LocalRef => new LocalRef(type: self::TYPE, id: $id))->values()->all();
        });
    }

    /** @return Collection<int, OdooDocument> */
    public function ticketsOf(OdooScope $scope, LocalRef $part): Collection
    {
        return $this->ticketRows(scope: $scope)->where('reference', $part->id)->orderBy('order_id')->get();
    }

    /**
     * Each ticket as it stands now. One that no longer comes to what it was told at is a question for a person.
     *
     * @return list<PaidOrder>
     */
    public function ordersOf(OdooScope $scope, LocalRef $part): array
    {
        return $this->ticketsOf(scope: $scope, part: $part)->map(function (OdooDocument $ticket) use ($scope): PaidOrder {
            $order = $this->orders->ticket(scope: $scope, orderId: $ticket->order_id);
            if ($order === null || !$order->isASale || !$order->total->equals($ticket->amount_told)) {
                throw new DocumentWaits(reason: DocumentWaits::EDITED_AFTER_THE_INVOICE, about: (string) $ticket->order_id);
            }

            return $order;
        })->all();
    }

    public function totalOf(OdooScope $scope, LocalRef $part): Money
    {
        return Money::sum($this->ticketsOf(scope: $scope, part: $part)->map(static fn (OdooDocument $ticket): Money => Money::of($ticket->amount_told))->all());
    }

    /** What the tickets come to as they stand now. One that was changed since it was told is seen here. */
    public function standsAt(OdooScope $scope, LocalRef $part): Money
    {
        return Money::sum($this->ticketsOf(scope: $scope, part: $part)->map(function (OdooDocument $ticket) use ($scope): Money {
            $order = $this->orders->ticket(scope: $scope, orderId: $ticket->order_id);

            return $order?->isASale === true ? $order->total : Money::zero();
        })->all());
    }

    /** The document a ticket was told in. */
    public function invoiceOf(OdooScope $scope, int $orderId): ?OdooDocument
    {
        $part = $this->ticketRows(scope: $scope)->where('order_id', $orderId)->value('reference');

        return $part === null ? null : $this->book->of(scope: $scope, kind: DocumentKind::TillSession, of: new LocalRef(type: self::TYPE, id: $part));
    }

    private function place(OdooScope $scope, int $orderId, string $part): bool
    {
        if (OdooDocument::query()->where('scope_id', $scope->id)->where('order_id', $orderId)
            ->where(static fn ($told) => $told->where('kind', DocumentKind::TillTicket)->orWhere(static fn ($own) => $own->where('kind', DocumentKind::Invoice)->whereNotNull('odoo_id')))->exists()) {
            return false;
        }
        $of = new LocalRef(type: self::ORDER, id: (string) $orderId);
        try {
            $order = $this->orders->ticket(scope: $scope, orderId: $orderId);
            if ($order?->isASale === true && $order->isSoldForTheSeller) {
                throw new DocumentWaits(reason: DocumentWaits::TICKET_OF_A_SELLER);
            }
        } catch (DocumentWaits $because) {
            $this->book->waits(scope: $scope, kind: DocumentKind::Invoice, of: $of, because: $because, orderId: $orderId);

            return false;
        }
        if ($order === null || !$order->isASale) {
            return false;
        }
        OdooDocument::query()->where('scope_id', $scope->id)->where(['kind' => DocumentKind::Invoice->value, 'order_id' => $orderId])->whereNull('odoo_id')->delete();
        $this->book->places(scope: $scope, order: $order, part: $part);

        return true;
    }

    private function ticketRows(OdooScope $scope): mixed
    {
        return OdooDocument::query()->where('scope_id', $scope->id)->where('kind', DocumentKind::TillTicket)->where('state', '!=', DocumentState::Cancelled);
    }
}
