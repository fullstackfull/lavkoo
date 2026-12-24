<?php

namespace Tests\Support;

use App\Models\PaymentRoutingRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * The world the WEBSITE's payment page needs, and the list it was handed.
 *
 * Extracted from `ARoutingRuleTakesAGatewayOffTheWebPaymentPageTest` when a second class had to drive the same page for a different
 * question (the routing rules are D2-06; what a market can actually COLLECT with is D:500 and D2-05). The page is assembled from the
 * installed theme, a gateway table that lives in the SQL dump rather than in a migration, and four settings the controller reads before it
 * reaches the gateway list -- so a second copy of that assembly would be a second thing to keep in step with the controller.
 *
 * **What the figure read is**: `payment_gateways_list`, the collection the payment view iterates. The template itself is not compiled
 * (`RendersNoViews`), and that is a stated limit: the markup is a theme's business and the two themes of this platform print this list
 * differently, so what must hold of BOTH is that a gateway nobody may use is not in the list they are given.
 */
trait DrivesTheWebsitesPaymentPage
{
    use RendersNoViews;

    /** The website's payment page. */
    protected const PAYMENT_PAGE = '/checkout-payment';

    /** In the default gateway list and switched on below. */
    protected const GATEWAY = 'paytabs';

    /** The other switched-on gateway, so a rule naming one is seen to leave the other on the page. */
    protected const OTHER_GATEWAY = 'stripe';

    /** @param list<string> $gateways the gateways to switch on, in the order the page should offer them */
    protected function buildTheWebPaymentPageWorld(array $gateways = [self::GATEWAY, self::OTHER_GATEWAY]): void
    {
        $this->theGatewaysThePlatformOffers($gateways);
        $this->theRoutingRulesTable();
        $this->theSettingsThePaymentPageReads();
        $this->theInstalledTheme();
        $this->renderNoViews();
    }

    /**
     * The theme the website runs on, registered the way `ThemeServiceProvider` registers it.
     *
     * That provider does NOTHING while the application is running in the console, and a PHPUnit process is running in
     * the console -- so the theme's view path and `VIEW_FILE_NAMES` are both absent, and the payment page's own view
     * cannot be found. Both are read from the same theme the provider reads, never from a list this test invented: a
     * test that names its own template proves the test.
     */
    protected function theInstalledTheme(): void
    {
        $path = base_path('resources/themes/' . theme_root_path());

        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include $path . '/file_names.php');
        }

        View::addLocation($path);
    }

    /** `addon_settings` is in the installed SQL dump rather than in a migration, so every suite that needs it builds it. */
    /** @param list<string> $gateways */
    private function theGatewaysThePlatformOffers(array $gateways): void
    {
        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', function ($table): void {
            $table->string('id', 36)->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });

        foreach ($gateways as $key) {
            DB::table('addon_settings')->insert([
                'id' => (string) Str::uuid(),
                'key_name' => $key,
                'settings_type' => 'payment_config',
                'mode' => 'test',
                'is_active' => 1,
                'live_values' => json_encode(['status' => 1, 'gateway' => $key, 'mode' => 'live']),
                'test_values' => json_encode(['status' => 1, 'gateway' => $key, 'mode' => 'test']),
                // The two keys the admin form saves and the theme's payment page reads off every row.
                'additional_data' => json_encode(['gateway_title' => $key, 'gateway_image' => null]),
            ]);
        }
    }

    /** The real migrations, never a shape this test invented. */
    private function theRoutingRulesTable(): void
    {
        Schema::dropIfExists('payment_routing_rules');
        (require database_path('migrations/2026_12_02_100000_create_payment_routing_rules_table.php'))->up();
        (require database_path('migrations/2026_12_31_100000_add_storefront_to_payment_routing_rules.php'))->up();
        (require database_path('migrations/2027_03_08_100100_carry_three_decimals_and_a_currency_on_payment_routing_limits.php'))->up();
    }

    /** Online payment on, so the page offers gateways at all; the wallet off, so it does not take the choice over. */
    private function theSettingsThePaymentPageReads(): void
    {
        // `setSetting` json_encodes what it is given, and `getWebConfig` json_decodes it, so a setting the
        // controller reads as an array is written here as an array -- a JSON STRING would come back as a string and
        // `$status['status']` would be an offset of a string.
        $this->setSetting('digital_payment', ['status' => 1]);
        $this->setSetting('cash_on_delivery', ['status' => 0]);
        $this->setSetting('wallet_status', 0);
        $this->setSetting('offline_payment', ['status' => 0]);
    }

    /**
     * The gateways the website's payment page was handed, in its order.
     *
     * @return list<string>
     */
    protected function theGatewaysOfferedOnThePage(?string $addressCountry = null, ?string $storefront = null): array
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id, overrides: $addressCountry === null ? [] : ['country' => $addressCountry]);
        $this->aCartReadyToPay($customer->id);

        // `?storefront=` is the explicit choice `StorefrontResolver::contextForRequest` reads first, and is how a visitor names a market
        // on a platform serving several from one host. Absent on every call that is not about markets, so the request is the one the page
        // gets today.
        $response = $this->actingAs($customer, 'customer')
            ->withSession(['address_id' => $address->id, 'billing_address_id' => $address->id])
            ->from('/')
            ->get(self::PAYMENT_PAGE . ($storefront === null ? '' : '?storefront=' . $storefront));

        $response->assertOk();

        return collect($response->viewData('payment_gateways_list'))->pluck('key_name')->values()->all();
    }

}
