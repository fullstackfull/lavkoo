<?php

namespace Tests\Feature\SellersSupervised;

use App\Events\ProductRequestStatusUpdateEvent;
use App\Models\Admin;
use App\Models\ProductChange;
use App\Services\Marketplace\ProductReview\PartsOfAProduct;
use App\Services\Marketplace\ProductReview\ProductChangeReview;
use App\Services\Marketplace\ProductReview\WhatIsLookedAt;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\WholeShop;

/** What a seller changes on an approved product waits for the administration where the shop wants it, and the approved product stays on sale meanwhile. */
class AChangeOfAnApprovedProductIsLookedAtTest extends SupervisedSellersTestCase
{
    use SavesProductsAsASeller;

    private const ELSE = ['name' => 'Another thing', 'description' => 'Other words', 'images' => ['one.webp', 'new.webp'], 'category_id' => 2, 'brand_id' => 2, 'unit_price' => 80, 'current_stock' => 7];

    protected function setUp(): void
    {
        parent::setUp();
        $this->layAPlainProduct();
        DB::table('product_changes')->delete();
        DB::table('brands')->insertOrIgnore(['id' => 2, 'name' => 'Other brand', 'slug' => 'brand-2', 'status' => 1]);
        Event::fake([ProductRequestStatusUpdateEvent::class]);
    }

    private function lookAt(string ...$parts): void
    {
        $this->say([WhatIsLookedAt::SETTING => $parts]);
    }

    /** @return array<string, mixed> what a customer meets */
    private function onSale(): array
    {
        $row = DB::table('products')->where('id', WholeShop::PRODUCT)->first();

        return [
            'name' => $row->name, 'description' => $row->details, 'category_id' => PartsOfAProduct::categoriesOf(['columns' => ['category_ids' => $row->category_ids]])[0], 'brand_id' => (int) $row->brand_id,
            'images' => array_values(PartsOfAProduct::picturesOf(['columns' => ['images' => $row->images]])), 'unit_price' => (float) $row->unit_price, 'current_stock' => (int) $row->current_stock, 'request_status' => (int) $row->request_status,
        ];
    }

    private function change(): ?ProductChange
    {
        return app(ProductChangeReview::class)->waitingFor(WholeShop::PRODUCT);
    }

    #[DataProvider('everyDoor')]
    public function test_as_shipped_a_change_is_on_sale_at_once(string $door): void
    {
        $this->save($door, self::ELSE)->assertSessionHasNoErrors();

        $this->assertSame(['Another thing', 'Other words', 2, 2], array_values(array_slice($this->onSale(), 0, 4)));
        $this->assertNull($this->change());
    }

    #[DataProvider('everyDoor')]
    public function test_the_approved_product_stays_on_sale_while_its_change_waits(string $door): void
    {
        $this->lookAt(...PartsOfAProduct::ALL);
        $answer = $this->save($door, self::ELSE)->assertSessionHasNoErrors();

        $this->assertSame(
            ['name' => 'Lamp', 'description' => 'A lamp', 'category_id' => 1, 'brand_id' => 1, 'images' => ['one.webp', 'two.webp'], 'unit_price' => 80.0, 'current_stock' => 7, 'request_status' => 1],
            $this->onSale(),
            'the price and the stock are the sellers own, the rest is what was approved',
        );
        $change = $this->change();
        $this->assertSame([WholeShop::SHOP_ID, $door === 'panel' ? 'panel' : 'app'], [$change->seller_id, $change->source]);
        // The panel's form has no list of pictures; it adds and removes them one by one.
        $this->assertEqualsCanonicalizing($door === 'panel' ? array_diff(PartsOfAProduct::ALL, [PartsOfAProduct::PICTURES]) : PartsOfAProduct::ALL, $change->parts());
        $this->assertSame('Another thing', $change->after['name']['columns']['name']);
        if ($door !== 'panel') {
            $answer->assertOk()->assertJsonPath('waiting_change.state', 'waiting')->assertJsonPath('waiting_change.values.name', 'Another thing');
        }
    }

    public function test_only_what_the_shop_chose_waits(): void
    {
        $this->lookAt(PartsOfAProduct::NAME);
        $this->save('v3', self::ELSE)->assertOk();

        $this->assertSame(['Lamp', 'Other words', 2, 2, ['one.webp', 'new.webp']], array_values(array_slice($this->onSale(), 0, 5)));
        $this->assertSame([PartsOfAProduct::NAME], $this->change()->parts());
    }

    #[DataProvider('everyDoor')]
    public function test_the_same_product_saved_again_asks_for_nothing(string $door): void
    {
        $this->lookAt(...PartsOfAProduct::ALL);
        $this->save($door, ['images' => ['two.webp', 'one.webp'], 'unit_price' => 90])->assertSessionHasNoErrors();

        $this->assertNull($this->change());
        $this->assertSame(90.0, $this->onSale()['unit_price']);
    }

