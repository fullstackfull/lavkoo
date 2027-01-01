<?php

namespace App\Services\Odoo\StockAndOrders\Panel;

use App\Models\OdooSetAside;
use App\Models\OdooStockPlace;
use App\Services\AuditLogger;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\StockAndOrders\Orders\SaleInDoubt;
use App\Services\Odoo\StockAndOrders\Orders\SalesFromOdoo;
use App\Services\Odoo\StockAndOrders\Stock\FiguresFromOdoo;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use Illuminate\Support\Facades\DB;

/** What a person decides about a thing that was set aside. */
class SetAsideDesk
{
    public function __construct(
        private readonly Scopes $scopes,
        private readonly LinkBook $links,
        private readonly ReadsOdoo $odoo,
        private readonly SalesFromOdoo $sales,
        private readonly FiguresFromOdoo $figures,
        private readonly AuditLogger $audit,
    ) {
    }

    /** Seen, and it stays as it is. The same facts are not asked about again. */
    public function leave(OdooSetAside $aside, int $adminId): void
    {
        $this->decide($aside, OdooSetAside::LEFT, $adminId);
    }

    public static function mayBecomeAnOrder(OdooSetAside $aside): bool
    {
        return $aside->state === OdooSetAside::OPEN && str_starts_with($aside->subject, Refs::SALE . ':') && $aside->reason !== 'our_reference_not_tied';
    }

    /**
     * Makes the order of a marked sale of Odoo, from what Odoo says at this moment.
     *
     * @throws SaleInDoubt
     * @throws OdooStoppedHere
     */
    public function makeOrder(OdooSetAside $aside, int $adminId): int
    {
        $scope = $this->scopes->byId($aside->scope_id);
        $ref = new RemoteRef(model: Refs::SALE, id: (int) substr($aside->subject, strlen(Refs::SALE) + 1));
        $record = $scope === null ? null : $this->odoo->one($scope, $ref, $this->sales->fields($scope));
        if ($scope === null || $record === null || !$this->sales->isOfThisShop($scope, $record)) {
            throw new SaleInDoubt('not_of_this_shop_any_more');
        }

        $orderId = DB::transaction(function () use ($scope, $aside, $record, $adminId): int {
            $standing = OdooSetAside::query()->whereKey($aside->id)->lockForUpdate()->first();
            if ($standing === null || !self::mayBecomeAnOrder($standing) || $this->links->localOf($scope, $record->ref, 'order') !== null) {
                throw new SaleInDoubt('decided_already');
            }
            $orderId = $this->sales->makeOrder(scope: $scope, record: $record);
            $standing->facts = ['order' => $orderId] + ($standing->facts ?? []);
            $this->decide($standing, OdooSetAside::TAKEN, $adminId);

            return $orderId;
        });
        $this->readTheShelvesAgain($scope, $orderId);

        return $orderId;
    }

    /** The last figure may have been without this sale or with it. Until Odoo is asked again its units are left out of what is sold. */
    private function readTheShelvesAgain(OdooScope $scope, int $orderId): void
    {
        $products = DB::table('order_details')->where('order_id', $orderId)->distinct()->pluck('product_id')->map(intval(...))->all();
        foreach (OdooStockPlace::query()->where('scope_id', $scope->id)->get()->filter(static fn (OdooStockPlace $place): bool => $place->isOpen()) as $place) {
            try {
                $this->figures->refresh(scope: $scope, place: $place, productIds: $products);
            } catch (OdooStoppedHere) {
                return;    // the order stands, and the figures are read every ten minutes anyway
            }
        }
    }

    private function decide(OdooSetAside $aside, string $state, int $adminId): void
    {
        $aside->fill(['state' => $state, 'decided_by' => $adminId, 'decided_at' => now()])->save();
        $this->audit->record(action: 'odoo.set_aside_' . $state, subject: $aside, after: ['subject' => $aside->subject, 'reason' => $aside->reason]);
    }
}
