<?php

namespace Tests\Feature\Storefront;

use App\Enums\GlobalConstant;
use App\Models\PaymentRoutingRule;
use App\Packages\AdvanceSearch\AdvanceSearch;
use App\Services\Analytics\Reporting\WordsOfTheVisits;
use App\Services\Commerce\SegmentRules;
use App\Services\Deals\DealCalendar;
use App\Services\Deals\DealsByTheirDays;
use App\Services\Notification\BroadcastMarkets;
use App\Services\Shipping\CountriesAsAddressesWriteThem;
use App\Services\Staff\StaffPermissionService;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontResolver;
use Closure;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsBusinessPages;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A shop that sells in one country asks its customers, its sellers and its staff for no country, and says none of what is its own (DEF-PORT-61).
 *
 * Every shop ships with the six countries of the platform in its configuration and with the switch of the several countries off. The panel read the configuration, so the
 * dashboard of a shop of one country offered "All markets, Saudi Arabia, the Emirates…", and so did the accounts of the gateways, the rules of the payment, the areas a
 * courier works in, the mapping of a category and a dozen pages more. Turning the switch on brings every one of them back, and what a row says already of another country is
 * read, kept and told whichever way it stands.
 */
class AShopOfOneCountryIsAskedForNoCountryTest extends TestCase
{
    use BuildsBusinessPages;
    use RestoresLanguageFiles;

    private const HOME = 'SA';

