<?php

namespace App\Services\Odoo\StockAndOrders\Fulfilment;

use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\RemoteValue;

/** What a transfer of Odoo moves, in the numbers of our products. */
class MovesOfATransfer
{
    public function __construct(private readonly ReadsOdoo $odoo, private readonly LinkBook $links)
    {
    }

    /** @return list<array{product: int|null, variant: string, remote: int, asked: string, ready: string, to: int|null, returns: int|null}> without what was cancelled */
    public function of(OdooScope $scope, int $pickingId): array
    {
        $moves = [];
        $fields = ['product_id', 'product_qty', 'quantity', 'state', 'location_dest_id', 'origin_returned_move_id'];
        foreach ($this->odoo->all($scope, Refs::MOVE, [['picking_id', '=', $pickingId], ['state', '!=', 'cancel']], $fields) as $move) {
            $remote = (int) RemoteValue::id($move->values['product_id']);
            $product = $this->links->localOf($scope, new RemoteRef(model: Refs::PRODUCT, id: $remote), 'product');
            $moves[] = [
                'product' => $product === null ? null : (int) $product->id, 'variant' => $product->line ?? '', 'remote' => $remote,
                'asked' => (string) $move->values['product_qty'], 'ready' => (string) $move->values['quantity'],
                'to' => RemoteValue::id($move->values['location_dest_id']), 'returns' => RemoteValue::id($move->values['origin_returned_move_id']),
            ];
        }

        return $moves;
    }
}
