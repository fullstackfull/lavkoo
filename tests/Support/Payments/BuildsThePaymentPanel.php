<?php

namespace Tests\Support\Payments;

use App\Models\LegalEntity;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Contracts\PaymentSettings;
use App\Services\Payments\Panel\Data\AccountCard;
use App\Services\Payments\Panel\Data\PublishedSettings;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Payments\Panel\PaymentPanelPermissionService as May;
use App\Services\Payments\Panel\PaymentPanelSwitch;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffReportWorld;

/**
 * A shop of three markets, three merchant accounts and nobody's real name. Ziina's account (1) serves the three of them, first in one, second in another and
 * third in the last; Paymob's (2) and Stripe's (3) serve the Emirates and Saudi Arabia.
 */
trait BuildsThePaymentPanel
{
    use BuildsStaffReportWorld;

    protected MerchantAccountsInMemory $accounts;

    protected PaymentSettingsInMemory $settings;

    /** Holds everything, in every market. */
    protected const LAYLA = 30;

    /** Holds everything, in Kuwait only. */
    protected const NOUR = 31;

    protected function buildThePaymentPanel(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.default_country' => 'AE',
            'gcc.storefronts.countries' => [
                'AE' => ['path' => 'ae', 'currency' => 'AED', 'active' => true],
                'SA' => ['path' => 'sa', 'currency' => 'SAR', 'active' => true],
                'KW' => ['path' => 'kw', 'currency' => 'KWD', 'active' => true],
            ],
            'gcc.storefronts.legal_entities.enabled' => true,
        ]);
        $this->buildStaffReportTables();
        Schema::dropIfExists('legal_entities');
        foreach (['2026_11_27_100000_create_legal_entities_table', '2027_08_02_100000_create_the_drafts_of_the_payment_settings', '2027_08_02_100100_create_the_countries_that_wait_for_a_second_person'] as $migration) {
            (require database_path("migrations/$migration.php"))->up();
        }
        foreach (['AE' => 'نوى للتجارة', 'SA' => 'نوى العربية', 'KW' => 'نوى الكويت'] as $country => $name) {
            LegalEntity::query()->create(['country' => $country, 'legal_name' => $name, 'trade_name' => $name, 'status' => true]);
        }
        app(LegalEntityRegistry::class)->flush();

        $this->accounts = new MerchantAccountsInMemory();
        $this->settings = new PaymentSettingsInMemory(accounts: $this->accounts);
        $this->app->instance(MerchantAccounts::class, $this->accounts);
        $this->app->instance(PaymentSettings::class, $this->settings);
        $this->app->instance(PaymentConnectors::class, new ConnectorsInMemory());

        $this->accounts->cards = [
            1 => new AccountCard(id: 1, gateway: 'ziina', label: 'حساب الخليج', companyId: 1, companyName: 'نوى للتجارة', country: 'AE', environment: 'test', region: 'mandate', externalMerchant: 'M-1001', keysHeld: ['access_token'], isVerified: true, notifyAt: 'https://shop.example/payment/ziina/notify/a1', returnTo: 'https://shop.example/payment/ziina/return/a1'),
            2 => new AccountCard(id: 2, gateway: 'paymob_accept', label: 'حساب الإمارات', companyId: 1, companyName: 'نوى للتجارة', country: 'AE', environment: 'test', region: 'uae', externalMerchant: 'M-2002', keysHeld: ['secret_key', 'public_key', 'integration_id', 'hmac'], notifyAt: 'https://shop.example/payment/paymob/notify/a2', returnTo: 'https://shop.example/payment/paymob/return/a2'),
            3 => new AccountCard(id: 3, gateway: 'stripe', label: 'حساب السعودية', companyId: 2, companyName: 'نوى العربية', country: 'SA', environment: 'test', externalMerchant: 'M-3003', keysHeld: ['api_key']),
        ];
        $this->accounts->secrets = [1 => ['access_token' => 'the-secret-of-ziina']];
        $this->settings->versions = [1 => new PublishedSettings(version: 1, content: $this->threeMarkets(), publishedAt: now()->subDays(3), adminId: self::LAYLA, adminName: 'ليلى', words: 'أول إعداد')];

        $everything = array_keys(May::all());
        $this->insertStaffEmployee(id: self::LAYLA, modules: $everything);
        $this->insertStaffEmployee(id: self::NOUR, modules: $everything);
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::NOUR, countries: ['KW']);
        $this->turnThePanel(on: true);
    }

    protected function turnThePanel(bool $on): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => PaymentPanelSwitch::SETTING], ['value' => $on ? '1' : '0']);
        Cache::flush();
    }

    private function threeMarkets(): SettingsContent
    {
        $tie = static fn (array $more = []): array => $more + ['on' => true, 'channels' => ['web', 'android', 'ios', 'pay_link'], 'methods' => ['hosted_page', 'card']];

        return SettingsContent::fromArray([
            'accounts' => [1 => ['on' => true], 2 => ['on' => true], 3 => ['on' => true]],
            'assignments' => [
                '1|AE|1|AED' => $tie(['min' => '2', 'max' => '5000']),
                '1|SA|2|SAR' => $tie(['min' => '2', 'max' => '5000']),
                '1|KW|3|KWD' => $tie(['min' => '0.250', 'max' => '400.5', 'methods' => ['hosted_page', 'card', 'apple_pay']]),
                '2|AE|1|AED' => $tie(),
                '3|SA|2|SAR' => $tie(['methods' => ['card']]),
            ],
            'offers' => [
                'ziina|AE|*|*' => ['position' => 2],
                'ziina|SA|*|*' => ['position' => 3],
                'ziina|KW|*|*' => ['position' => 1, 'is_default' => true, 'name_ar' => 'الدفع بالبطاقة'],
                'ziina|AE|*|android' => ['position' => 1],
                'paymob_accept|AE|*|*' => ['position' => 1, 'is_default' => true],
                'stripe|SA|*|*' => ['position' => 1],
                'cash_on_delivery|AE|*|*' => ['position' => 3],
                'cash_on_delivery|SA|*|*' => ['position' => 2],
                'cash_on_delivery|KW|*|*' => ['position' => 2],
            ],
        ]);
    }
}
