<?php

namespace Tests\Feature\SalesChannels;

use App\Models\SalesChannelAccount;
use App\Models\SalesChannelProductMapping;
use App\Services\SalesChannels\Noon\NoonConnector;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;

/**
 * h:365: noon's listings become rows that can be linked.
 *
 * noon has no operation that lists an account's items, so "read" means the listings of the codes somebody named: a file from the seller's portal, or the codes of our own
 * products of the account's country. A code noon confirms is a row; a code it holds nothing for is reported and makes none; a listing nobody asked about is left alone.
 */
class NoonListingsAreFoundByTheirCodesTest extends AdminSalesChannelsTestCase
{
    private const NOON = 'https://noon-api-gateway.noon.partners';

    /** @var array<string, array<string, int>> the quantity noon holds, by warehouse and code */
    private array $stock = ['WH-RUH-01' => [], 'WH-JED-02' => []];

    /** @var array<string, float> the price noon holds, by code */
    private array $prices = [];

    /** Whether noon answers a request about prices at all. */
    private bool $pricesAnswer = true;

    /** @var array<string, string> codes noon refuses for a reason that is not "nothing here" */
    private array $refused = [];

    /** @var list<string> */
    private array $files = [];

    private string $lastOutput = '';

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        $this->noonAnswers();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->files);
        parent::tearDown();
    }

    public function test_a_code_noon_confirms_becomes_one_row_that_a_person_can_link_and_an_unknown_one_makes_none(): void
    {
        $account = $this->noonAccount();
        $product = $this->product(code: 'PARA-500');
        $this->stock['WH-RUH-01']['PARA-500'] = 7;
        $this->prices['PARA-500'] = 49.5;

        $this->assertSame(0, $this->find($account, $this->file("PARA-500\nNOT-AT-NOON\n")));

        $row = SalesChannelProductMapping::sole();
        $this->assertSame(['PARA-500', 'PARA-500', SalesChannelProductMapping::SUGGESTED, $product], [$row->listing_key, $row->external_sku, $row->status, $row->suggested_product_id]);
        $this->assertSame([7, 'SAR', 'active'], [$row->remote_quantity, $row->remote_currency, $row->remote_status]);
        $this->assertEqualsWithDelta(49.5, (float) $row->remote_price, 0.0001);
        $this->assertFalse((bool) $row->inventory_publish || (bool) $row->price_publish, 'nothing is sent for it until a person says so');
        $this->assertStringContainsString('holds no price and no stock for: 1', $this->lastOutput);
        $this->assertStringContainsString('NOT-AT-NOON', $this->lastOutput);

        $this->post(route('admin.sales-channels.products.link', $row), ['product_id' => $product])->assertRedirect();

        $this->assertSame([SalesChannelProductMapping::MAPPED, $product], [$row->refresh()->status, (int) $row->product_id]);
    }

    public function test_an_item_kept_in_another_of_the_sellers_warehouses_is_found_and_its_quantity_is_not_taken_for_ours(): void
    {
        $this->stock['WH-JED-02']['ONLY-IN-JEDDAH'] = 4;

        $this->find($this->noonAccount(), $this->file('ONLY-IN-JEDDAH'));

        $this->assertNull(SalesChannelProductMapping::sole()->remote_quantity, 'the figure published is that of the warehouse the account names');
    }

    public function test_a_row_nobody_asked_about_does_not_look_as_if_it_had_left_noon(): void
    {
        $account = $this->noonAccount();
        $other = $this->listing($account, ['listing_key' => 'OTHER', 'last_seen_at' => now()->subYear()]);
        $this->prices['PARA-500'] = 10;

        $this->find($account, $this->file('PARA-500'));

        $this->assertSame('ACTIVE', $other->refresh()->remote_status);
    }

    public function test_a_second_look_changes_nothing_and_keeps_what_the_answer_does_not_carry(): void
    {
        $this->freezeTime();
        $account = $this->noonAccount();
        $this->prices['PARA-500'] = 10;
        $row = $this->listing($account, ['listing_key' => 'PARA-500', 'status' => SalesChannelProductMapping::MAPPED, 'product_id' => $this->product(), 'external_title' => 'Paracetamol', 'snapshot' => ['publish' => ['stock' => 'ok']]]);
        $file = $this->file('PARA-500');

        $this->find($account, $file);
        $once = $row->refresh()->getAttributes();
        $this->find($account, $file);

        $this->assertSame(['Paracetamol', '62800000', SalesChannelProductMapping::MAPPED], [$row->refresh()->external_title, substr((string) $row->external_barcode, 0, 8), $row->status]);
        $this->assertSame(['stock' => 'ok'], $row->snapshot['publish']);
        $this->assertSame($once, $row->getAttributes());
        $this->assertSame(1, SalesChannelProductMapping::count());
    }

    public function test_a_code_noon_could_not_be_asked_about_is_not_reported_as_unknown(): void
    {
        $this->refused['LOCKED'] = 'INTERNAL';
        $answer = app(NoonConnector::class)->findListings($this->noonAccount(), ['LOCKED', 'NOWHERE']);

        $this->assertSame([[], ['NOWHERE'], ['LOCKED' => 'INTERNAL']], [$answer->found, $answer->holdsNothing, $answer->notAnswered]);
    }

    public function test_when_noon_does_not_answer_nothing_is_recorded_and_the_run_says_it_failed(): void
    {
        $this->pricesAnswer = false;
        $this->stock['WH-RUH-01']['PARA-500'] = 7;

        $this->assertSame(1, $this->find($this->noonAccount(), $this->file('PARA-500')));

        $this->assertSame(0, SalesChannelProductMapping::count());
        $this->assertStringContainsString('Not answered, ask again: 1.', $this->lastOutput);
        $this->assertStringContainsString('holds no price and no stock for: 0.', $this->lastOutput);
    }

    public function test_without_a_file_an_account_asks_about_our_own_products_of_its_country_and_their_variants(): void
    {
        $this->storefrontsAreOn();
        $this->product(code: 'SAUDI-1');
        DB::table('products')->where('id', $this->product(code: 'SAUDI-2'))->update(['variation' => json_encode([['type' => 'Red', 'sku' => 'SAUDI-2-RED', 'price' => 1, 'qty' => 1]])]);
        DB::table('products')->where('id', $this->product(code: 'EMIRATI-1'))->update([StorefrontCatalog::COLUMN => 'AE']);

        $this->find($this->noonAccount());

        $this->assertEqualsCanonicalizing(['SAUDI-1', 'SAUDI-2', 'SAUDI-2-RED'], $this->codesAskedAbout());
    }

    public function test_until_it_is_told_to_ask_it_asks_nothing(): void
    {
        $this->artisan('channels:find-listings', ['account' => $this->noonAccount()->id, 'file' => $this->file('PARA-500')])
            ->expectsOutputToContain('1 item codes')->expectsOutputToContain('Nothing was asked')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_the_code_is_read_from_the_column_the_file_names(): void
    {
        $this->find($this->noonAccount(), $this->file("\xEF\xBB\xBFTitle,Partner SKU,Price\nParacetamol,PARA-500,10\n\"Vitamin, C\",VIT-C,12\nParacetamol,PARA-500,10\n"));

        $this->assertSame(['PARA-500', 'VIT-C'], $this->codesAskedAbout());
    }

    public function test_a_channel_that_lists_its_items_itself_is_not_asked_by_code(): void
    {
        $this->artisan('channels:find-listings', ['account' => $this->trendyolAccount()->id, 'file' => $this->file('PARA-500'), '--ask' => true])
            ->expectsOutputToContain('does not implement FindsListingsByCode')->assertFailed();
    }

    // ---- fixtures ------------------------------------------------------------------------------------------------

    private function find(SalesChannelAccount $account, ?string $file = null): int
    {
        $exit = Artisan::call('channels:find-listings', array_filter(['account' => $account->id, 'file' => $file, '--ask' => true]));
        $this->lastOutput = Artisan::output();

        return $exit;
    }

    private function file(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'codes');
        file_put_contents($path, $content);

        return $this->files[] = $path;
    }

    private function storefrontsAreOn(): void
    {
        if (!Schema::hasColumn('products', StorefrontCatalog::COLUMN)) {
            Schema::table('products', static fn (Blueprint $table) => $table->string(StorefrontCatalog::COLUMN, 2)->nullable()->default('SA'));
        }
        StorefrontCatalog::flush();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true, 'gcc.catalog.country_scoped_codes' => true]);
    }

    /** @return list<string> */
    private function codesAskedAbout(): array
    {
        $prices = Http::recorded(static fn (Request $request): bool => str_ends_with($request->url(), '/pricing/get'));

        return $prices->flatMap(static fn (array $pair): array => array_column($pair[0]->data()['items'], 'partner_sku'))->values()->all();
    }

    /** noon as its reference describes these calls: a 200 whose every item says for itself whether noon holds anything. */
    private function noonAnswers(): void
    {
        $item = fn (array $asked, ?array $held): array => $asked + ($held === null
            ? ['status' => ['status_code' => $this->refused[$asked['partner_sku']] ?? 'NOT_FOUND', 'status_id' => 5]]
            : $held + ['status' => ['status_code' => 'OK', 'status_id' => 0]]);

        Http::fake([
            self::NOON . '/identity/public/v1/api/login' => Http::response('', 200, ['Set-Cookie' => 'noon_session=abc123; Path=/']),
            self::NOON . '/warehouse-platform/v1/warehouses/list' => Http::response(['next_token' => '', 'warehouses' => [['warehouse_code' => 'WH-RUH-01', 'is_active' => true], ['warehouse_code' => 'WH-JED-02', 'is_active' => true]]]),
            self::NOON . '/pricing/v1/pricing/get' => fn (Request $request) => !$this->pricesAnswer ? Http::response([], 500) : Http::response(['items' => array_map(
                fn (array $asked): array => $item($asked, isset($this->prices[$asked['partner_sku']]) ? ['price' => $this->prices[$asked['partner_sku']], 'is_active' => true] : null),
                $request->data()['items'],
            )]),
            self::NOON . '/stock/v1/stock-list' => fn (Request $request) => Http::response(['items' => array_map(
                fn (array $asked): array => $item($asked, isset($this->stock[$asked['warehouse_code']][$asked['partner_sku']]) ? ['qty' => $this->stock[$asked['warehouse_code']][$asked['partner_sku']]] : null),
                $request->data()['items'],
            )]),
        ]);
    }
}
