<?php

namespace Tests\Feature\Loyalty;

use App\Enums\Wallet\MarketBalanceKind;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\Wallet\CustomerMarketBalances;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\BuildsWalletAndVendorLedgerSchema;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\RendersAPageWithoutItsAddedLines;
use Tests\TestCase;

/**
 * The website's loyalty page tells a customer whose points are below zero why they are, and what the points of their next orders do about
 * it (E-14, decision 5): the real page through its real route, in the storefront's stand-in shell, read by the user model the customer
 * guard hands over.
 */
final class TheLoyaltyPageSaysWhyPointsAreBelowZeroTest extends TestCase
{
    // For the money of the markets and their accounts only: the customers and their ledgers are the other schema's.
    use BuildsMarketAccountSchema;
    use BuildsWalletAndVendorLedgerSchema;
    use RendersAPageWithoutItsAddedLines;

    private const CUSTOMER = 1;

    /** The lines the page's view gained above the points figure, the whole of each line taken. */
    private const NOTICE_LINES = '/^[ \t]*@if \([^\n]* < 0\)\n.*?^[ \t]*@endif\n/ms';

    private const NOTICE = 'data-points-below-zero-notice';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::getFinder()->prependLocation(base_path('tests/Support/views/storefront'));
        View::addLocation(resource_path('themes/default'));

        $this->buildCustomerLedgerTables();
        $this->createMoneyOfTheSixMarkets();
        DB::table('business_settings')->insert([
            ['type' => 'loyalty_point_status', 'value' => '1'],
            ['type' => 'loyalty_point_minimum_point', 'value' => '10'],
            ['type' => 'wallet_status', 'value' => '1'],
        ]);
        clearWebConfigCacheKeys();
        $this->seedCustomer(self::CUSTOMER);
    }

    /** @return array<string, array{string, string}> */
    public static function languagesOfTheStorefront(): array
    {
        return [
            'English' => ['en', 'Your points balance is below zero because an order was refunded after its points had been used. '
                . 'Points from your next orders bring it back to zero first.'],
            'Arabic' => ['sa', 'رصيد نقاطك أقل من الصفر لأن مبلغ أحد طلباتك استُرد بعد استخدام نقاطه. '
                . 'النقاط من طلباتك القادمة تعيد الرصيد إلى الصفر أولًا.'],
        ];
    }

    #[DataProvider('languagesOfTheStorefront')]
    public function test_a_points_balance_below_zero_says_why_above_its_figure(string $language, string $sentence): void
    {
        $this->withSession(['local' => $language]);

        $page = $this->loyaltyPage(points: -20);

        $notice = 'role="note"[^>]*' . self::NOTICE . '[^>]*>(?:(?!<\/div>).)*' . preg_quote($sentence, '/') . '\s*<\/div>';
        $this->assertMatchesRegularExpression('/' . $notice . '.*' . $this->figure('-20') . '/su', $page);
        $this->assertSame(1, substr_count($page, $sentence), 'and nowhere else on the page');
    }

    /** The figure the page prints as the balance. */
    private function figure(string $points): string
    {
        return '<strong data-points-balance[^>]*>\s*' . $points . '\s*<\/strong>';
    }

    /** @return array<string, array{float|int|null}> */
    public static function pointsThatAreNotBelowZero(): array
    {
        return ['above zero' => [50], 'a part of a point' => [0.5], 'zero' => [0], 'none recorded' => [null]];
    }

    /** What the page of every other customer was before the sentence was written is what it still is. */
    #[DataProvider('pointsThatAreNotBelowZero')]
    public function test_a_points_balance_that_is_not_below_zero_leaves_the_page_byte_for_byte_as_it_was(float|int|null $points): void
    {
        $before = $this->pageWithoutTheAddedLines(
            view: 'web-views.users-profile.user-loyalty',
            addedLines: self::NOTICE_LINES,
            page: fn (): string => $this->loyaltyPage(points: $points),
        );

        $this->assertStringContainsString('My points', $before);
        $this->assertSame($before, $this->loyaltyPage(points: $points));
    }

    /**
     * The sentence is about the figure the page prints, which in a market that has been switched over is that market's own account, and an
     * account cannot go below zero. Every other market prints the one balance less those 9.
     */
    public function test_a_market_that_answers_from_its_own_account_is_judged_by_that_account(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        LoyaltyTables::adoptTheProgrammeIn(country: 'KW', currency: 'KWD');
        config(['gcc.storefronts.market_accounts.answers_for' => ['KW']]);
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Loyalty, customerId: self::CUSTOMER, market: 'KW', amount: 9);

        $inKuwait = $this->loyaltyPage(points: -20, market: 'KW');
        $inSaudiArabia = $this->loyaltyPage(points: -20, market: 'SA');

        $this->assertMatchesRegularExpression('/' . $this->figure('9') . '/', $inKuwait);
        $this->assertStringNotContainsString(self::NOTICE, $inKuwait);
        $this->assertMatchesRegularExpression('/' . $this->figure('-29') . '/', $inSaudiArabia);
        $this->assertStringContainsString(self::NOTICE, $inSaudiArabia);
    }

    /** The customer's loyalty page while the one balance their row holds is this many points. */
    private function loyaltyPage(float|int|null $points, ?string $market = null): string
    {
        DB::table('users')->where('id', self::CUSTOMER)->update(['loyalty_point' => $points]);
        $this->actingAs(User::query()->findOrFail(self::CUSTOMER), 'customer');

        return (string) $this->get(route('loyalty', array_filter(['storefront' => $market])))->assertOk()->getContent();
    }
}
