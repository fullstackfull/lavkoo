<?php

namespace Tests\Feature\Storefront;

use App\Models\Order;
use App\Services\Identity\CustomerPhone;
use App\Services\Notification\NotificationProfiles;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use App\Services\Seo\StorefrontSitemap;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\OrderMarketReading;
use App\Services\Storefront\OrderNotificationContext;
use App\Services\Storefront\OrderStorefront;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontDefault;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontListing;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Storefront\StorefrontQueues;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontSellingGate;
use App\Services\Storefront\StorefrontStopRedirect;
use App\Services\Storefront\StorefrontUrl;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Wallet\MarketsOfAHandMadeCredit;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;

/**
 * The owner's decision of 2026-12-24: the six countries are equal, Saudi Arabia is only the FIRST default market, an administrator makes any country that is
 * ready to sell the default from the panel with no code and no release, and the move takes no order, balance, invoice, customer, stock or history with it.
 *
 * The default used to be one value read for two purposes: the market a visitor who names none is served, and the market every row that names none belongs to.
 * Moving it therefore moved both, and the whole of the Saudi past -- which is what the unmarked rows are -- was read as the new market's. It is two values
 * now ({@see StorefrontResolver::landingStorefront()} and {@see StorefrontResolver::defaultCountry()}), and only the first can be moved.
 */
class MovingTheFirstMarketMovesVisitorsAndNothingTheyOwnTest extends AdminStorefrontScreenTestCase
{
    private const REASON = 'Decision of the launch meeting: this country leads';

    /**
     * Every file that asks which market visitors are served FIRST, and why it is about a visitor. A file that reads who owns a row asks `defaultCountry()`.
     *
     * @var array<string, string>
     */
    private const ABOUT_A_VISITOR = [
        'app/Services/Markets/MarketRegisterWriter.php' => 'the storefront visitors are served first is not retired under them',
        'app/Services/Markets/MarketSetup.php' => 'the register marks the storefront visitors are served first',
        'app/Services/Seo/StorefrontSitemap.php' => 'the platform file lists the bare addresses, and those are the first market\'s',
        'app/Services/Storefront/StorefrontAdminBoard.php' => 'the panel shows which market is served first',
        'app/Services/Storefront/StorefrontDefault.php' => 'the decision itself',
        'app/Services/Storefront/StorefrontLifecycle.php' => 'the first market cannot be closed on its own visitors',
        'app/Services/Storefront/StorefrontListing.php' => 'the apps are told where a customer who chose nothing starts',
        'app/Services/Storefront/StorefrontResolver.php' => 'the one place that answers it',
        'app/Services/Storefront/StorefrontStopRedirect.php' => 'the visitors of a stopped market are sent to the first one',
        'app/Services/Storefront/StorefrontUrl.php' => 'the first market has the bare addresses',
    ];

    /** @return array<string, array{string}> */
    public static function theOtherFiveCountries(): array
    {
        return ['AE' => ['AE'], 'KW' => ['KW'], 'QA' => ['QA'], 'BH' => ['BH'], 'OM' => ['OM']];
    }

    #[DataProvider('theOtherFiveCountries')]
    public function test_any_country_that_may_sell_is_made_the_first_from_the_panel_and_nobodys_records_move(string $country): void
    {
        config(['gcc.storefronts.queues.enabled' => true]);
        $this->openForSale($country);
        $before = $this->whoOwnsWhatNamesNoMarket($country);

        $this->signInAs(self::DEFAULT_MOVER);
        $this->post(route('admin.storefronts.default.change', $country), ['reason' => self::REASON])->assertRedirect();
        $this->theNextRequestBoots();

        $resolver = StorefrontResolver::fromConfig();
        $this->assertSame($country, $resolver->resolve(), 'a visitor who names no country is served the new first one');
        $this->assertSame($before, $this->whoOwnsWhatNamesNoMarket($country), 'and not one unmarked record changed its owner');
        $this->assertCount(1, $this->auditLines('storefront.default.changed'));
    }

    public function test_visitors_the_apps_and_the_addresses_follow_the_first_market(): void
    {
        $this->openForSale('KW');
        $this->makeFirst('KW');

        $listing = app(StorefrontListing::class, ['resolver' => StorefrontResolver::fromConfig()])->payload();
        $this->assertSame('KW', $listing['default_country']);
        $this->assertSame(['KW'], array_column(array_filter($listing['storefronts'], static fn (array $one): bool => $one['is_default']), 'country'));

        $urls = app(StorefrontUrl::class);
        $page = $urls->root() . '/products';
        $this->assertSame($page, $urls->of(url: $page, country: 'KW'));
        $this->assertSame($urls->root() . '/sa/products', $urls->of(url: $page, country: 'SA'), 'the market that had the bare address has one of its own now');
        $this->assertNotContains('KW', app(StorefrontSitemap::class)->countries());

        $this->assertSame('SA', StorefrontResolver::fromConfig()->resolve(explicitChoice: 'SA'), 'a visitor who chose a country keeps it');
    }

    /** The first market of the platform goes on trading beside the new one: it was open before there were records of being open. */
    public function test_the_market_the_platform_started_in_goes_on_selling(): void
    {
        $this->openForSale('KW');
        $this->makeFirst('KW');

        $this->assertSame(StorefrontLifecycle::ACTIVE, app(StorefrontLifecycle::class)->statusOf('SA')['state']);
        $this->assertTrue(app(StorefrontSellingGate::class)->maySell(country: 'SA', currencyCode: 'SAR'));
    }

