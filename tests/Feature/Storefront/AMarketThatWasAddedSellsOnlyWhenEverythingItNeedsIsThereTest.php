<?php

namespace Tests\Feature\Storefront;

use App\Models\ShippingMethod;
use App\Services\Markets\MarketConfirmations;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontPaymentMethods;
use App\Services\Storefront\StorefrontPreflight;
use App\Services\Storefront\StorefrontSellingGate;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsWhatANewMarketNeeds;
use Tests\TestCase;

/**
 * A market that was added from the panel goes through the lifecycle every market has, and is asked for more before it may: a company, a currency, a way to pay
 * and a way to deliver that somebody confirmed for that country, a shelf, a theme and a product. Every one is asked for from the first day, whatever the switches
 * of the shipped markets say, and none is met by what another market has.
 */
class AMarketThatWasAddedSellsOnlyWhenEverythingItNeedsIsThereTest extends TestCase
{
    use BuildsWhatANewMarketNeeds;

    private const EVERYTHING = [
        StorefrontPreflight::LEGAL_TEXTS, StorefrontPreflight::LEGAL_REVIEW, StorefrontPreflight::CURRENCY, StorefrontPreflight::LEGAL_ENTITY, StorefrontPreflight::TAX,
        StorefrontPreflight::PAYMENT_ACCOUNT, StorefrontPreflight::CATALOGUE, StorefrontPreflight::THEME, StorefrontPreflight::SHIPPING, StorefrontPreflight::WAREHOUSE,
    ];

