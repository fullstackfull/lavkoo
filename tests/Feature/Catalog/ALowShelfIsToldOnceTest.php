<?php

namespace Tests\Feature\Catalog;

use App\Events\RestockProductNotificationEvent;
use App\Mail\LowShelvesMail;
use App\Models\LowShelf;
use App\Models\Product;
use App\Services\Catalog\LowShelves;
use App\Services\Catalog\ProductShelf;
use App\Services\Marketplace\InventoryService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Pos\PosTillTestCase;

/** The house hears once of its own goods that run low, by the letters it chose, and who waits for a product hears of it from whatever put it back on the shelf. */
final class ALowShelfIsToldOnceTest extends PosTillTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2027_05_11_100100_add_at_how_many_a_product_runs_low.php'))->up();
        foreach (['restock_products' => 'product_id', 'restock_product_customers' => 'restock_product_id'] as $table => $of) {
            Schema::dropIfExists($table);
            Schema::create($table, static function (Blueprint $columns) use ($of): void {
                $columns->id();
                $columns->unsignedBigInteger($of);
                $columns->string('variant')->nullable();
                $columns->unsignedBigInteger('customer_id')->nullable();
                $columns->timestamps();
            });
        }
        if (!Schema::hasColumn('sellers', 'stock_limit')) {
            Schema::table('sellers', static fn (Blueprint $columns) => $columns->integer('stock_limit')->default(0));
        }
        $this->say(['stock_limit' => '5', 'company_email' => 'house@example.test']);
        $this->shelfProduct(id: 1, stock: 10, price: 40);
        $this->shelfProduct(id: 2, stock: 10, price: 40);
        $this->shelfProduct(id: 3, stock: 10, till: self::VENDOR_TILL, price: 40);
        DB::table('products')->update(['request_status' => 1]);
        Mail::fake();
        Carbon::setTestNow('2027-05-11 06:00:00');
    }

    public function test_no_letter_goes_out_until_somebody_chooses_one(): void
    {
        $this->sell(product: 1, pieces: 6);
        app(LowShelves::class)->sendWhatIsDue();

        Mail::assertNothingSent();
        $this->assertSame([1 => 4], LowShelf::pluck('left', 'product_id')->all());
    }

    public function test_a_shelf_that_runs_low_is_told_once_and_again_after_it_was_filled(): void
    {
        $this->say([LowShelves::SETTING => LowShelves::AT_ONCE]);
        $this->sell(product: 1, pieces: 6);
        $this->sell(product: 3, pieces: 6);
        $this->sell(product: 2, pieces: 2);
        app(LowShelves::class)->sendWhatIsDue();
        $this->sell(product: 1, pieces: 1);
        app(LowShelves::class)->sendWhatIsDue();

        Mail::assertSent(LowShelvesMail::class, 1);
        Mail::assertSent(static fn (LowShelvesMail $letter): bool => $letter->hasTo('house@example.test') && $letter->shelves->pluck('product_id')->all() === [1]);

        app(InventoryService::class)->adjust(productId: 1, delta: 20, reason: 'count_correction');
        $this->assertSame(0, LowShelf::count());
        $this->sell(product: 1, pieces: 20);
        app(LowShelves::class)->sendWhatIsDue();
        Mail::assertSent(LowShelvesMail::class, 2);
    }

    public function test_the_morning_has_one_letter_with_everything_that_is_low(): void
    {
        $this->say([LowShelves::SETTING => LowShelves::DAILY, LowShelves::ADDRESS => 'stock@example.test']);
        DB::table('products')->where('id', 1)->update(['current_stock' => 0]);
        app(LowShelves::class)->sendWhatIsDue();
        Mail::assertNothingSent();

        Carbon::setTestNow('2027-05-11 08:01:00');
        app(LowShelves::class)->sendWhatIsDue();
        app(LowShelves::class)->sendWhatIsDue();
        Mail::assertSent(LowShelvesMail::class, 1);
        Mail::assertSent(static fn (LowShelvesMail $letter): bool => $letter->hasTo('stock@example.test') && $letter->isTheMorning && $letter->shelves->sole()->product->code === 'CODE1');

        Carbon::setTestNow('2027-05-12 09:00:00');
        app(LowShelves::class)->sendWhatIsDue();
        Mail::assertSent(LowShelvesMail::class, 2);
    }

    public function test_a_product_may_have_its_own_number(): void
    {
        DB::table('products')->where('id', 1)->update(['low_stock_at' => 9]);
        DB::table('products')->where('id', 2)->update(['low_stock_at' => 0]);
        $this->sell(product: 1, pieces: 1);
        $this->sell(product: 2, pieces: 9);

        $this->assertSame([1], LowShelf::pluck('product_id')->all());
        $this->assertSame(1, ProductShelf::count(products: Product::withoutGlobalScopes()->where('added_by', 'admin'))['low']);
        $this->assertSame(['low_stock_at' => null], array_intersect_key(Product::withoutGlobalScopes()->find(1)->toArray(), ['low_stock_at' => true]));
    }

    public function test_who_waits_hears_of_a_correction_and_a_receipt_as_of_a_form(): void
    {
        Event::fake([RestockProductNotificationEvent::class]);
        DB::table('products')->whereIn('id', [1, 2])->update(['current_stock' => 0]);
        DB::table('products')->where('id', 2)->update(['variation' => json_encode([['type' => 'S', 'price' => 40, 'sku' => 's', 'qty' => 0], ['type' => 'M', 'price' => 40, 'sku' => 'm', 'qty' => 0]])]);
        DB::table('restock_products')->insert([['product_id' => 1, 'variant' => null], ['product_id' => 2, 'variant' => 'S'], ['product_id' => 2, 'variant' => 'M']]);

        app(InventoryService::class)->adjust(productId: 1, delta: 3, reason: 'count_correction');
        DB::transaction(static fn () => app(InventoryService::class)->shelve(locked: DB::table('products')->find(2), units: 4, variant: 'M'));

        $this->assertSame(['S'], DB::table('restock_products')->pluck('variant')->all());
        Event::assertDispatchedTimes(RestockProductNotificationEvent::class, 2);
    }

    private function sell(int $product, int $pieces): void
    {
        DB::transaction(static fn () => app(InventoryService::class)->takeForSale(productId: $product, quantity: $pieces));
    }

    private function say(array $settings): void
    {
        foreach ($settings as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }
        cacheRemoveByType(type: 'business_settings');
    }
}
