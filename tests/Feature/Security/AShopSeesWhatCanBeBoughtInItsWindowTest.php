<?php

namespace Tests\Feature\Security;

use App\Models\Product;
use App\Services\Catalog\ShopWindow;
use App\Services\Catalog\WhyItCameBack;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The list of a shop's products says what a customer can buy and why the rest cannot be bought, for its own products and for no other shop's. */
class AShopSeesWhatCanBeBoughtInItsWindowTest extends VendorPanelTestCase
{
    private const SOLD_OUT = 11;

    private const LOW = 12;

    private const HIDDEN = 13;

    private const WAITING = 14;

    private const SENT_BACK = 15;

    private const A_FILE = 16;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::hasTable('product_moderation_events') || Schema::create('product_moderation_events', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('action');
            $table->json('reason_codes')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
        DB::table('sellers')->update(['stock_limit' => 3]);
        foreach ([
            self::SOLD_OUT => ['current_stock' => 0],
            self::LOW => ['current_stock' => 2],
            self::HIDDEN => ['status' => 0],
            self::WAITING => ['request_status' => 0, 'status' => 0],
            self::SENT_BACK => ['request_status' => 2, 'status' => 0],
            self::A_FILE => ['product_type' => 'digital', 'current_stock' => 0],
        ] as $id => $overrides) {
            $this->insertProduct(id: $id, userId: self::SELLER, addedBy: 'seller', name: 'Product ' . $id, overrides: $overrides + ['product_type' => 'physical']);
        }
        DB::table('products')->whereIn('id', [self::OWN_PRODUCT, self::OTHER_SELLERS_PRODUCT, self::IN_HOUSE_PRODUCT])->update(['product_type' => 'physical']);
    }

    public function test_each_product_of_the_shop_is_counted_in_its_place_and_no_other_shops_is(): void
    {
        $window = ShopWindow::of(sellerId: self::SELLER);

        $this->assertSame(
            ['for_sale' => 3, 'low' => 1, 'sold_out' => 1, 'hidden' => 1, 'waiting' => 1, 'sent_back' => 1],
            array_diff_key($window, ['goods' => null]),
        );
        $this->assertSame([self::A_FILE, self::LOW, self::OWN_PRODUCT], $window['goods']->modelKeys());
    }

    public function test_the_filter_shows_what_its_figure_counted_and_every_row_says_the_same(): void
    {
        $own = static fn () => Product::query()->where(['added_by' => 'seller', 'user_id' => self::SELLER]);

        foreach (['for_sale' => [self::OWN_PRODUCT, self::LOW, self::A_FILE], 'low' => [self::LOW], 'sold_out' => [self::SOLD_OUT], 'hidden' => [self::HIDDEN]] as $state => $expected) {
            $this->assertSame($expected, ShopWindow::narrow(products: $own(), state: $state)->orderBy('id')->pluck('id')->all(), $state);
        }
        foreach ([self::OWN_PRODUCT => 'for_sale', self::SOLD_OUT => 'sold_out', self::LOW => 'low', self::HIDDEN => 'hidden', self::WAITING => 'waiting', self::SENT_BACK => 'sent_back', self::A_FILE => 'for_sale'] as $id => $state) {
            $this->assertSame($state, ShopWindow::stateOf(product: Product::query()->findOrFail($id)), (string) $id);
        }
        $this->assertNull(ShopWindow::asked(state: 'everything'));
        $this->assertNull(ShopWindow::asked(state: ['sold_out']));
    }

    public function test_the_last_answer_of_the_platform_is_the_reason_that_stands(): void
    {
        foreach (['rejected' => ['["price_issue"]', null], 'needs_changes' => ['["missing_image"]', 'Take a brighter picture']] as $action => [$reasons, $note]) {
            DB::table('product_moderation_events')->insert(['product_id' => self::SENT_BACK, 'action' => $action, 'reason_codes' => $reasons, 'note' => $note, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->assertSame(
            [self::SENT_BACK => ['reasons' => ['missing_image'], 'note' => 'Take a brighter picture', 'mayBeMended' => true]],
            WhyItCameBack::of(products: Product::query()->whereIn('id', [self::OWN_PRODUCT, self::SENT_BACK])->get()),
        );
    }

    public function test_a_shop_reads_its_own_product_beside_the_list_and_not_another_shops(): void
    {
        $this->signInAs(self::SELLER);

        $this->getJson(route('vendor.products.quick-view', ['id' => self::OTHER_SELLERS_PRODUCT]))->assertNotFound();
        $this->getJson(route('vendor.products.quick-view', ['id' => self::IN_HOUSE_PRODUCT]))->assertNotFound();
    }

    public function test_the_switch_of_a_row_is_told_that_it_was_saved(): void
    {
        $this->signInAs(self::SELLER)->withoutMiddleware(ValidateCsrfToken::class);

        $this->postJson(route('vendor.products.status-update'), ['id' => self::HIDDEN, 'status' => 1])->assertOk()->assertJson(['success' => 1, 'status' => 1]);
        $this->assertSame(1, (int) DB::table('products')->where('id', self::HIDDEN)->value('status'));
    }
}