    private const APPROVED_BY = 'The owner of the test world';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWhatANewMarketNeeds();
    }

    /** @return array<string, array{string}> */
    public static function markets(): array
    {
        return ['Egypt, two decimals' => ['egypt'], 'Jordan, three decimals' => ['jordan']];
    }

    #[DataProvider('markets')]
    public function test_a_new_market_starts_with_everything_missing_and_each_step_takes_one_thing_off_the_list(string $market): void
    {
        $code = $this->addMarket($this->{$market}())->code;
        $currency = $this->{$market}()['currency'];
        $this->assertSame(self::EVERYTHING, $this->whatIsMissingIn($code));
        $this->assertSame(self::EVERYTHING, app(StorefrontPreflight::class)->prerequisites(country: $code));

        $steps = [
            StorefrontPreflight::CURRENCY => fn () => $this->giveItsCurrency($currency),
            StorefrontPreflight::LEGAL_ENTITY => fn () => $this->giveItsCompany($code),
            StorefrontPreflight::TAX => fn () => $this->giveItsTax($code),
            StorefrontPreflight::LEGAL_TEXTS => fn () => $this->giveItsLegalTexts($code),
            StorefrontPreflight::LEGAL_REVIEW => fn () => $this->giveItsLegalReview($code),
            StorefrontPreflight::PAYMENT_ACCOUNT => fn () => $this->giveItsCashOnDelivery($code),
            StorefrontPreflight::SHIPPING => fn () => $this->giveItsShipping($code),
            StorefrontPreflight::THEME => fn () => $this->giveThePlatformATheme(),
            StorefrontPreflight::WAREHOUSE => fn () => $this->giveItsShelf($code),
            StorefrontPreflight::CATALOGUE => fn () => $this->giveItsProduct($code),
        ];
        $missing = self::EVERYTHING;

        foreach ($steps as $prerequisite => $give) {
            $this->assertCannotBeMarkedReady($code);
            $give();
            $missing = array_values(array_diff($missing, [$prerequisite]));
            $this->assertSame($missing, $this->whatIsMissingIn($code), "{$prerequisite} takes itself off the list and nothing else");
        }

        $gate = app(StorefrontSellingGate::class);
        $this->assertFalse($gate->maySell(country: $code, currencyCode: $currency), 'ready to be opened is not open');

        $lifecycle = app(StorefrontLifecycle::class);
        $lifecycle->markReady(country: $code, by: self::APPROVED_BY, reason: 'Everything is there');
        $this->assertFalse($gate->maySell(country: $code, currencyCode: $currency));
        $lifecycle->activate(country: $code, by: self::APPROVED_BY, reference: 'Minutes 7', reason: 'The launch');
        $this->assertTrue($gate->maySell(country: $code, currencyCode: $currency));
    }

    #[DataProvider('markets')]
    public function test_an_active_market_stops_selling_when_something_it_needs_is_taken_away(string $market): void
    {
        $code = $this->aMarketThatSells($market);
        $gate = app(StorefrontSellingGate::class);
        $currency = $this->{$market}()['currency'];
        $this->assertTrue($gate->maySell(country: $code, currencyCode: $currency));

        app(MarketConfirmations::class)->withdraw(kind: MarketConfirmations::SHIPPING, storefront: $code, by: self::APPROVED_BY);
        $this->assertFalse($gate->maySell(country: $code, currencyCode: $currency));
        $this->assertSame([StorefrontPreflight::SHIPPING], $this->whatIsMissingIn($code));
    }

    public function test_what_was_confirmed_for_a_shipping_method_ends_with_the_method(): void
    {
        $this->addMarket($this->egypt());
        $method = $this->giveItsShipping('EG');
        $this->assertNotContains(StorefrontPreflight::SHIPPING, $this->whatIsMissingIn('EG'));

        ShippingMethod::query()->withoutGlobalScopes()->whereKey($method)->update(['status' => 0]);
        $this->assertContains(StorefrontPreflight::SHIPPING, $this->whatIsMissingIn('EG'));
    }

    public function test_what_another_market_has_is_not_what_this_one_has(): void
    {
        $this->addMarket($this->egypt());
        $this->addMarket($this->jordan());
        $this->giveItsCurrency('JOD');
        $this->giveItsCompany('JO');
        $this->giveItsTax('JO');
        $this->giveItsLegalTexts('JO');
        $this->giveItsLegalReview('JO');
        $this->giveItsCashOnDelivery('JO');
        $this->giveItsShipping('JO');
        $this->giveItsShelf('JO');
        $this->giveItsProduct('JO');
        $this->giveItsProduct('SA');
        ShippingMethod::query()->withoutGlobalScopes()->insert(['title' => 'Saudi courier', 'status' => 1]);

        $this->assertSame(self::EVERYTHING, $this->whatIsMissingIn('EG'));
    }

    public function test_a_second_shop_in_the_country_shares_its_company_its_tax_and_its_cash_and_needs_the_rest_of_its_own(): void
    {
        $this->aMarketThatSells('egypt');
        $this->addMarket($this->wholesaleShopInEgypt());

        $this->assertSame([
            StorefrontPreflight::LEGAL_TEXTS, StorefrontPreflight::LEGAL_REVIEW, StorefrontPreflight::CATALOGUE, StorefrontPreflight::SHIPPING, StorefrontPreflight::WAREHOUSE,
        ], $this->whatIsMissingIn('XE'));

        $this->giveItsLegalTexts('XE');
        $this->giveItsLegalReview('XE');
        $this->giveItsShipping('XE');
        $this->giveItsShelf('XE');
        $this->giveItsProduct('XE');
        $this->assertSame([], $this->whatIsMissingIn('XE'));
    }

    public function test_a_dinar_is_ready_whatever_number_of_decimals_the_operator_typed(): void
    {
        $this->addMarket($this->jordan());
        $this->giveItsCurrency('JOD');
        $this->assertNotContains(StorefrontPreflight::CURRENCY, $this->whatIsMissingIn('JO'));

        DB::table('business_settings')->where('type', 'decimal_point_settings')->update(['value' => '2']);
        $this->forgetWhatThePlatformRemembers();
        $this->assertNotContains(StorefrontPreflight::CURRENCY, $this->whatIsMissingIn('JO'), 'a dinar is written with its three (F-045)');
    }

    public function test_a_market_is_not_ready_while_its_shoppers_would_be_shown_the_riyal(): void
    {
        $this->addMarket($this->egypt());
        $this->giveItsCurrency('EGP');
        config(['gcc.storefronts.currency.enabled' => false]);

        $this->assertContains(StorefrontPreflight::CURRENCY, $this->whatIsMissingIn('EG'));
    }

    public function test_cash_is_offered_in_a_new_market_only_once_it_is_confirmed_there_and_everywhere_else_as_before(): void
    {
        $this->addMarket($this->egypt());
        $ways = app(StorefrontPaymentMethods::class);
        $isOffered = fn (string $storefront): bool => !$this->servedFrom($storefront, static fn (): bool => $ways->isSwitchedOff(StorefrontPaymentMethods::CASH_ON_DELIVERY));

        $this->assertFalse($isOffered('EG'));
        $this->assertTrue($isOffered('KW'));
        $this->assertTrue($isOffered('SA'));
        $this->assertSame(0, $this->servedFrom('EG', static fn (): mixed => getWebConfig('cash_on_delivery'))['status'], 'every reader of the setting is told so');

        $this->giveItsCashOnDelivery('EG');
        $this->assertTrue($isOffered('EG'));

        app(MarketConfirmations::class)->withdraw(kind: StorefrontPaymentMethods::CASH_ON_DELIVERY, storefront: 'EG', by: self::APPROVED_BY);
        $this->assertFalse($isOffered('EG'));
    }

    public function test_a_confirmation_says_who_when_and_where_and_leaves_its_line_in_the_audit_log(): void
    {
        $this->addMarket($this->egypt());
        $this->giveItsCashOnDelivery('EG');
        $line = DB::table('audit_logs')->where('action', 'storefront.cash_on_delivery.confirmed')->sole();

        $this->assertSame('EG', $line->subject_id);
        $this->assertStringContainsString('Contract 3', (string) $line->after);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function whatIsNoConfirmation(): array
    {
        return [
            'from nobody' => [['confirmedBy' => ' '], 'Say who confirmed it'],
            'from a tool' => [['confirmedBy' => 'The deploy bot'], 'not a tool'],
            'written nowhere' => [['reference' => ''], 'Say where it is written down'],
            'on no day' => [['confirmedOn' => '2026-02-30'], 'Give the day'],
            'on a day to come' => [['confirmedOn' => '2999-01-01'], 'has not come'],
            'of a market the configuration describes' => [['storefront' => 'KW'], 'was not added from the panel'],
            'of no market' => [['storefront' => 'ZZ'], 'is not a market'],
            'of something else' => [['kind' => 'wallet'], 'is not something that is confirmed here'],
            'of the shipping method of another market' => [['kind' => MarketConfirmations::SHIPPING, 'shippingMethodId' => 1], 'Choose a shipping method'],
        ];
    }

    #[DataProvider('whatIsNoConfirmation')]
    public function test_what_is_no_confirmation_is_refused_with_the_reason(array $given, string $reason): void
    {
        $this->addMarket($this->egypt());
        ShippingMethod::query()->withoutGlobalScopes()->insert(['id' => 1, 'title' => 'Saudi courier', 'status' => 1]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);
        app(MarketConfirmations::class)->record(...$given + [
            'kind' => StorefrontPaymentMethods::CASH_ON_DELIVERY, 'storefront' => 'EG', 'confirmedBy' => 'The courier', 'reference' => 'Contract 3', 'confirmedOn' => '2026-01-01', 'by' => self::REGISTRAR,
        ]);
    }

    public function test_the_shipped_markets_are_asked_what_they_always_were(): void
    {
        $before = app(StorefrontPreflight::class)->prerequisites(country: 'KW');
        $missing = $this->whatIsMissingIn('KW');
        $this->addMarket($this->egypt());

        $this->assertNotContains(StorefrontPreflight::WAREHOUSE, $before);
        $this->assertSame($before, app(StorefrontPreflight::class)->prerequisites(country: 'KW'));
        $this->assertSame($missing, $this->whatIsMissingIn('KW'));
        $this->assertSame([], $this->whatIsMissingIn('SA'));
    }

    private function aMarketThatSells(string $market): string
    {
        $code = $this->addMarket($this->{$market}())->code;
        $this->giveItsCurrency($this->{$market}()['currency']);
        $this->giveItsCompany($code);
        $this->giveItsTax($code);
        $this->giveItsLegalTexts($code);
        $this->giveItsLegalReview($code);
        $this->giveItsCashOnDelivery($code);
        $this->giveItsShipping($code);
        $this->giveThePlatformATheme();
        $this->giveItsShelf($code);
        $this->giveItsProduct($code);
        $lifecycle = app(StorefrontLifecycle::class);
        $lifecycle->markReady(country: $code, by: self::APPROVED_BY, reason: 'Everything is there');
        $lifecycle->activate(country: $code, by: self::APPROVED_BY, reference: 'Minutes 7', reason: 'The launch');

        return $code;
    }

    private function assertCannotBeMarkedReady(string $code): void
    {
        try {
            app(StorefrontLifecycle::class)->markReady(country: $code, by: self::APPROVED_BY, reason: 'Too early');
            $this->fail('a market with something missing was marked ready');
        } catch (InvalidArgumentException) {
            $this->assertSame(StorefrontLifecycle::DRAFT, app(StorefrontLifecycle::class)->statusOf($code)['state']);
        }
    }
}
