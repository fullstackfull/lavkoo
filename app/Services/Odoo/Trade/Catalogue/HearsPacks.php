<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\TradePack;
use App\Models\Product;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\HearsByPlan;
use App\Services\Odoo\Trade\Plan;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Odoo\Trade\TradeDoor;

/** Hears the packs of an article: `product.packaging` up to 18, and from 19 on `product.uom`, a barcode for a unit of an article. One class for each model, one judgement. */
abstract class HearsPacks extends HearsByPlan
{
    public function __construct(TradeDoor $door, private readonly Packs $packs, protected readonly Units $units)
    {
        parent::__construct(door: $door);
    }

    /** How many pieces of the shop are in the pack; null where that is no whole number. */
    abstract protected function piecesIn(OdooScope $scope, RemoteRecord $record, Product $product): ?string;

    abstract protected function nameOf(RemoteRecord $record): string;

    public function domain(): OdooDomain
    {
        return OdooDomain::Catalogue;
    }

    protected function plan(OdooScope $scope, RemoteRecord $record): Plan
    {
        $variant = RemoteValue::id(record: $record, field: 'product_id');
        $local = $variant === null ? null : $this->door->links->localOf(scope: $scope, remote: new RemoteRef(model: OdooTemplates::VARIANT, id: $variant), type: 'product');
        $product = $local === null ? null : Product::withoutGlobalScopes()->find($local->id);
        if ($product === null) {
            return Plan::nothing(InboundResult::OutOfScope);
        }
        $pieces = $this->piecesIn(scope: $scope, record: $record, product: $product);
        if ($pieces === null) {
            return $this->refuse(scope: $scope, record: $record, reason: 'the_pack_is_no_whole_number_of_pieces', label: trim($product->getRawOriginal('name') . ' ' . $this->nameOf($record)));
        }
        $facts = ['productId' => $product->id, 'line' => $local->line, 'name' => $this->nameOf($record), 'barcode' => RemoteValue::text(record: $record, field: 'barcode'), 'quantity' => $pieces];
        $known = TradePack::where(['scope_id' => $scope->id, 'model' => $record->ref->model, 'remote_id' => $record->ref->id])->first();
        $isTheSame = $known !== null && $known->is_active && $known->product_id === $product->id && $known->line === $local->line && $known->name === $facts['name']
            && $known->barcode === $facts['barcode'] && bccomp((string) $known->quantity, $pieces, 6) === 0;

        return $isTheSame
            ? Plan::nothing(InboundResult::Unchanged)
            : new Plan(result: $known === null ? InboundResult::Created : InboundResult::Updated, do: fn () => $this->packs->keep(...$facts, scope: $scope, remote: $record->ref, isActive: true));
    }
}
