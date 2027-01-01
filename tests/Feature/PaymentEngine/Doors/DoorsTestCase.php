<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Payments\PaymentMethodKind;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Http\Middleware\EnsureStorefrontMaySell;
use App\Http\Middleware\VerifyCsrfToken;
use App\Services\Payments\Engine\Contracts\ListsWaysToPay;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Payments\PaymentCurrencyTestCase;
use Tests\Support\BuildsPaymentRequestsTable;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\DrivesTheWebsitesPaymentPage;

/** A shop of several countries, one of them made up, whose payments are chosen by an engine that is made up as well. */
abstract class DoorsTestCase extends PaymentCurrencyTestCase
{
    use BuildsPaymentRequestsTable;
    use BuildsStorefrontCatalog;
    use DrivesTheWebsitesPaymentPage;

    /** A country, a currency and a gateway that stand nowhere in the shop's own code. */
    protected const NOWHERE = 'ZZ';

    protected const ITS_MONEY = 'ZZD';

    protected const ITS_GATEWAY = 'zigzag_pay';

    protected MadeUpEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aMultiCurrencyStore(activeCodes: ['SAR']);
        foreach (['AED' => 3.6725, 'EGP' => 48.5, 'SYP' => 110, self::ITS_MONEY => 2] as $code => $rate) {
            DB::table('currencies')->insert(['name' => $code, 'code' => $code, 'symbol' => $code, 'exchange_rate' => $rate, 'status' => 1]);
        }
        $this->buildTheWebPaymentPageWorld(gateways: ['paytabs', 'stripe']);
        $this->runStorefrontCountryMigration();

        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.AE.active' => true,
            'gcc.storefronts.countries.EG' => ['path' => 'eg', 'currency' => 'EGP', 'active' => true, 'name' => 'Egypt', 'timezone' => 'Africa/Cairo'],
            'gcc.storefronts.countries.SY' => ['path' => 'sy', 'currency' => 'SYP', 'active' => true, 'name' => 'Syria', 'timezone' => 'Asia/Damascus'],
            'gcc.storefronts.countries.' . self::NOWHERE => ['path' => 'zz', 'currency' => self::ITS_MONEY, 'active' => true, 'name' => 'Nowhere', 'timezone' => 'UTC'],
            'gcc.storefronts.currency.decimals' => [...(array) config('gcc.storefronts.currency.decimals'), 'EGP' => 2, 'SYP' => 2, self::ITS_MONEY => 3],
        ]);
        clearWebConfigCacheKeys();

        // Whether a market may sell at all is asked before any of this, and has tests of its own.
        $this->withoutMiddleware([
            EnsureStorefrontMaySell::class,
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, VerifyCsrfToken::class,
        ]);

        foreach (glob(database_path('migrations/2027_08_01_1002*.php')) as $migration) {
            (require $migration)->up();
        }
        $this->engine = (new MadeUpEngine())
            ->knows('stripe', 'Stripe', PaymentMethodKind::CARD)
            ->knows('paytabs', 'PayTabs', PaymentMethodKind::HOSTED_PAGE)
            ->knows(self::ITS_GATEWAY, 'Zigzag', PaymentMethodKind::HOSTED_PAGE)
            ->knows('cash', 'Cash', PaymentMethodKind::CASH_ON_DELIVERY);
    }

    protected function theEngineIsThere(): void
    {
        foreach ([ListsWaysToPay::class, RoutesPayments::class, PaymentConnectors::class, PaymentAttempts::class] as $contract) {
            $this->app->instance($contract, $this->engine);
        }
    }

    /** The basket holds a product of this market, or the page would have nothing to be paid. */
    protected function shopIn(string $market, string $address = self::PAYMENT_PAGE): void
    {
        $this->serveAsHttpRequest($address);
        if (!DB::table('products')->where('id', 1)->exists()) {
            DB::table('products')->insert(['id' => 1, 'name' => 'Paracetamol', 'added_by' => 'admin', 'user_id' => 1, 'unit_price' => 100, 'current_stock' => 10]);
        }
        DB::table('products')->where('id', 1)->update(['storefront_country' => $market]);
    }

    /** @return list<string> */
    protected function offeredOnThePageOf(string $market): array
    {
        $this->shopIn($market);

        return $this->theGatewaysOfferedOnThePage(storefront: $market);
    }
}
