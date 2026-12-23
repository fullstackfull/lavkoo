<?php

namespace Tests\Support;

use App\Enums\Fulfillment\ProviderCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Gives the goods of a test a carrier that takes them out of Saudi Arabia: goods with none stay at home (m:688). */
trait NamesACarrierAcrossTheBorder
{
    protected function aCarrierTakesTheGoodsTo(string $destination): void
    {
        if (!Schema::hasTable('provider_fulfillment_items')) {
            (require database_path('migrations/2026_11_05_100000_create_provider_fulfillment_tables.php'))->up();
        }
        if (!Schema::hasColumn('products', 'fulfillment_provider')) {
            (require database_path('migrations/2026_11_05_100100_add_fulfillment_provider_to_products_table.php'))->up();
        }
        DB::table('products')->update(['fulfillment_provider' => ProviderCode::TorodPoint->value]);
        config([
            'fulfillment.providers.torod_point.routes' => ['SA:SA', "SA:{$destination}"],
            'fulfillment.providers.torod_point.cash_on_delivery_routes' => ['SA:SA', "SA:{$destination}"],
        ]);
    }
}
