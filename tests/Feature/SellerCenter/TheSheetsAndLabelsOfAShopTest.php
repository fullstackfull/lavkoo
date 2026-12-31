<?php

namespace Tests\Feature\SellerCenter;

use App\Models\Seller;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\SellerCenter\Counts;
use App\Services\SellerCenter\Lists\OrderList;
use App\Services\SellerCenter\ShippingLabels;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\TestCase;

/**
 * The buttons Export and Print labels of the orders, and Export of the stock movements, give what their screen shows and only of the own shop.
 */
final class TheSheetsAndLabelsOfAShopTest extends TestCase
{
    use BuildsSellerMarketWorld;

    private const OTHER_SHOPS_ORDER = 201;

    private const MILLIMETRES_OF_A_POINT = 25.4 / 72;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->giveOrdersTheColumnsItsWritersWrite();
        $this->giveOrdersTheColumnsTheAnswerCarries();
        Schema::table('products', static function (Blueprint $table): void {
            $table->string('added_by')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('request_status')->default(false);
            $table->boolean('status')->default(true);
            $table->string('product_type', 20)->default('physical');   // 2022_08_11_172839
            $table->integer('current_stock')->nullable();   // installation/backup/database.sql
        });
        Schema::dropIfExists('stock_movements');
        Schema::create('stock_movements', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            foreach (['type', 'reason', 'reference_type', 'created_by_type', 'note'] as $column) {
                $table->string($column)->nullable();
            }
            $table->integer('qty_change')->default(0);
            $table->integer('balance_after')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->timestamps();
        });
        DB::table('orders')->where('id', 101)->update(['order_status' => 'processing', 'shipping_address_data' => $this->anAddress(name: 'Layan Omar')]);
        DB::table('orders')->where('id', 102)->update(['order_status' => 'confirmed', 'payment_method' => 'paytabs', 'payment_status' => 'paid', 'shipping_address_data' => $this->anAddress(name: 'Sami Said')]);
        DB::table('orders')->where('id', 103)->update(['order_status' => 'delivered', 'shipping_address_data' => $this->anAddress(name: 'Long Gone'), 'created_at' => '2026-10-01 10:00:00']);
        $this->actingAs(Seller::query()->findOrFail(self::SELLER), 'seller');
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('stock_movements');
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_the_buttons_lead_to_the_sheet_and_the_labels_of_what_the_screen_shows(): void
    {
        $orders = html_entity_decode((string) $this->get('/vendor/orders?view=ready_to_ship&page=1&size=50')->assertOk()->getContent());
        $movements = html_entity_decode((string) $this->get('/vendor/inventory/movements?type=sale')->assertOk()->getContent());

        $this->assertStringContainsString('/vendor/orders/export?view=ready_to_ship&size=50"', $orders);
        $this->assertStringContainsString('/vendor/orders/labels?view=ready_to_ship&page=1&size=50"', $orders);
        $this->assertStringContainsString('/vendor/inventory/movements/export?type=sale"', $movements);
    }

    public function test_the_menu_counts_the_low_goods_as_the_list_it_leads_to_counts_them(): void
    {
        DB::table('sellers')->where('id', self::SELLER)->update(['stock_limit' => 5]);
        foreach ([0, 1, 5, 6] as $left) {
            DB::table('products')->insert(['name' => "Left {$left}", 'added_by' => 'seller', 'user_id' => self::SELLER, 'current_stock' => $left]);
        }
        DB::table('products')->insert(['name' => 'A file', 'added_by' => 'seller', 'user_id' => self::SELLER, 'current_stock' => 1, 'product_type' => 'digital']);

        $counts = app(Counts::class)->for(SellerPrincipal::owner(seller: Seller::query()->findOrFail(self::SELLER)));

        $this->assertSame(2, $counts['inventory_low']);
        $this->assertSame(1, $counts['orders_ready']);
    }

    /** @return array<string, array{string, list<int>}> */
    public static function whatTheScreenShows(): array
    {
        return [
            'everything' => ['', [105, 104, 103, 102, 101]],
            'a tab' => ['?view=ready_to_ship', [101]],
            'a status' => ['?status=delivered', [103]],
            'the first of all, one to a page' => ['?sort=order&size=25&page=2', [101, 102, 103, 104, 105]],
            'cash at the door' => ['?payment=cash_on_delivery', [105, 104, 103, 101]],
            'the tab of cash at the door' => ['?view=cod', [105, 104, 103, 101]],
            'by card' => ['?payment=digital_payment', [102]],
            'since a day' => ['?date_from=2026-10-15', [105, 104, 102, 101]],
            'until a day' => ['?date_to=2026-10-15', [103]],
            'a word that is looked for' => ['?q=ref-104', [104]],
        ];
    }

    /** @param list<int> $expected */
    #[DataProvider('whatTheScreenShows')]
    public function test_the_sheet_holds_the_orders_of_the_screen_on_all_of_its_pages(string $query, array $expected): void
    {
        $rows = $this->rowsOf($this->get('/vendor/orders/export' . $query));

        $this->assertSame($expected, array_column(array_slice($rows, 1), 0));
        $this->assertCount(13, $rows[0]);
    }

    #[DataProvider('whatTheScreenShows')]
    public function test_the_screen_shows_the_same_orders(string $query, array $expected): void
    {
        $page = (string) $this->get('/vendor/orders' . str_replace('&page=2', '', $query))->assertOk()->getContent();

        foreach ([101, 102, 103, 104, 105] as $order) {
            $this->assertSame(in_array($order, $expected, true), str_contains($page, '<span>' . $order . '</span>'), "order {$order}");
        }
    }

    public function test_a_row_says_what_was_sold_to_whom_and_what_somebody_wrote_is_never_a_formula(): void
    {
        DB::table('users')->where('id', 1)->update(['f_name' => '=1+1', 'l_name' => 'One']);

        $row = $this->rowsOf($this->get('/vendor/orders/export?status=confirmed'))[1];

        $this->assertSame('=1+1 One', $row[2]);
        $this->assertSame(['Riyadh', 1], [$row[3], $row[4]]);
        $this->assertEquals(202, $row[6]);
        $this->assertSame([translate('card'), translate('paid')], [$row[7], $row[8]]);
    }

    public function test_there_is_a_label_for_each_order_of_the_page_that_waits_to_be_carried(): void
    {
        $labels = $this->get('/vendor/orders/labels')->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', (string) $labels->getContent());
        $this->assertSame(2, preg_match_all('~/Type /Page\b(?!s)~', (string) $labels->getContent()));
    }

    public function test_a_label_names_the_sender_the_receiver_and_what_is_collected_at_the_door(): void
    {
        $orders = app(OrderList::class)->waitingForACarrier(self::SELLER, request());
        $paper = view('seller-views.orders.labels', ['orders' => $orders])->render();

        $this->assertSame([102, 101], $orders->pluck('id')->all());
        foreach (['Layan Omar', 'Sami Said', '+966500000001', 'King Fahd Road 1', 'Riyadh', 'code="101"', 'code="102"', translate('cash_on_delivery'), translate('paid')] as $printed) {
            $this->assertStringContainsString($printed, $paper);
        }
        $this->assertSame(1, substr_count($paper, translate('cash_on_delivery')));
        $this->assertSame(1, substr_count($paper, '<pagebreak'), 'each label is a paper of its own');
        $this->assertStringNotContainsString('Long Gone', $paper);
    }

    public function test_the_app_gets_the_same_labels_for_the_orders_it_names_and_none_of_another_shop(): void
    {
        $asked = fn (int ...$orders): TestResponse => $this->sellerApi('GET', 'orders/labels?' . http_build_query(['order_ids' => $orders]));

        $labels = $asked(101, 102, 103, self::OTHER_SHOPS_ORDER)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(2, preg_match_all('~/Type /Page\b(?!s)~', (string) $labels->getContent()));

        DB::table('orders')->where('id', self::OTHER_SHOPS_ORDER)->update(['order_status' => 'confirmed', 'shipping_address_data' => $this->anAddress(name: 'Not Theirs')]);
        $asked(self::OTHER_SHOPS_ORDER)->assertUnprocessable()->assertJsonPath('errors.0.code', 'orders');
        $asked()->assertUnprocessable();
    }

    public function test_the_logo_of_a_label_stands_clear_of_the_line_below_it(): void
    {
        $orders = app(OrderList::class)->waitingForACarrier(self::SELLER, request())->take(1);
        preg_match_all('/stream\r?\n(.*?)endstream/s', app(ShippingLabels::class)->pdf($orders), $streams);
        $label = implode("\n", array_map(static fn (string $stream): string => (string) @gzuncompress($stream), $streams[1]));

        $this->assertSame(1, preg_match('~q [\d.]+ 0 0 [\d.]+ [\d.]+ ([\d.]+) cm /I\d+ Do~', $label, $logo));
        $this->assertGreaterThan(0, preg_match_all('~[\d.]+ ([\d.]+) m [\d.]+ \1 l~', $label, $lines));
        $toTheLine = $logo[1] - max(array_filter(array_map('floatval', $lines[1]), static fn (float $line): bool => $line < $logo[1] + 1));
        $this->assertGreaterThan(2, $toTheLine * self::MILLIMETRES_OF_A_POINT, 'the line runs through the last word of the logo');
    }

    public function test_a_page_without_an_order_to_send_says_so(): void
    {
        $this->get('/vendor/orders/labels?view=delivered')
            ->assertRedirect(route('seller.orders.index', ['view' => 'delivered']))
            ->assertSessionHas('warning', translate('no_order_on_this_page_is_waiting_to_be_shipped'));
    }

    public function test_the_sheet_of_the_movements_holds_the_type_of_the_screen_and_only_the_own_shops(): void
    {
        DB::table('products')->insert([
            ['id' => 71, 'name' => 'Own', 'added_by' => 'seller', 'user_id' => self::SELLER],
            ['id' => 72, 'name' => 'Another', 'added_by' => 'seller', 'user_id' => self::OTHER_SELLER],
        ]);
        foreach ([[71, self::SELLER, 'sale', -2, 8], [71, self::SELLER, 'adjustment', 5, 13], [72, self::OTHER_SELLER, 'sale', -1, 3]] as [$product, $seller, $type, $change, $balance]) {
            DB::table('stock_movements')->insert([
                'product_id' => $product, 'seller_id' => $seller, 'type' => $type, 'qty_change' => $change, 'balance_after' => $balance,
                'created_at' => '2026-11-01 10:00:00', 'updated_at' => '2026-11-01 10:00:00',
            ]);
        }

        $all = array_slice($this->rowsOf($this->get('/vendor/inventory/movements/export')), 1);
        $sales = array_slice($this->rowsOf($this->get('/vendor/inventory/movements/export?type=sale')), 1);

        $this->assertSame([['Own', 5, 8, 13], ['Own', -2, 10, 8]], array_map(static fn (array $row): array => [$row[2], $row[4], $row[5], $row[6]], $all));
        $this->assertSame([-2], array_column($sales, 4));
    }

    public function test_a_member_of_the_staff_needs_the_permission_of_the_page(): void
    {
        foreach (['/vendor/orders/export', '/vendor/orders/labels'] as $address) {
            $this->withoutTheRight(address: $address, granted: ['products.view']);
        }
        $this->withoutTheRight(address: '/vendor/inventory/movements/export', granted: ['orders.view']);
    }

    /** @param list<string> $granted */
    private function withoutTheRight(string $address, array $granted): void
    {
        $staff = $this->insertStaff(
            sellerId: self::SELLER,
            roleId: $this->insertRole(sellerId: self::SELLER, name: 'Other work', permissions: $granted),
            token: 'staff-token-that-is-longer-than-thirty-characters' . $address,
        );

        $this->withSession(['seller_staff_id' => $staff])->get($address)->assertForbidden();
    }

    public function test_a_sheet_says_what_it_is_what_it_was_asked_for_and_in_which_money(): void
    {
        $sheet = $this->sheetOf($this->get('/vendor/orders/export?status=confirmed&date_from=2026-10-15'));
        $head = implode("\n", array_map(static fn (int $row): string => $sheet->getCell('A' . $row)->getFormattedValue() . $sheet->getCell('C' . $row)->getFormattedValue(), [1, 2]));

        foreach ([translate('order_List'), translate('confirmed'), translate('placed_from') . ': ' . dateForItsReaders(date: '2026-10-15', format: 'j F Y')] as $said) {
            $this->assertStringContainsString($said, $head);
        }
        $this->assertMatchesRegularExpression('/202\.00/', $sheet->getCell('G4')->getFormattedValue());
    }

    private function sheetOf(TestResponse $answer): Worksheet
    {
        $answer->assertOk();
        Cell::setValueBinder(new DefaultValueBinder());

        return IOFactory::load($answer->baseResponse->getFile()->getPathname())->getActiveSheet();
    }

    /** @return list<list<mixed>> the headings and what stands under them */
    private function rowsOf(TestResponse $answer): array
    {
        $rows = [];
        foreach ($this->sheetOf($answer)->getRowIterator() as $row) {
            $rows[] = array_map(static fn (Cell $cell): mixed => $cell->getValue(), iterator_to_array($row->getCellIterator(), preserve_keys: false));
        }
        $headings = array_key_first(array_filter($rows, static fn (array $row): bool => filled($row[0]) && filled($row[1])));

        return array_slice($rows, $headings);
    }

    private function anAddress(string $name): string
    {
        return (string) json_encode(['contact_person_name' => $name, 'phone' => '+966500000001', 'address' => 'King Fahd Road 1', 'city' => 'Riyadh', 'zip' => '12211', 'country' => 'Saudi Arabia']);
    }
}
