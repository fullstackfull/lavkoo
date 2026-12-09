<?php

namespace Tests\Feature\Inventory;

use App\Http\Controllers\Admin\Marketplace\InventoryAdjustmentController;
use App\Models\StockMovement;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerApiWorld;
use Tests\TestCase;

/**
 * `stock_movements.reason` holds one of seven words, and the admin screen that writes it asked for any sixty characters.
 *
 * The screen builds its own form from the list: `InventoryAdjustmentController::index()` hands the blade
 * `'reasons' => StockMovement::REASONS` and `resources/views/admin-views/marketplace/inventory-adjustments.blade.php:45` is a CLOSED
 * `<select name="reason">` over exactly those seven. Its own `adjust()` then validated `'reason' => 'required|string|max:60'` and passed
 * the word to `InventoryService::adjust(reason:)`, which writes the column.
 *
 * The seller app's twin over the same column has always asked for the list:
 * `RestAPI/v3/seller/SellerInventoryController::adjustStock()` spells `'required|string|in:' . implode(',', StockMovement::REASONS)`.
 *
 * What an unknown word costs here is narrower than it looks, and this is the measured answer rather than the guessed one: the screen
 * has no reason FILTER -- only a movement-type one -- so a word outside the seven cannot be reached by a hand-made POST and then hidden
 * from a filter. What it does is render in the history as `translate($m->reason)`, i.e. as a raw word no locale carries, and sit in the
 * column that two writers were meant to agree about. The bound is worth having because the asymmetry is the defect: one writer of a
 * column spelled out the vocabulary and the other did not.
 *
 * The spelling follows the twin -- `'required|string|in:' . implode(...)` rather than `Rule::in(...)` -- so the two writers of this one
 * column read alike.
 */
class AStockAdjustmentsReasonIsOneOfTheSevenTest extends TestCase
{
    use BuildsSellerApiWorld;

    private const PRODUCT = 10;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerApiWorld();

        $this->createSellerApiTable('products', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('added_by')->nullable();
            $table->string('name')->nullable();
            $table->integer('current_stock')->default(0);
            $table->timestamps();
        });

        $this->createSellerApiTable('stock_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            foreach (['type', 'reason', 'reference_type', 'created_by_type'] as $column) {
                $table->string($column)->nullable();
            }
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->integer('qty_change')->default(0);
            $table->integer('balance_after')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        DB::table('products')->insert([
            'id' => self::PRODUCT, 'name' => 'A product', 'added_by' => 'admin', 'user_id' => 1, 'current_stock' => 40,
        ]);
    }

    /** Words a hand-made POST can carry that are not one of the seven. */
    public static function wordsThatAreNotAReason(): iterable
    {
        yield 'a word of its own'           => ['banana'];
        yield 'a real word mis-cased'       => ['Damage'];
        yield 'a real word with a space'    => ['damage '];
        yield 'a word with the right start' => ['damage_in_transit'];
        yield 'a movement type, not a reason' => [StockMovement::TYPE_ADJUSTMENT];
    }

    #[DataProvider('wordsThatAreNotAReason')]
    public function test_the_admin_screen_refuses_a_reason_that_is_not_one_of_the_seven(string $word): void
    {
        $refused = $this->adjustStockBy(-5, $word);

        $this->assertSame(['reason'], array_keys($refused->errors()));
        $this->assertSame(40, $this->stockOfTheProduct(), 'and the stock did not move');
        $this->assertSame(0, DB::table('stock_movements')->count(), 'nor was a movement recorded');
    }

    public function test_the_screen_still_writes_every_one_of_the_seven(): void
    {
        foreach (StockMovement::REASONS as $reason) {
            DB::table('products')->where('id', self::PRODUCT)->update(['current_stock' => 40]);
            DB::table('stock_movements')->delete();

            $this->adjustStockBy(-5, $reason);

            $this->assertSame(35, $this->stockOfTheProduct(), $reason . ' is one of the seven, so the stock moved');
            $this->assertSame($reason, DB::table('stock_movements')->value('reason'), $reason . ' was written to the column');
        }
    }

    public function test_an_empty_reason_is_still_refused(): void
    {
        $this->assertSame(['reason'], array_keys($this->adjustStockBy(-5, '')->errors()));
        $this->assertSame(40, $this->stockOfTheProduct());
    }

    public function test_both_writers_of_the_column_ask_the_one_list(): void
    {
        foreach ([
            'app/Http/Controllers/Admin/Marketplace/InventoryAdjustmentController.php',
            'app/Http/Controllers/RestAPI/v3/seller/SellerInventoryController.php',
        ] as $path) {
            $source = (string) file_get_contents(base_path($path));

            $this->assertStringContainsString("implode(',', StockMovement::REASONS)", $source,
                $path . ' asks the model that owns the column');
            $this->assertStringNotContainsString("'reason' => 'required|string|max:60'", $source,
                $path . ' no longer takes any sixty characters');
        }
    }

    public function test_the_screens_own_form_offers_exactly_the_seven_it_now_asks_for(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/admin-views/marketplace/inventory-adjustments.blade.php'));

        $this->assertStringContainsString('<select name="reason"', $blade,
            'the reason control is a closed select, which is why asking for any sixty characters was the mismatch');
        $this->assertStringContainsString('@foreach ($reasons as $r)', $blade);

        $controller = (string) file_get_contents(base_path('app/Http/Controllers/Admin/Marketplace/InventoryAdjustmentController.php'));
        $this->assertStringContainsString("'reasons' => StockMovement::REASONS", $controller,
            'and the list the form is built from is the same constant the writer now asks for');

        $this->assertSame(
            ['count_correction', 'damage', 'loss', 'theft', 'found', 'expiry', 'other'],
            StockMovement::REASONS,
        );
    }

    private function adjustStockBy(int $quantity, string $reason): ValidationException
    {
        $request = Request::create('/admin/marketplace/inventory-adjustments/adjust', 'POST', [
            'product_id' => self::PRODUCT,
            'direction' => $quantity < 0 ? 'decrease' : 'increase',
            'quantity' => abs($quantity),
            'reason' => $reason,
        ], server: ['HTTP_REFERER' => 'http://localhost/admin/marketplace/inventory-adjustments']);

        try {
            app(InventoryAdjustmentController::class)->adjust($request);
        } catch (ValidationException $refused) {
            return $refused;
        }

        return ValidationException::withMessages([]);
    }

    private function stockOfTheProduct(): int
    {
        return (int) DB::table('products')->where('id', self::PRODUCT)->value('current_stock');
    }
}