    public function test_the_visitors_of_a_market_stopped_with_a_redirect_are_taken_to_the_first_one(): void
    {
        $this->openForSale('KW');
        $this->makeFirst('KW');
        app(StorefrontLifecycle::class)->pause(country: 'SA', mode: StorefrontLifecycle::REDIRECT, by: 'The head of the market', reason: 'Stock count');

        $this->assertSame('SA', app(StorefrontStopRedirect::class)->marketBeingLeft(Request::create('/sa/products')));
        $this->assertNull(app(StorefrontStopRedirect::class)->marketBeingLeft(Request::create('/products')));

        $listed = array_column(app(StorefrontListing::class, ['resolver' => StorefrontResolver::fromConfig()])->payload()['storefronts'], null, 'country');
        $this->assertSame('KW', $listed['SA']['redirect_to'], 'and the apps are told the same');
    }

    /** A country can be first again: the way back is the same step, and a second move replaces the first without a trace in anybody's records. */
    public function test_the_panel_moves_it_from_one_country_to_another_and_back_to_where_the_platform_started(): void
    {
        $this->openForSale('KW');
        $this->openForSale('OM');
        $before = $this->whoOwnsWhatNamesNoMarket('KW');

        foreach (['KW', 'OM', 'SA'] as $country) {
            $this->makeFirst($country);
            $this->assertSame($country, StorefrontResolver::fromConfig()->landingStorefront());
            $this->assertSame($before, $this->whoOwnsWhatNamesNoMarket('KW'));
        }
    }

    public function test_only_a_question_about_a_visitor_is_answered_with_the_first_market(): void
    {
        $askers = [];

        foreach (Finder::create()->files()->in([app_path(), base_path('Modules'), base_path('routes'), resource_path('views')])->name('*.php') as $file) {
            if (preg_match('/->landingStorefront\(|storefronts\.landing_country/', $file->getContents()) === 1) {
                $askers[] = str_replace(base_path() . '/', '', $file->getRealPath());
            }
        }

        sort($askers);

        $this->assertSame(array_keys(self::ABOUT_A_VISITOR), $askers, 'a new reader is about a visitor who names no country, or it means defaultCountry()');
    }

    /** @return array<string, mixed> the market each kind of record that names none is read as, asked of the class that decides it */
    private function whoOwnsWhatNamesNoMarket(string $country): array
    {
        $rows = app(StorefrontMarketRows::class);
        $orders = app(OrderStorefront::class);
        $queues = array_map(StorefrontQueues::forMarket(...), ['SA', $country]);

        return [
            'a row of a settings table' => $rows->defaultCountry(),
            'an order' => [$this->read($orders->narrow(Order::query()->withoutGlobalScopes(), 'SA')), $this->read($orders->narrow(Order::query()->withoutGlobalScopes(), $country))],
            'an order on the customer\'s sheet' => app(OrderMarketReading::class)->of(['id' => 1, 'storefront_country' => null]),
            'the message about an order' => OrderNotificationContext::marketOf(['id' => 1, 'storefront_country' => null]),
            'a coupon' => CouponCountry::attributesOfNewCoupon('SA'),
            'a product typed with no market' => ProductCountry::defaultCountry(),
            'a warehouse' => app(InventoryLocationService::class)->defaultCountry(),
            'a telephone number' => CustomerPhone::marketOf('0501234567'),
            'a theme' => $this->read(app(StorefrontThemeResolver::class)->themesOf('SA')),
            'a hand-made credit' => app(MarketsOfAHandMadeCredit::class)->marketOf(null),
            'the account a message is sent from' => app(NotificationProfiles::class)->for('sms', 'SA'),
            'the selling companies' => app(LegalEntityRegistry::class)->report(),
            'the queue of its jobs' => $queues,
            'work that belongs to no visitor' => [StorefrontContext::current()->storefront, StorefrontContext::current()->currency],
            'the plain cache key' => StorefrontResolver::fromConfig()->context(explicitChoice: 'SA')->scopedCacheKey('a_list'),
        ];
    }

    /** @return array{string, array<int, mixed>} the query itself, so a rule is compared whether or not this world holds a row it would find */
    private function read(Builder $query): array
    {
        return [$query->toSql(), $query->getBindings()];
    }

    private function openForSale(string $country): void
    {
        config(["gcc.storefronts.countries.{$country}.active" => true]);
        $this->meetThePrerequisitesOf($country);
        $lifecycle = app(StorefrontLifecycle::class);
        $lifecycle->markReady(country: $country, by: 'The head of the market', reason: 'Ready');
        $lifecycle->activate(country: $country, by: 'The head of the market', reference: 'Minutes, 2026-12-24', reason: 'Launch');
    }

    private function makeFirst(string $country): void
    {
        app(StorefrontDefault::class)->change(country: $country, by: 'The owner of the platform', reason: self::REASON);
        $this->theNextRequestBoots();
    }

    /** The record is read once when an application boots, so what a move changed is what the next request sees. */
    private function theNextRequestBoots(): void
    {
        config(['gcc.storefronts.landing_country' => null]);
        app(StorefrontDefault::class)->applyToConfig();
    }
}
