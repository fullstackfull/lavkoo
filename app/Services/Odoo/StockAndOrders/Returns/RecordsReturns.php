<?php

namespace App\Services\Odoo\StockAndOrders\Returns;

use App\Enums\Odoo\OdooDomain;
use App\Models\ReturnShipment;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\StockAndOrders\Orders\SalesOfTheShop;
use App\Services\Odoo\StockAndOrders\Stock\OfferOfOdooStock;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaces;
use App\Services\Odoo\StockAndOrders\Support\BesideTheSale;
use Illuminate\Support\Facades\DB;

/** Goods that came back were counted and looked at. Money given back is no such thing and is never told as one. */
class RecordsReturns
{
    public const RECEIVED = 'return.received';

    public function __construct(
        private readonly Installation $installation,
        private readonly SalesOfTheShop $sales,
        private readonly ShopOutbox $outbox,
        private readonly StockPlaces $places,
        private readonly OfferOfOdooStock $offer,
        private readonly BesideTheSale $beside,
    ) {
    }

    public function received(ReturnShipment $return): void
    {
        $this->beside->try(fn () => $this->note(return: $return));
    }

    private function note(ReturnShipment $return): void
    {
        if (!$this->installation->isOn()) {
            return;
        }
        // The store put the units back on its own number. On a shelf that Odoo counts they are for sale once Odoo has them.
        if ($return->product_id !== null && $this->places->feeding($return->product_id) !== null) {
            DB::afterCommit(fn () => $this->beside->try(fn () => $this->offer->rewrite(productId: $return->product_id)));
        }
        $of = $this->sales->refOfOrder((int) $return->order_id);
        $sale = $this->sales->read($of);
        if ($sale !== null) {
            $this->outbox->record(new ShopEvent(
                domain: OdooDomain::Returns, name: self::RECEIVED, of: new LocalRef(type: 'return', id: (string) $return->id), orderedBy: $sale->subject(),
                storefrontCountry: $sale->country, legalEntityId: $sale->legalEntityId, channel: $sale->channel,
            ));
        }
    }
}