    #[DataProvider('everyDoor')]
    public function test_a_product_goes_into_a_category_that_asks_for_a_look_only_after_it(string $door): void
    {
        DB::table('category_governance')->insert(['category_id' => 2, 'requires_moderation' => 1]);
        $this->save($door, ['category_id' => 2, 'name' => 'Another thing'])->assertSessionHasNoErrors();

        $this->assertSame([1, 'Another thing'], [$this->onSale()['category_id'], $this->onSale()['name']]);
        $this->assertSame([PartsOfAProduct::CATEGORY], $this->change()->parts());
    }

    public function test_an_app_that_does_not_know_of_changes_undoes_none_by_sending_what_is_on_sale(): void
    {
        $this->lookAt(...PartsOfAProduct::ALL);
        $this->save('v3', ['name' => 'Another thing'])->assertOk();
        $this->save('v3', ['unit_price' => 70])->assertOk();
        $this->save('v3', ['brand_id' => 2])->assertOk();

        $this->assertSame(70.0 + 30, $this->onSale()['unit_price']);
        $this->assertSame(1, ProductChange::query()->count());
        $this->assertEqualsCanonicalizing([PartsOfAProduct::NAME, PartsOfAProduct::BRAND], $this->change()->parts());
        $this->assertSame('Another thing', $this->change()->after['name']['columns']['name']);
    }

    public function test_the_form_of_the_app_opens_with_what_its_seller_asked_for_when_it_says_so(): void
    {
        $this->lookAt(...PartsOfAProduct::ALL);
        $this->save('v3', self::ELSE)->assertOk();
        $app = $this->withToken(WholeShop::SHOP_TOKEN);
        $edit = '/api/v3/seller/products/edit/' . WholeShop::PRODUCT;
        $pictures = '/api/v3/seller/products/get-product-images/' . WholeShop::PRODUCT;

        $app->getJson($edit)->assertOk()->assertJsonPath('name', 'Lamp');
        $app->getJson($edit . '?as=asked')->assertOk()->assertJsonPath('name', 'Another thing')->assertJsonPath('waiting_change.state', 'waiting');
        $this->assertStringNotContainsString('new.webp', $app->getJson($pictures)->assertOk()->getContent());
        $this->assertStringContainsString('new.webp', $app->getJson($pictures . '?as=asked')->assertOk()->getContent());
        $this->assertSame('Lamp', $this->onSale()['name'], 'nothing is saved by reading it');
    }

    #[DataProvider('everyDoor')]
    public function test_a_form_that_shows_the_change_goes_on_from_it(string $door): void
    {
        $this->lookAt(...PartsOfAProduct::ALL);
        $this->save($door, ['name' => 'Another thing', 'brand_id' => 2]);
        $id = $this->change()->id;

        $this->save($door, ['name' => 'A third thing', 'waiting_change' => $id]);
        $this->assertSame([$id, [PartsOfAProduct::NAME], 'A third thing'], [$this->change()->id, $this->change()->parts(), $this->change()->after['name']['columns']['name']]);

        $this->save($door, ['waiting_change' => $id]);
        $this->assertNull($this->change(), 'the seller wrote what is on sale, so nothing is asked for');
        $this->assertSame(['Lamp', 1], [$this->onSale()['name'], $this->onSale()['brand_id']]);
    }

    public function test_a_form_that_is_refused_leaves_the_product_and_the_change_as_they_are(): void
    {
        $this->lookAt(...PartsOfAProduct::ALL);
        $this->save('panel', ['name' => 'Another thing']);
        $id = $this->change()->id;

        $this->save('panel', ['name' => 'A third thing', 'unit_price' => -1, 'waiting_change' => $id])->assertJsonPath('errors.0.error_code', 'unit_price');
        $this->save('v3', ['name' => 'A third thing', 'unit_price' => -1, 'waiting_change' => $id])->assertForbidden();

        $this->assertSame(['Lamp', 'Another thing'], [$this->onSale()['name'], $this->change()->after['name']['columns']['name']]);
    }

