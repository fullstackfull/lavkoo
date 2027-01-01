<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Odoo\Trade\HeardAgain;
use App\Services\Odoo\Trade\TradeDoor;

/** Ties an article and its variants to a product and its lines. The link is by number from then on, whatever happens to the codes. */
final readonly class TiesProducts
{
    public function __construct(private TradeDoor $door, private HeardAgain $again)
    {
    }

    /**
     * @param list<RemoteRecord> $variants
     * @param array<int, string> $lines the variant there => the line here
     * @param array<string, string|null> $agreed what both hold already
     */
    public function tie(OdooScope $scope, int $productId, RemoteRef $template, array $variants, array $lines, array $agreed = []): void
    {
        $this->door->links->tie(scope: $scope, local: TellsCatalogue::ref($productId), remote: $template, agreed: $agreed);
        foreach ($variants as $variant) {
            if (!isset($lines[$variant->ref->id])) {
                continue;
            }
            $line = $lines[$variant->ref->id];
            $held = $agreed === [] ? [] : [
                $line === '' ? 'code' : 'variant_sku' => RemoteValue::text(record: $variant, field: 'default_code'),
                'barcode' => RemoteValue::text(record: $variant, field: 'barcode'),
            ];
            $this->door->links->tie(scope: $scope, local: TellsCatalogue::ref(productId: $productId, line: $line), remote: $variant->ref, agreed: $held);
        }
        $this->again->article(scope: $scope, template: $template, variants: array_map(static fn (RemoteRecord $variant): int => $variant->ref->id, $variants));
    }
}
