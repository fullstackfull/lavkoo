<?php

namespace App\Providers\Odoo;

use App\Models\ProviderFulfillment;
use App\Services\DirectSupply\ParcelsOfSuppliers;
use App\Services\DirectSupply\Support\SupplySwitches;
use App\Services\Odoo\Purchases\AskTheSupplierInOdoo;
use App\Services\Odoo\Purchases\BillsInOdoo;
use App\Services\Odoo\Purchases\DirectShipmentsInOdoo;
use App\Services\Odoo\Purchases\EventsOfPurchases;
use App\Services\Odoo\Purchases\PlaceThePurchaseInOdoo;
use App\Services\Odoo\Purchases\RequestsInOdoo;
use App\Services\Odoo\Purchases\SupplierBillsToMatch;
use App\Services\Odoo\Purchases\WriteTheBillInOdoo;
use App\Services\Odoo\Purchases\WritesOfPurchases;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: purchase orders, supplier bills and goods sent straight from the supplier. */
class PurchasesServiceProvider extends ServiceProvider
{
    private const TELLS_SOMETHING = ['status', 'provider_reference', 'tracking_number', 'submitted_at'];

    public function register(): void
    {
        $this->app->tag([AskTheSupplierInOdoo::class, PlaceThePurchaseInOdoo::class, WriteTheBillInOdoo::class], 'odoo.tells');
        $this->app->tag([WritesOfPurchases::class], 'odoo.writes');
        $this->app->tag([RequestsInOdoo::class, DirectShipmentsInOdoo::class, BillsInOdoo::class], 'odoo.hears');
        $this->app->tag([EventsOfPurchases::class], 'odoo.financial_events');
        $this->app->tag([SupplierBillsToMatch::class], 'odoo.matching');
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/purchases.php'));

        ProviderFulfillment::saved(static function (ProviderFulfillment $parcel): void {
            if (($parcel->wasRecentlyCreated || $parcel->wasChanged(self::TELLS_SOMETHING)) && SupplySwitches::isOn(SupplySwitches::PARCELS)) {
                // After the parcel stands, and never in its way: a request that cannot be written down is reported, and the parcel goes on.
                DB::afterCommit(static fn () => rescue(static fn () => app(ParcelsOfSuppliers::class)->read(parcel: $parcel->fresh())));
            }
        });
    }
}
