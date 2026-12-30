<?php

declare(strict_types=1);

namespace Tests\Feature\Pos;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Goods have a name for each language, and the panel calls them by the name of its reader. The till called them by the name the form was written in, so a cashier who
 * works in Arabic sold "Rose cream", and the customer took it home on an Arabic receipt, bought at 03:05 PM.
 */
final class TheTillCallsGoodsAsItsReaderDoesTest extends PosTillTestCase
{
    private const PRODUCT = 861;

    private const CART = 'walk-in-customer-1';

    /** @return array<string, array{string, string, string, string, string}> the till, the language, its direction, and what is read */
    public static function readers(): array
    {
        return [
            'the admin till in Arabic' => [self::ADMIN_TILL, 'sa', 'rtl', 'كريم الورد', '30/12/2026 03:05 م'],
            'the vendor till in Arabic' => [self::VENDOR_TILL, 'sa', 'rtl', 'كريم الورد', '30/12/2026 03:05 م'],
            'the admin till in English' => [self::ADMIN_TILL, 'en', 'ltr', 'Rose cream', '30/12/2026 03:05 PM'],
        ];
    }

    #[DataProvider('readers')]
    public function test_the_bill_the_shelf_and_the_receipt_are_in_one_language(string $till, string $language, string $direction, string $isCalled, string $soldAt): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 5, till: $till);
        DB::table('products')->where('id', self::PRODUCT)->update(['name' => 'Rose cream']);
        DB::table('translations')->insert(['translationable_type' => Product::class, 'translationable_id' => self::PRODUCT, 'locale' => 'sa', 'key' => 'name', 'value' => 'كريم الورد']);
        $this->withSession(['local' => $language, 'direction' => $direction]);

        $bill = $this->addToCartAtTill($till, ['id' => self::PRODUCT, 'quantity' => 1])['cart'];
        self::assertSame($isCalled, $bill[0]['name']);

        $this->placeSaleAtTill($till, 100.0);
        DB::table('orders')->update(['created_at' => '2026-12-30 15:05:00']);
        $this->app->instance('request', Request::create($this->placeOrderUrl($till)));
        $sold = Order::with(['customer', 'details.product'])->firstOrFail();

        $receipt = view('partials.till._receipt', ['order' => $sold])->render();
        self::assertStringContainsString("<bdi>{$isCalled}</bdi>", $receipt);
        self::assertStringContainsString("<span dir=\"ltr\">{$soldAt}</span>", $receipt);

        $onTheShelf = view('partials.till._found', ['product' => Product::findOrFail(self::PRODUCT), 'soldIn' => null])->render();
        self::assertStringContainsString(">{$isCalled}</b>", $onTheShelf);
    }
}
