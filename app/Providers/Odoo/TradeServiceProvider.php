<?php

namespace App\Providers\Odoo;

use App\Models\Category;
use App\Models\Product;
use App\Models\ShippingAddress;
use App\Models\Supplier;
use App\Models\User as ShopUser;
use App\Services\Odoo\Trade\Catalogue\HearsCategories;
use App\Services\Odoo\Trade\Catalogue\HearsPackagings;
use App\Services\Odoo\Trade\Catalogue\HearsTemplates;
use App\Services\Odoo\Trade\Catalogue\HearsUnitBarcodes;
use App\Services\Odoo\Trade\Catalogue\HearsUnits;
use App\Services\Odoo\Trade\Catalogue\HearsVariants;
use App\Services\Odoo\Trade\Catalogue\TellsCatalogue;
use App\Services\Odoo\Trade\Partners\HearsPartners;
use App\Services\Odoo\Trade\Partners\TellsPartners;
use App\Services\Odoo\Trade\Prices\HearsPriceRules;
use App\Services\Odoo\Trade\Prices\HearsSalesPrices;
use App\Services\Odoo\Trade\Prices\TellsPrices;
use App\Services\Odoo\Trade\RecordsTradeEvents;
use App\Services\Odoo\Trade\TradeFinancialEvents;
use App\Services\Odoo\Trade\TradeWrites;
use App\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: catalogue, prices, customers and suppliers. */
class TradeServiceProvider extends ServiceProvider
{
    /** Units and categories come first: an article names both. */
    private const HEARS = [HearsUnits::class, HearsCategories::class, HearsTemplates::class, HearsVariants::class, HearsPackagings::class, HearsUnitBarcodes::class, HearsPriceRules::class, HearsSalesPrices::class, HearsPartners::class];

    private const TELLS = [TellsCatalogue::class, TellsPrices::class, TellsPartners::class];

    public function register(): void
    {
        $this->app->tag(self::HEARS, 'odoo.hears');
        $this->app->tag(self::TELLS, 'odoo.tells');
        $this->app->tag([TradeWrites::class], 'odoo.writes');
        $this->app->tag([TradeFinancialEvents::class], 'odoo.financial_events');
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/trade.php'));

        Product::saved(static fn (Product $product) => app(RecordsTradeEvents::class)->productSaved($product));
        Product::deleted(static fn (Product $product) => app(RecordsTradeEvents::class)->productDeleted($product));
        Category::updated(static fn (Category $category) => app(RecordsTradeEvents::class)->categorySaved($category));
        foreach ([ShopUser::class, User::class] as $customer) {
            $customer::saved(static fn (ShopUser|User $changed) => app(RecordsTradeEvents::class)->customerSaved($changed));
            $customer::deleted(static fn (ShopUser|User $gone) => app(RecordsTradeEvents::class)->customerDeleted($gone));
        }
        ShippingAddress::saved(static fn (ShippingAddress $address) => app(RecordsTradeEvents::class)->addressSaved($address));
        Supplier::saved(static fn (Supplier $supplier) => app(RecordsTradeEvents::class)->supplierSaved($supplier));
        Supplier::deleted(static fn (Supplier $supplier) => app(RecordsTradeEvents::class)->supplierDeleted($supplier));
    }
}
