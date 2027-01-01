<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\StockAndOrders\Holds\CentralHold;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use Illuminate\Database\QueryException;
use Throwable;

/** Notes that a sale moved, in the transaction that moved it. Nobody is called here, and nothing is read while Odoo is off. */
class RecordsSales
{
    public const MOVED = 'order.moved';

    public function __construct(private readonly Installation $installation, private readonly SalesOfTheShop $sales, private readonly ShopOutbox $outbox, private readonly CentralHold $holds)
    {
    }

    public function orderMoved(int|string $orderId): void
    {
        $this->note(fn (): LocalRef => $this->sales->refOfOrder($orderId));
    }

    public function channelOrderMoved(int|string $mappingId): void
    {
        $this->note(static fn (): LocalRef => Refs::channelOrder(id: $mappingId));
    }

    /** A sale that is there and whose lines are not all tied. The same `$look` is noted once, however often the sale is found. */
    public function linesWait(LocalRef $sale, string $look = 'lines'): void
    {
        $this->note(static fn (): LocalRef => $sale, versionEndsWith: '.' . $look);
    }

    /** @param callable(): LocalRef $nameOf */
    private function note(callable $nameOf, string $versionEndsWith = ''): void
    {
        if (!$this->installation->isOn()) {
            return;
        }
        try {
            $sale = $this->sales->read($nameOf());
            // An order is written before its lines, and is not a sale until it has them.
            if ($sale !== null && $sale->lines !== []) {
                $this->holds->becameTheOrder($sale);
                $this->outbox->record(new ShopEvent(
                    domain: OdooDomain::Sales, name: self::MOVED, of: new LocalRef(type: $sale->ref->type, id: $sale->ref->id, version: $sale->version() . $versionEndsWith),
                    orderedBy: $sale->subject(), storefrontCountry: $sale->country, legalEntityId: $sale->legalEntityId, channel: $sale->channel,
                ));
            }
        } catch (QueryException $failure) {
            // A deadlock has already taken the order back: whoever places it has to know.
            throw $failure;
        } catch (Throwable $failure) {
            // A sale of the shop does not fail for Odoo. The hourly look over the orders that moved finds it again.
            report($failure);
        }
    }
}