    public function test_the_words_of_every_language_wait_and_arrive_together(): void
    {
        $this->say(['pnc_language' => ['en', 'sa']]);
        DB::table('translations')->insert(['translationable_type' => 'App\Models\Product', 'translationable_id' => WholeShop::PRODUCT, 'locale' => 'sa', 'key' => 'name', 'value' => 'مصباح']);
        $this->lookAt(PartsOfAProduct::NAME, PartsOfAProduct::DESCRIPTION);
        $this->asTheShop()->post('/vendor/products/update/' . WholeShop::PRODUCT, [
            'name' => ['Lamp', 'شيء آخر'], 'description' => ['A lamp', ''], 'lang' => ['en', 'sa'], 'category_id' => 1, 'brand_id' => 1, 'product_type' => 'physical', 'unit' => 'pc', 'tax' => 0, 'tax_type' => 'percent',
            'tax_model' => 'exclude', 'discount' => 0, 'discount_type' => 'flat', 'minimum_order_qty' => 1, 'shipping_cost' => 0, 'unit_price' => 100, 'current_stock' => 50, 'code' => 'CODE' . WholeShop::PRODUCT,
        ])->assertSessionHasNoErrors();
        $arabic = static fn (): string => DB::table('translations')->where(['translationable_id' => WholeShop::PRODUCT, 'locale' => 'sa', 'key' => 'name'])->value('value');

        $this->assertSame('مصباح', $arabic());
        $this->assertSame([PartsOfAProduct::NAME], $this->change()->parts());
        $this->asTheOwner()->get('/admin/marketplace/product-changes/' . WholeShop::PRODUCT . '/' . $this->change()->id)->assertOk()->assertSee('مصباح')->assertSee('شيء آخر');
        $this->accept();
        $this->assertSame('شيء آخر', $arabic());
    }

    private function accept(): void
    {
        $change = $this->change();
        $this->asTheOwner()->post("/admin/marketplace/product-changes/{$change->product_id}/{$change->id}/accept", ['seen' => app(ProductChangeReview::class)->mark($change)])->assertSessionHasNoErrors();
    }

    public function test_the_administration_accepts_and_the_change_is_on_sale(): void
    {
        $this->lookAt(...PartsOfAProduct::ALL);
        $this->save('v3', self::ELSE);
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['unit_price' => 60, 'storefront_country' => 'SA']);
        $this->asTheOwner()->get('/admin/marketplace/product-changes')->assertOk()->assertSee('Lamp');
        $this->get('/admin/marketplace/product-changes/' . WholeShop::PRODUCT . '/' . $this->change()->id)->assertOk()->assertSee('Another thing')->assertSee('Other brand');
        $this->accept();

