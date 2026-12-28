<?php

namespace Tests\Feature\Address;

use App\Models\User;
use App\Services\Address\AddressSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\BuildsWhatACustomerSaidAndHolds;
use Tests\Support\RendersAPageWithoutItsAddedLines;

/**
 * The saved addresses on a customer's page in the admin panel: the structured fields of the new addresses, a flag on the old Saudi ones
 * that must be completed before they can ship again, and nobody else's addresses. And the points figure beside them, which says why it is
 * below zero when it is.
 */
class PanelCustomerViewTest extends PanelAddressTestCase
{
    // For runMarketAccountMigration() and withMarketAccountsOn() only: the customers are the panel's own.
    use BuildsMarketAccountSchema;
    use BuildsWhatACustomerSaidAndHolds;
    use RendersAPageWithoutItsAddedLines;

    private const VIEW = 'admin-views.customer.partials._vessels';

    /** The lines the page's view gained under the points figure, the whole of each line taken. */
    private const REASON_LINES = '/^@if \([^\n]*isBelowZero[^\n]*\n.*?^@endif\n/ms';

    private int $customerId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsAdmin();
        app()->setLocale('en');
        $this->buildWhatACustomerSaidAndHolds();
        $this->customerId = User::unguarded(static fn () => User::create(['f_name' => 'Sara', 'l_name' => 'Alharbi', 'email' => 'sara@example.test', 'phone' => '0551234567']))->id;
    }

    private function pageOfTheCustomer(): string
    {
        return (string) $this->get(route('admin.customer.view', ['user_id' => $this->customerId]))->assertOk()->getContent();
    }

    /**
     * The addresses listed on the page, oldest first: the label and value of each row, and whether it carries the "needs completion" flag.
     *
     * @return list<array{rows: array<string, string>, flagged: bool}>
     */
    private function savedAddresses(): array
    {
        $html = $this->pageOfTheCustomer();
        $start = strpos($html, 'id="savedAddressOffcanvas"');
        $this->assertNotFalse($start);
        $blocks = array_slice(explode('<article class="k-places__one">', substr($html, $start)), 1);

        return array_map(static function (string $block): array {
            preg_match_all('/<dt>(.*?)<\/dt><dd>(.*?)<\/dd>/s', $block, $rows, PREG_SET_ORDER);

            return [
                'rows' => array_column(array_map(static fn (array $row): array => [trim($row[1]), trim(strip_tags($row[2]))], $rows), 1, 0),
                'flagged' => str_contains(explode('<dl>', $block)[0], 'k-badge--warning'),
            ];
        }, $blocks);
    }

    public function test_an_old_address_prints_as_it_did_and_a_blank_zip_is_not_listed(): void
    {
        $this->makeLegacyAddress($this->customerId);
        $this->makeLegacyAddress($this->customerId, ['zip' => '', 'address' => 'Olaya St 3']);

        [$withZip, $withoutZip] = $this->savedAddresses();

        $this->assertSame(['City' => 'الرياض', 'Zip code' => '12211', 'Address' => 'King Fahd Rd 12'], array_intersect_key($withZip['rows'], array_flip(['City', 'Zip code', 'Address'])));
        $this->assertArrayNotHasKey('Zip code', $withoutZip['rows']);
        foreach ([$withZip, $withoutZip] as $listed) {
            $this->assertSame([], array_intersect_key($listed['rows'], array_flip(['Region', 'District', 'National Address'])));
            $this->assertFalse($listed['flagged']);
        }
    }

    public function test_a_structured_address_lists_region_city_district_and_national_address(): void
    {
        $this->setAddressMode(AddressSchema::MODE_SOFT);
        $this->makeStructuredAddress($this->ids, $this->customerId);

        [$listed] = $this->savedAddresses();

        $this->assertSame(
            ['Region' => 'Riyadh', 'City' => 'Riyadh', 'District' => 'Al Olaya', 'National Address' => 'RAGI2929'],
            array_intersect_key($listed['rows'], array_flip(['Region', 'City', 'District', 'National Address'])),
        );
        $this->assertArrayNotHasKey('Zip code', $listed['rows'], 'a structured address that never had a ZIP lists none');
        $this->assertFalse($listed['flagged']);
    }

    public function test_an_old_saudi_address_is_flagged_once_it_has_to_be_completed_and_only_then(): void
    {
        $this->makeLegacyAddress($this->customerId);
        $this->makeLegacyAddress($this->customerId, ['country' => 'Egypt', 'city' => 'Cairo']);

        $this->assertSame([false, false], array_column($this->savedAddresses(), 'flagged'), 'while the mode is off nothing has to be completed');

        $this->setAddressMode(AddressSchema::MODE_SOFT);
        $this->assertSame([true, false], array_column($this->savedAddresses(), 'flagged'), 'the Saudi address is flagged, the one in Egypt is not');
    }

    public function test_the_page_hands_its_template_the_copies_and_the_ids_of_the_addresses_to_complete(): void
    {
        $this->setAddressMode(AddressSchema::MODE_SOFT);
        $old = $this->makeLegacyAddress($this->customerId);
        $structured = $this->makeStructuredAddress($this->ids, $this->customerId);

        $response = $this->get(route('admin.customer.view', ['user_id' => $this->customerId]))->assertOk();

        $this->assertSame([$old->id], $response->viewData('incompleteAddressIds'));
        $copies = $response->viewData('addressCopies');
        $this->assertSame('unified', $copies[$structured->id]['address_schema']);
        $this->assertSame('legacy', $copies[$old->id]['address_schema']);
    }

    public function test_a_guests_address_that_shares_the_number_is_not_listed_on_a_registered_customers_page(): void
    {
        $this->makeLegacyAddress($this->customerId, ['address' => 'Mine 1']);
        $this->makeLegacyAddress($this->customerId, ['is_guest' => true, 'address' => 'A guest with the same number']);

        $listed = $this->savedAddresses();

        $this->assertCount(1, $listed);
        $this->assertSame('Mine 1', $listed[0]['rows']['Address']);
    }

    // ---- the points figure -------------------------------------------------------------------------------------------------------

    private function givePoints(float|int|null $points): void
    {
        DB::table('users')->where('id', $this->customerId)->update(['loyalty_point' => $points]);
    }

    /** The dinars and the points of Kuwait are named beside what the other countries share, and taken off it: 130 riyals and dinars are neither. */
    public function test_a_country_that_keeps_its_own_balance_has_a_figure_of_its_own_on_the_page(): void
    {
        Schema::table('users', static fn (Blueprint $table) => $table->decimal('wallet_balance', 40, 20)->nullable()->default(0));
        DB::table('users')->where('id', $this->customerId)->update(['wallet_balance' => 130.255, 'loyalty_point' => 0]);
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        DB::table('currencies')->updateOrInsert(['code' => 'KWD'], ['name' => 'KWD', 'symbol' => 'KD', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('customer_market_wallet_accounts')->insert(['customer_id' => $this->customerId, 'market' => 'KW', 'currency_code' => 'KWD', 'balance' => 30.255]);
        DB::table('customer_market_loyalty_accounts')->insert(['customer_id' => $this->customerId, 'market' => 'KW', 'currency_code' => 'KWD', 'points' => -40]);

        $before = $this->figuresOnThePage();
        config(['gcc.storefronts.market_accounts.answers_for' => ['KW']]);

        $this->assertStringContainsString('130', $before['Wallet Balance']);
        $this->assertStringNotContainsString('Kuwait', implode(' ', $before));
        $after = $this->figuresOnThePage();
        $this->assertMatchesRegularExpression('/^Wallet Balance 100\.00\D+ Kuwait 30\.255\D+$/u', $after['Wallet Balance']);
        $this->assertMatchesRegularExpression('/^Loyalty point 40 Kuwait -40 .*A refund took back more points/', $after['Loyalty point']);
    }

    /** @return array<string, string> the words of the two cards, by the name each one carries */
    private function figuresOnThePage(): array
    {
        $page = $this->pageOfTheCustomer();
        $cards = [];
        foreach (['Wallet Balance' => 'wallet', 'Loyalty point' => 'points'] as $name => $kind) {
            $this->assertSame(1, preg_match('/data-k-holds="' . $kind . '">.*?<\/svg>\s*<div>(.*?)<\/div>/s', $page, $card), $name);
            $cards[$name] = trim((string) preg_replace('/\s+/u', ' ', strip_tags($card[1])));
        }

        return $cards;
    }

    /** @return array<string, array{string, string}> */
    public static function languagesOfThePanel(): array
    {
        return [
            'English' => ['en', 'A refund took back more points than the customer still had. New points pay it off first.'],
            'Arabic' => ['sa', 'سُحبت من العميل عند استرداد أحد طلباته نقاط أكثر مما بقي لديه، والنقاط الجديدة تسدّد هذا الفرق أولًا.'],
        ];
    }

    #[DataProvider('languagesOfThePanel')]
    public function test_a_points_balance_below_zero_says_why_under_its_figure(string $language, string $reason): void
    {
        $this->givePoints(-20);
        $this->withSession(['local' => $language]);

        $page = $this->pageOfTheCustomer();

        $figureAndReason = '/<p[^>]*>-20<\/p>\s*<p[^>]*>[^<]+<\/p>\s*<p[^>]*data-k-owed>.*?<\/svg>\s*<span>' . preg_quote($reason, '/') . '<\/span>/su';
        $this->assertMatchesRegularExpression($figureAndReason, $page);
        $this->assertSame(1, substr_count($page, $reason), 'and nowhere else on the page');
    }

    /** @return array<string, array{float|int|null}> */
    public static function pointsThatAreNotBelowZero(): array
    {
        return ['above zero' => [50], 'a part of a point' => [0.5], 'zero' => [0], 'none recorded' => [null]];
    }

    /** What the page of every other customer was before the reason was written is what it still is. */
    #[DataProvider('pointsThatAreNotBelowZero')]
    public function test_a_points_balance_that_is_not_below_zero_leaves_the_page_byte_for_byte_as_it_was(float|int|null $points): void
    {
        $this->givePoints($points);

        $before = $this->pageWithoutTheAddedLines(view: self::VIEW, addedLines: self::REASON_LINES, page: $this->pageOfTheCustomer(...));

        $this->assertStringContainsString('Loyalty point', $before);
        $this->assertSame($before, $this->pageOfTheCustomer());
    }
}
