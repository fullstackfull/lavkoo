<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Models\Odoo\TradePack;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;

/** The packs an article is bought, moved and scanned in, and the barcodes of variants: what a barcode stands for, and how many pieces are in it. */
final class Packs
{
    /** @param string $quantity how many of the product's own unit are in it, as decimal text */
    public function keep(OdooScope $scope, RemoteRef $remote, int $productId, string $line, string $name, ?string $barcode, string $quantity, bool $isActive): void
    {
        $key = ['scope_id' => $scope->id, 'model' => $remote->model, 'remote_id' => $remote->id];
        if ($barcode === null && $remote->model === OdooTemplates::VARIANT) {
            TradePack::where($key)->first()?->update(['is_active' => false]);

            return;
        }
        TradePack::updateOrCreate($key, ['product_id' => $productId, 'line' => $line, 'name' => mb_substr($name, 0, 191), 'barcode' => $barcode, 'quantity' => $quantity, 'is_active' => $isActive]);
    }

    /** What was scanned and how many pieces it stands for; null for a barcode nobody has, or that two have. @return array{of: LocalRef, quantity: string}|null */
    public function standsFor(OdooScope $scope, string $barcode): ?array
    {
        $packs = TradePack::where(['scope_id' => $scope->id, 'barcode' => $barcode, 'is_active' => true])->limit(2)->get();

        return $packs->count() !== 1 ? null : ['of' => TellsCatalogue::ref(productId: $packs[0]->product_id, line: $packs[0]->line), 'quantity' => Units::plain((string) $packs[0]->quantity)];
    }
}