        $this->assertSame(
            ['name' => 'Another thing', 'description' => 'Other words', 'category_id' => 2, 'brand_id' => 2, 'images' => ['one.webp', 'new.webp'], 'unit_price' => 60.0, 'current_stock' => 7, 'request_status' => 1],
            $this->onSale(),
        );
        $this->assertNull($this->change());
        $line = $this->trailOf('product.change_accepted')->sole();
        $this->assertSame([1, 'Lamp', 'Another thing'], [$line->by, $line->before['name']['columns']['name'], $line->after['name']['columns']['name']]);
        $this->assertSame(['SA'], DB::table('audit_logs')->where('action', 'product.change_accepted')->pluck('storefront_country')->all());
    }

    public function test_the_administration_refuses_with_a_reason_and_the_seller_reads_it_everywhere(): void
    {
        $this->lookAt(...PartsOfAProduct::ALL);
        $this->save('v3', ['name' => 'Another thing']);
        $change = $this->change();
        $refuse = fn (array $sent) => $this->asTheOwner()->post("/admin/marketplace/product-changes/{$change->product_id}/{$change->id}/refuse", ['seen' => app(ProductChangeReview::class)->mark($change)] + $sent);

        $refuse([])->assertSessionHasErrors('reason');
        $refuse(['reason' => 'Name the maker'])->assertSessionHasNoErrors();

        $this->assertSame('Lamp', $this->onSale()['name']);
        $this->assertSame([ProductChange::REFUSED, 'Name the maker', 1], [$change->refresh()->state, $change->reason, $change->decided_by]);
        $this->assertCount(1, $this->trailOf('product.change_refused'));
        foreach (['/vendor/products/view/', '/vendor/products/update/'] as $page) {
            $this->asTheShop()->get($page . WholeShop::PRODUCT)->assertOk()->assertSee('Name the maker');
        }
        $this->get('/vendor/products/update/' . WholeShop::PRODUCT . '?again=1')->assertOk()->assertSee('Another thing');
        $told = $this->withToken(WholeShop::SHOP_TOKEN)->getJson('/api/v3/seller/products/details/' . WholeShop::PRODUCT)->assertOk();
        $this->assertSame(['refused', 'Name the maker'], [$told->json('waiting_change.state'), $told->json('waiting_change.reason')]);

        $this->save('panel', ['name' => 'Another thing by its maker', 'waiting_change' => $change->id]);
        $this->assertNotSame($change->id, $this->change()->id);
        $this->assertSame('Another thing by its maker', $this->change()->after['name']['columns']['name']);
    }

    public function test_nobody_answers_a_change_they_did_not_see(): void
    {
        $this->lookAt(...PartsOfAProduct::ALL);
        $this->save('v3', ['name' => 'Another thing']);
        $seen = app(ProductChangeReview::class)->mark($this->change());
        $this->save('v3', ['name' => 'Something the owner never read']);

        $this->asTheOwner()->post("/admin/marketplace/product-changes/{$this->change()->product_id}/{$this->change()->id}/accept", ['seen' => $seen])->assertSessionHasErrors('seen');
        $this->assertSame('Lamp', $this->onSale()['name']);
    }

    public function test_the_pictures_on_sale_stay_on_the_disk_until_others_are_accepted(): void
    {
        Storage::fake('public');
        foreach (['product/one.webp', 'product/two.webp', 'product/thumbnail/card.webp'] as $path) {
            Storage::disk('public')->put($path, 'a picture');
        }
        $this->lookAt(PartsOfAProduct::PICTURES);

        $this->asTheShop()->post('/vendor/products/update-product-images/' . WholeShop::PRODUCT, ['image' => UploadedFile::fake()->image('card.png'), 'images' => [UploadedFile::fake()->image('three.png')]])->assertSessionHasNoErrors();
        $this->post('/vendor/products/delete-image', ['id' => WholeShop::PRODUCT, 'image' => 'two.webp', 'name' => 'two.webp'])->assertSessionHasNoErrors();

        $this->assertSame(['one.webp', 'two.webp'], $this->onSale()['images']);
        Storage::disk('public')->assertExists(['product/one.webp', 'product/two.webp', 'product/thumbnail/card.webp']);
        $wanted = array_keys(PartsOfAProduct::picturesOf($this->change()->after['pictures']));
        $this->assertCount(3, $wanted, 'the new card, the first picture and the new one');
        $this->assertNotContains('product/two.webp', $wanted);

        $this->accept();
        Storage::disk('public')->assertExists($wanted);
        Storage::disk('public')->assertMissing(['product/two.webp', 'product/thumbnail/card.webp']);
        $this->assertSame($wanted, array_keys(PartsOfAProduct::picturesOf(['columns' => (array) DB::table('products')->where('id', WholeShop::PRODUCT)->first(['images', 'thumbnail'])])));
    }

    public function test_one_shop_neither_reads_nor_touches_the_change_of_another(): void
    {
        $this->lookAt(...PartsOfAProduct::ALL);
        $this->save('v3', ['name' => 'Another thing']);
        $id = $this->change()->id;
        $stranger = fn () => $this->withToken(WholeShop::OTHER_SHOP_TOKEN);

        $this->assertStringNotContainsString('Another thing', (string) $stranger()->getJson('/api/v3/seller/products/details/' . WholeShop::PRODUCT)->getContent());
        $stranger()->postJson('/api/v3/seller/products/take-back-the-change/' . WholeShop::PRODUCT)->assertNotFound();
        $stranger()->putJson('/api/v3/seller/products/update/' . WholeShop::PRODUCT, ['name' => json_encode(['Mine now']), 'waiting_change' => $id])->assertNotFound();
        $this->asTheShop(WholeShop::OTHER_SHOP_ID)->post('/vendor/products/take-back-the-change/' . WholeShop::PRODUCT);
        $this->assertSame([$id, 'Lamp'], [$this->change()->id, $this->onSale()['name']]);

        $this->withToken(WholeShop::SHOP_TOKEN)->postJson('/api/v3/seller/products/take-back-the-change/' . WholeShop::PRODUCT)->assertOk();
        $this->assertNull($this->change());
    }

    public function test_the_owner_chooses_what_is_looked_at_and_the_seller_is_told_before_saving(): void
    {
        $this->asTheOwner()->post('/admin/business-settings/product-settings', [WhatIsLookedAt::SETTING => ['name', 'brand', 'nothing we know']])->assertSessionHasNoErrors();
        $this->assertSame(['name', 'brand'], app(WhatIsLookedAt::class)->parts());
        $this->get('/admin/business-settings/product-settings')->assertOk()->assertSee('name="' . WhatIsLookedAt::SETTING . '[]" value="brand" checked', false);

        $this->asTheShop()->get('/vendor/products/update/' . WholeShop::PRODUCT)->assertOk()->assertSee(translate('these_wait_for_the_platform_when_you_change_them_customers_see_the_old_ones_until_then'));
        $this->save('v3', ['name' => 'Another thing']);
        $this->asTheShop()->get('/vendor/products/list/all')->assertOk()->assertSee(translate('your_change_waits_for_the_platform'));
    }
}
