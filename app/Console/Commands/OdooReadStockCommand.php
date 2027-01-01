<?php

namespace App\Console\Commands;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\StockAndOrders\Stock\FiguresFromOdoo;
use App\Services\Odoo\StockAndOrders\Stock\OfferOfOdooStock;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaces;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads every open shelf of Odoo whole. A shelf nothing moved on sends no word, and without this its figure would grow too old to sell from. What could not be read is offered again at
 * its age, so that a figure that became too old is not sold from although nobody was heard.
 */
class OdooReadStockCommand extends Command
{
    protected $signature = 'odoo:read-stock';

    protected $description = 'Read the balances of the shelves that Odoo counts';

    public function handle(StockPlaces $places): int
    {
        if (!$places->areInUse()) {
            return self::SUCCESS;
        }

        $isConnected = app()->bound(ReadsOdoo::class) && app()->bound(Scopes::class);
        $scopes = $isConnected ? collect(app(Scopes::class)->openFor(domain: OdooDomain::Stock))->keyBy('id') : collect();
        foreach ($places->open() as $place) {
            try {
                if ($scopes->has($place->scope_id)) {
                    $outcome = app(FiguresFromOdoo::class)->refresh(scope: $scopes[$place->scope_id], place: $place);
                    $this->line($place->location?->code . ': ' . json_encode($outcome));
                }
            } catch (Throwable $exception) {
                // One company's Odoo that does not answer keeps nobody else's shelf from being read.
                report($exception);
            }
            DB::table('inventory_location_balances')->where('location_id', $place->location_id)->whereNotNull('product_id')
                ->where('source_synced_at', '<', now()->subMinutes($place->longest_age_minutes))
                ->distinct()->pluck('product_id')->each(static fn (mixed $productId) => app(OfferOfOdooStock::class)->rewrite(productId: (int) $productId));
        }

        return self::SUCCESS;
    }
}
