<?php

namespace Tests\Feature\Pos;

use App\Models\Order;
use App\Models\Seller;
use App\Models\Shop;
use App\Services\Notification\LetterBrand;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** A shop that never uploaded a picture handed its customers a receipt with the grey tile of a missing one at its head. */
final class AReceiptShowsThePictureOfAShopOnlyWhereThereIsOneTest extends TestCase
{
    use SetsAnOperatingRule;

    private const PICTURE = 'the-picture-of-the-shop.webp';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->operatingRule(key: 'language', value: []);
        $this->plainTable(name: 'currencies', columns: 'id code symbol exchange_rate');
        DB::table('currencies')->insert(['id' => 1, 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1]);
        $this->operatingRule(key: 'system_default_currency', value: 1);
        $this->plainTable(name: 'shops', columns: 'id name author_type seller_id image image_storage_type');
        DB::table('shops')->insert(['id' => 1, 'name' => 'Jasmine House', 'author_type' => 'admin', 'image' => self::PICTURE, 'image_storage_type' => 'public']);
        Cache::flush();
    }

    public function test_the_receipt_opens_with_the_mark_of_the_platform_where_the_shop_has_no_picture(): void
    {
        $this->assertSame([basename(LetterBrand::logo())], $this->picturesAtTheHeadOf(paper: $this->receipt()));
    }

    public function test_the_receipt_opens_with_the_picture_of_the_shop_where_it_has_one(): void
    {
        $this->thePictureIsThere();

        $this->assertSame([self::PICTURE], $this->picturesAtTheHeadOf(paper: $this->receipt()));
    }

    #[DataProvider('shops')]
    public function test_the_page_of_the_sale_shows_the_name_of_the_shop_alone_where_it_has_no_picture(string $soldBy, string $itsName): void
    {
        $slip = $this->slip(soldBy: $soldBy);

        $this->assertSame([], $this->picturesAtTheHeadOf(paper: $slip));
        $this->assertStringContainsString($itsName, $slip);
    }

    #[DataProvider('shops')]
    public function test_the_page_of_the_sale_shows_the_picture_of_the_shop_beside_its_name_where_it_has_one(string $soldBy, string $itsName): void
    {
        $this->thePictureIsThere();

        $slip = $this->slip(soldBy: $soldBy);

        $this->assertSame([self::PICTURE], $this->picturesAtTheHeadOf(paper: $slip));
        $this->assertStringContainsString($itsName, $slip);
    }

    public static function shops(): array
    {
        return ['a shop of a seller' => ['seller', 'Hamad'], 'the store of the platform' => ['admin', 'Jasmine House']];
    }

    public function test_who_listens_to_the_page_is_told_that_the_slip_is_the_receipt_of_the_sale(): void
    {
        session(['local' => 'sa', 'direction' => 'rtl']);

        $this->assertStringContainsString('aria-label="فاتورة البيع"', $this->slip(soldBy: 'seller'));
    }

    private function thePictureIsThere(): void
    {
        Storage::disk('public')->put('shop/' . self::PICTURE, 'a picture');
    }

    private function receipt(): string
    {
        return view('vendor-views.pos.order.invoice', ['order' => $this->sale(soldBy: 'seller'), 'shop' => $this->shop(), 'isOnlyRead' => true])->render();
    }

    private function slip(string $soldBy): string
    {
        $sale = $this->sale(soldBy: $soldBy);

        return view('vendor-views.pos.order._slip', ['order' => $sale, 'sums' => OrderManager::getOrderTotalPriceSummary(order: $sale)])->render();
    }

    private function sale(string $soldBy): Order
    {
        $sale = (new Order(['order_type' => 'POS', 'payment_method' => 'cash']))->forceFill(['id' => 100163, 'seller_is' => $soldBy]);

        return $sale->setRelation('details', collect())->setRelation('customer', null)->setRelation('seller', (new Seller)->setRelation('shop', $this->shop()));
    }

    private function shop(): Shop
    {
        return (new Shop)->forceFill(['name' => 'Hamad', 'image' => self::PICTURE, 'image_storage_type' => 'public']);
    }

    /** @return list<string> */
    private function picturesAtTheHeadOf(string $paper): array
    {
        $this->assertSame(1, preg_match('#<header>.*?</header>#s', $paper, $head));
        preg_match_all('#<img [^>]*src="([^"]*)"#', $head[0], $pictures);

        return array_map(basename(...), $pictures[1]);
    }
}