    private const COUNTRIES = ['SA', 'AE', 'KW', 'QA', 'BH', 'OM'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildBusinessPageTables();
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        View::share('errors', new ViewErrorBag());
        config(['gcc.storefronts.enabled' => false, 'gcc.storefronts.default_country' => self::HOME]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- what is offered, and what is accepted ---------------------------------------------------------------------------------------------

    public function test_the_shops_own_country_alone_is_offered_until_it_sells_in_several(): void
    {
        $this->assertSame([self::HOME], ProductCountry::offered());
        $this->assertSame([self::HOME], StorefrontResolver::fromConfig()->storefrontsOffered());
        $this->assertSame([self::HOME], StorefrontResolver::fromConfig()->countriesOffered());

        $this->sellInSeveralCountries();

        $this->assertSame(self::COUNTRIES, ProductCountry::offered());
        $this->assertSame(self::COUNTRIES, StorefrontResolver::fromConfig()->storefrontsOffered());
        $this->assertSame(self::COUNTRIES, StorefrontResolver::fromConfig()->countriesOffered());
    }

    /** What a row says already of another country stays true while the switch is off, and what a form, an app or a kept link sends is judged as before. */
    public function test_what_is_accepted_and_read_is_no_matter_of_the_switch(): void
    {
        $this->assertSame(self::COUNTRIES, ProductCountry::options());
        $this->assertSame(self::COUNTRIES, StorefrontResolver::fromConfig()->configuredCountries());
    }

    /** A second shop in a country is a storefront of its own and no second country. */
    public function test_a_second_shop_of_a_country_is_offered_as_a_shop_and_not_as_a_country(): void
    {
        config(['gcc.storefronts.countries.XA' => ['path' => 'outlet', 'country' => 'SA', 'currency' => 'SAR', 'active' => true]]);
        $this->sellInSeveralCountries();

        $this->assertContains('XA', StorefrontResolver::fromConfig()->storefrontsOffered());
        $this->assertSame(self::COUNTRIES, StorefrontResolver::fromConfig()->countriesOffered());
    }

    /** @return array<string, array{0: ?string, 1: bool, 2: bool}> the country of a row => whether it is said in a shop of one country, and in a shop of several */
    public static function countriesOfARow(): array
    {
        return [
            'its own' => ['SA', false, true],
            'its own, in small letters' => [' sa ', false, true],
            'another one, from a time it sold there' => ['KW', true, true],
            'none' => [null, false, false],
            'an empty one' => ['', false, false],
        ];
    }

    #[DataProvider('countriesOfARow')]
    public function test_a_row_is_said_to_be_of_its_country_only_where_that_tells_something(?string $country, bool $ofOne, bool $ofSeveral): void
    {
        $this->assertSame($ofOne, StorefrontChoice::isTold(country: $country));

        $this->sellInSeveralCountries();

        $this->assertSame($ofSeveral, StorefrontChoice::isTold(country: $country));
    }

    // ---- the services behind the pages -----------------------------------------------------------------------------------------------------

    public function test_an_area_is_offered_the_countries_of_the_shop_and_keeps_the_ones_it_has(): void
    {
        $this->assertSame([self::HOME], array_keys(CountriesAsAddressesWriteThem::ofTheMarkets()));
        $this->assertSame(['SA', 'KW'], array_column(CountriesAsAddressesWriteThem::told(countries: ['Saudi Arabia', 'Kuwait']), 'market'));

        $this->sellInSeveralCountries();

        $this->assertSame(self::COUNTRIES, array_keys(CountriesAsAddressesWriteThem::ofTheMarkets()));
    }

    public function test_a_message_went_to_nobodys_market_in_a_shop_of_one_country(): void
    {
        $markets = app(BroadcastMarkets::class);

        $this->assertSame('', $markets->named(markets: []));
        $this->assertSame('', $markets->named(markets: [self::HOME]));
        $this->assertSame(StorefrontChoice::nameOf(country: 'KW'), $markets->named(markets: ['KW']));

        $this->sellInSeveralCountries();

        $this->assertSame(translate('every_market'), $markets->named(markets: []));
        $this->assertSame(StorefrontChoice::nameOf(country: self::HOME), $markets->named(markets: [self::HOME]));
    }

    public function test_the_shops_own_money_is_not_said_to_be_the_money_of_a_market(): void
    {
        $this->assertNull(WordsOfTheVisits::marketOf(currencyCode: 'SAR'));
        $this->assertSame('AE', WordsOfTheVisits::marketOf(currencyCode: 'AED'));

        $this->sellInSeveralCountries();

        $this->assertSame(self::HOME, WordsOfTheVisits::marketOf(currencyCode: 'SAR'));
    }

    /** A role is saved whole, so the box of a right stands in its form however many countries there are: what the form does not hold, saving it takes away. */
    public function test_a_role_is_asked_about_the_money_of_other_countries_where_there_are_some(): void
    {
        $box = 'value="' . StaffPermissionService::TRANSACTIONS_EVERY_COUNTRY . '"';
        $form = static fn (): string => view('admin-views.custom-role.partials._rights', [
            'employeeRolePermission' => GlobalConstant::EMPLOYEE_ROLE_MODULE_PERMISSION,
            'held' => [StaffPermissionService::TRANSACTIONS_EVERY_COUNTRY],
        ])->render();
        $room = static fn (string $form): string => Str::afterLast(Str::before($form, $box), '<fieldset');

        $this->assertMatchesRegularExpression('/^[^>]* hidden\b/', $room($form()));
        $this->assertMatchesRegularExpression('/' . $box . '[^>]* checked/', $form());

        $this->sellInSeveralCountries();

        $this->assertDoesNotMatchRegularExpression('/^[^>]* hidden\b/', $room($form()));
        $this->assertStringContainsString($box, $form());
    }

    public function test_the_search_leads_to_no_page_about_what_goes_from_one_country_into_another(): void
    {
        $between = ['admin/shipping/cross-border-pairs', 'admin/shipping/destination-permissions'];
        $skipped = static fn (): array => app(AdvanceSearch::class)->getThemeWiseSkipRoutesList();

        $this->assertSame([], array_diff([...$between, 'admin/shipping/route-rates'], $skipped()));

        $this->sellInSeveralCountries();

        $this->assertSame([], array_intersect($between, $skipped()));
        $this->assertContains('admin/shipping/route-rates', $skipped(), 'its own switch keeps that page closed');

        config(['gcc.shipping.cross_border_rates.screen' => true]);
        $this->assertNotContains('admin/shipping/route-rates', $skipped());
    }

    public function test_the_search_calls_the_page_of_the_messages_by_the_name_it_carries_there(): void
    {
        $found = static fn (string $typed): array => collect((new AdvanceSearch(type: 'admin', keyword: $typed))->searchPageList())
            ->where('type', AdvanceSearch::PAGE_TYPE)->pluck('page_title_value', 'uri')->all();

        $this->assertSame(translate('messages_that_were_never_delivered'), $found(translate('messages_that_were_never_delivered'))['admin/notification-accounts'] ?? null);
        $this->assertArrayNotHasKey('admin/notification-accounts', $found(translate('notification_accounts_per_market')));

        $this->sellInSeveralCountries();

        $this->assertSame(translate('notification_accounts_per_market'), $found(translate('notification_accounts_per_market'))['admin/notification-accounts'] ?? null);
    }

    // ---- the pages -------------------------------------------------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: Closure(): string}> */
    public static function pagesBetweenCountries(): array
    {
        return [
            'selling across a border' => ['cross-border-pairs', static fn (): string => translate('cross_border_selling')],
            'what may be sent where' => ['destination-permissions', static fn (): string => translate('shipping_permissions')],
            'what a route costs' => ['cross-border-route-rates', static fn (): string => translate('cross_border_route_rates')],
        ];
    }

    /** They stay where they are, because a link to one may be kept, and each says why there is nothing to set on it. */
    #[DataProvider('pagesBetweenCountries')]
    public function test_a_page_between_countries_says_that_the_shop_sells_in_one(string $page, Closure $name): void
    {
        $html = $this->page(name: "shipping.{$page}");

        $this->assertStringContainsString(e($name()), $html);
        $this->assertStringContainsString(e(translate('the_shop_sells_in_one_country')), $html);
        $this->assertNamesNoCountry($html);
    }

    public function test_a_rule_of_payment_asks_for_no_market_and_says_the_market_it_was_written_for(): void
    {
        $rule = static fn (int $id, ?string $storefront): PaymentRoutingRule => (new PaymentRoutingRule)->forceFill([
            'id' => $id, 'name' => "Rule {$id}", 'gateway_code' => 'tap', 'action' => 'hide', 'status' => 'active', 'priority' => $id, 'storefront' => $storefront,
        ]);
        $page = fn (): string => $this->page(name: 'marketplace.payment-routing', data: [
            'rules' => collect([$rule(1, self::HOME), $rule(2, 'KW'), $rule(3, null)]), 'gateways' => ['tap'], 'markets' => [], 'storefronts' => self::COUNTRIES,
            'limitCurrencies' => [], 'preview' => null,
        ]);

        $ofOne = $page();
        $this->assertStringNotContainsString('name="storefront"', $ofOne);
        $this->assertSame(1, substr_count($ofOne, e(translate('in_the_shop_of'))), 'the rule that was written for Kuwait says so, and the shop\'s own does not');

        $this->sellInSeveralCountries();

        $ofSeveral = $page();
        $this->assertSame(self::COUNTRIES, $this->optionsOf(html: $ofSeveral, field: 'storefront'));
        $this->assertSame(2, substr_count($ofSeveral, e(translate('in_the_shop_of'))));
    }

    public function test_a_rule_kept_by_country_asks_for_the_days_of_the_shop_and_folds_the_others_away(): void
    {
        $field = ['type' => 'days_by_country', 'min' => 1, 'max' => 3650];
        $asked = fn (): string => $this->page(name: 'settings.partials._policy-field', data: ['key' => 'kept_days', 'field' => $field, 'value' => ['SA' => 90, 'KW' => 30]]);

        [$shown, $folded] = explode('<details', $asked()) + [1 => ''];
        $this->assertStringContainsString('name="kept_days[SA]"', $shown);
        $this->assertNamesNoCountry($shown);
        foreach (array_diff(self::COUNTRIES, [self::HOME]) as $country) {
            $this->assertStringContainsString("name=\"kept_days[{$country}]\"", $folded, 'what is kept for another country is saved with the form, so it is on it');
        }
        $this->assertMatchesRegularExpression('/name="kept_days\[KW\]" value="30"/', $folded);

        $this->sellInSeveralCountries();

        $this->assertStringNotContainsString('<details', $asked());
        foreach (self::COUNTRIES as $country) {
            $this->assertStringContainsString("name=\"kept_days[{$country}]\"", $asked());
        }
    }

    public function test_where_somebody_works_is_said_where_there_are_several_markets_and_of_whoever_is_held_to_some(): void
    {
        $markets = fn (?array $of): string => trim(strip_tags($this->page(name: 'employee.partials._markets', data: ['markets' => $of])));

        $this->assertSame('', $markets(null));
        $this->assertSame(StorefrontChoice::nameOf(country: 'KW'), $markets(['KW']));

        $this->sellInSeveralCountries();

        $this->assertSame(translate('every_market'), $markets(null));
    }

    /** The accounts of the markets are of a shop of several; what every shop has to read on that page is which message never arrived. */
    public function test_the_page_of_the_accounts_of_the_markets_is_the_page_of_the_messages_that_never_arrived(): void
    {
        $row = ['country' => self::HOME, 'is_shared' => true, 'recording_attempts' => true, 'channels' => ['mail' => ['configured' => true, 'active' => true]]];
        $page = fn (array $undelivered, array $of = []): string => $this->page(name: 'notification-accounts.index', data: [
            'accountsPerMarketAreOn' => false, 'rows' => [[...$row, ...$of]], 'undelivered' => $undelivered, 'sharedCarries' => true, 'mailChannel' => 'mail', 'canManage' => false,
        ]);
        $returned = ['template_key' => 'order_placed', 'channel' => 'mail', 'provider' => 'smtp', 'outcome' => 'failed', 'reason' => 'refused', 'attempt' => 2, 'created_at' => '2026-12-01 10:00:00'];

        $nothing = $page([]);
        $this->assertStringContainsString(e(translate('no_undelivered_messages')), $nothing);
        $this->assertStringContainsString(e(translate('it_is_not_recorded_whether_messages_arrive')), $page([], ['recording_attempts' => false]));
        $this->assertStringNotContainsString(e(translate('notification_accounts_per_market')), $nothing);
        $this->assertNamesNoCountry($nothing);

        $letters = $page([[...$returned, 'storefront_country' => self::HOME], [...$returned, 'storefront_country' => 'KW']]);
        $this->assertStringNotContainsString(StorefrontChoice::nameOf(country: self::HOME), $letters);
        $this->assertStringContainsString(StorefrontChoice::nameOf(country: 'KW'), $letters, 'a letter of a time the shop sold there says where it was going');
    }

    public function test_the_points_of_one_country_stand_under_no_name_of_a_country(): void
    {
        $string = fn (string $market): array => ['market' => $market, 'given' => '10', 'used' => '4', 'left' => '6', 'beads' => []];
        $points = fn (array $strings): array => ['time' => new class {
            /** @var list<int> */
            public array $columns = [0];

            public function isNamed(int $place): bool
            {
                return false;
            }
        }, 'strings' => $strings, 'inAll' => ['given' => '20', 'used' => '8', 'left' => '12']];
        $page = fn (array $strings): string => $this->page(name: 'customer.partials._strings', data: ['points' => $points($strings), 'isWhole' => true]);

        $this->assertStringNotContainsString('Saudi Arabia', $page([$string('Saudi Arabia')]));
        $this->assertStringContainsString('Kuwait', $page([$string('Saudi Arabia'), $string('Kuwait')]), 'points of two countries are told apart whatever the switch says');

        $this->sellInSeveralCountries();

        $this->assertStringContainsString('Saudi Arabia', $page([$string('Saudi Arabia')]));
    }

    // ---- what a page says of several markets ----------------------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: Closure(): string, 2: null|Closure(): string}> a page, what it says of several markets, and what a shop of one country reads there instead */
    public static function sentencesAboutSeveralMarkets(): array
    {
        return [
            'the flash deals' => [
                'deal.flash-index',
                static fn (): string => translate('one_flash_deal_runs_in_each_market_at_a_time'),
                static fn (): string => translate('one_flash_deal_runs_at_a_time'),
            ],
            'the featured deals' => [
                'deal.feature-index',
                static fn (): string => translate('a_shelf_of_chosen_products_that_stands_for_some_days'),
                static fn (): string => translate('a_shelf_of_chosen_products_that_stands_for_some_days_one_at_a_time'),
            ],
            'the groups of customers' => [
                'commerce.segments',
                static fn (): string => translate('what_they_spent_adds_the_orders_of_every_market_as_they_are_written_without_changing_the_currency'),
                null,
            ],
            'the rules of the work' => [
                'settings.policies',
                static fn (): string => translate('these_are_not_the_legal_documents_a_customer_accepts_those_are_in_business_pages_and_in_each_storefronts_legal_texts'),
                static fn (): string => translate('these_are_not_the_legal_documents_a_customer_accepts_those_are_in_business_pages'),
            ],
        ];
    }

    /** @param null|Closure(): string $ofOne */
    #[DataProvider('sentencesAboutSeveralMarkets')]
    public function test_a_page_speaks_of_several_markets_where_there_are_some(string $page, Closure $ofSeveral, ?Closure $ofOne): void
    {
        $said = fn (): string => $this->page(name: $page, data: $this->whatAnEmptyPageIsGiven());

        $this->assertStringNotContainsString(e($ofSeveral()), $said());
        if ($ofOne !== null) {
            $this->assertStringContainsString(e($ofOne()), $said());
        }

        $this->sellInSeveralCountries();

        $this->assertStringContainsString(e($ofSeveral()), $said());
    }

    /** @return array<string, mixed> */
    private function whatAnEmptyPageIsGiven(): array
    {
        $rules = ['title' => 'operations_windows', 'help' => 'operations_windows', 'icon' => 'clock', 'policies' => []];

        return [
            'flashDeals' => new LengthAwarePaginator([], 0, 10), 'flashDealPriority' => null, 'featureDealPriority' => null, 'howMany' => array_fill_keys([DealsByTheirDays::RUNNING, DealsByTheirDays::RESTING, DealsByTheirDays::COMING, DealsByTheirDays::OVER], 0),
            'runningDeals' => collect(), 'nextDeal' => null,
            'calendar' => DealCalendar::of(deals: collect()), 'shelves' => [],
            'promotionMarkets' => new class {
                public function applies(): bool
                {
                    return StorefrontResolver::fromConfig()->isEnabled();
                }

                public function __call(string $question, array $asked): bool
                {
                    return false;
                }
            },
            'ready' => true, 'enabled' => true, 'segments' => collect(), 'sizes' => null, 'fields' => SegmentRules::FIELDS, 'operators' => SegmentRules::OPERATORS, 'editable' => true,
            'groups' => ['operations' => $rules], 'group' => 'operations', 'meta' => $rules, 'values' => [], 'asksASecondPerson' => false,
        ];
    }

    private function sellInSeveralCountries(): void
    {
        config(['gcc.storefronts.enabled' => true]);
    }

    /** @param array<string, mixed> $data */
    private function page(string $name, array $data = []): string
    {
        return view("admin-views.{$name}", $data)->render();
    }

    /** @return list<string> what a field of choice offers beside its empty answer */
    private function optionsOf(string $html, string $field): array
    {
        $this->assertMatchesRegularExpression('/<select name="' . $field . '".*?<\/select>/s', $html);
        preg_match('/<select name="' . $field . '".*?<\/select>/s', $html, $select);
        preg_match_all('/<option value="([^"]+)"/', $select[0], $options);

        return $options[1];
    }

    private function assertNamesNoCountry(string $html): void
    {
        foreach (self::COUNTRIES as $country) {
            $this->assertStringNotContainsString(StorefrontChoice::nameOf(country: $country), $html, "{$country} is named on a page of a shop of one country");
        }
    }
}
