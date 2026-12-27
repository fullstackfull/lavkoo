<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\Category;
use App\Services\PlatformAdmin\Management\PlatformOwnProducts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsDailyManagementWorld;
use Tests\Support\DoesDailyManagement;

/**
 * The platform's own products from the phone (F-036): found, read, written in each language, given pictures, shown and hidden, and begun.
 *
 * What is NOT done from here is asked as well: no price, no stock and no tax is answered or written, whatever a body names, and a seller's product is
 * not found at all.
 */
class OwnProductsFromThePhoneTest extends PlatformAdminTestCase
{
    use BuildsDailyManagementWorld;
    use DoesDailyManagement;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->buildDailyManagementWorld();
        DB::table('business_settings')->insert(['type' => 'pnc_language', 'value' => json_encode(['en', 'sa'])]);
        $this->token = $this->operator()['token'];
    }

    public function test_the_list_is_of_the_platforms_own_products_of_one_market_and_can_be_searched_and_narrowed(): void
    {
        $this->product(id: 701, name: 'Clay mask', code: 'CLAY701', status: 1);
        $this->product(id: 702, name: 'Of a seller', code: 'SELL702', addedBy: 'seller');
        $this->product(id: 703, name: 'Of Saudi Arabia', code: 'SAUD703', market: 'SA');
        $this->product(id: 704, name: '100% oil', code: 'OIL704');

        $this->assertSame([704, 701, self::OWN_PRODUCT], $this->idsOf([]));
        $this->assertSame([701], $this->idsOf(['state' => 'visible']));
        $this->assertSame([704, self::OWN_PRODUCT], $this->idsOf(['state' => 'hidden']));
        $this->assertSame([self::OWN_PRODUCT], $this->idsOf(['search' => 'serum']));
        $this->assertSame([701], $this->idsOf(['search' => 'CLAY701']));
        $this->assertNotContains(701, $this->idsOf(['search' => '%']), 'a percent sign is a character to look for and not a pattern');
        $page = $this->read(token: $this->token, path: 'own-products', query: ['market' => 'KW', 'per_page' => 2])->assertOk();
        $this->assertSame([3, true, ['en', 'sa'], [['id' => 5, 'name' => 'Serums']]], [$page->json('meta.total'), $page->json('meta.has_more'), $page->json('meta.locales'), $page->json('meta.categories')]);
    }

    public function test_the_names_of_the_categories_are_in_the_language_the_phone_asks_for(): void
    {
        DB::table('business_settings')->insert(['type' => 'language', 'value' => json_encode([
            ['id' => 1, 'name' => 'english', 'code' => 'en', 'direction' => 'ltr', 'status' => 1, 'default' => true],
            ['id' => 2, 'name' => 'arabic', 'code' => 'sa', 'direction' => 'rtl', 'status' => 1, 'default' => false],
        ])]);
        DB::table('translations')->insert(['translationable_type' => Category::class, 'translationable_id' => 5, 'locale' => 'sa', 'key' => 'name', 'value' => 'سيروم']);
        $namesIn = fn (string $language): array => array_column($this->getJson(self::PREFIX . '/own-products?market=KW', $this->bearer($this->token) + ['Accept-Language' => $language])
            ->assertOk()->json('meta.categories'), 'name');

        $this->assertSame([['Serums'], ['سيروم']], [$namesIn('en'), $namesIn('ar')]);
    }

    public function test_a_product_is_read_with_its_words_and_pictures_and_without_a_price_or_a_stock(): void
    {
        $answer = $this->read(token: $this->token, path: 'own-products/' . self::OWN_PRODUCT, query: [])->assertOk();

        $this->assertSame(
            ['id', 'name', 'code', 'state', 'picture', 'updated_at', 'market', 'words', 'pictures', 'most_pictures', 'guide', 'has_price', 'details', 'units'],
            array_keys($answer->json('data')),
        );
        $this->assertSame(['locale' => 'en', 'name' => 'Rose serum', 'description' => 'Made of roses'], $answer->json('data.words.0'));
        $this->assertSame(['locale' => 'sa', 'name' => null, 'description' => null], $answer->json('data.words.1'));
        $this->assertCount(1, $answer->json('data.pictures'));
        $this->assertSame(['code' => 'ROSE700', 'category_id' => 5, 'unit' => 'pc', 'minimum_order_qty' => 1], $answer->json('data.details'));
    }

    public function test_a_product_of_a_seller_or_of_another_market_is_answered_like_one_that_does_not_exist(): void
    {
        $this->product(id: 702, name: 'Of a seller', code: 'SELL702', addedBy: 'seller');
        $this->product(id: 703, name: 'Of Saudi Arabia', code: 'SAUD703', market: 'SA');

        foreach (['own-products/702', 'own-products/703', 'own-products/999'] as $path) {
            $this->read(token: $this->token, path: $path, query: [])->assertNotFound()->assertJsonPath('errors.0.code', 'product_not_found');
        }
        $this->send(token: $this->token, path: 'own-products/702/words', body: ['locale' => 'en', 'name' => 'Mine now'], market: null)->assertNotFound();
        $this->send(token: $this->token, path: 'own-products/703/visibility', body: ['state' => 'visible'], market: null)->assertNotFound();
    }

    public function test_the_words_of_one_language_change_and_nothing_else_of_the_product_does(): void
    {
        $before = (array) DB::table('products')->find(self::OWN_PRODUCT);

        $this->send(token: $this->token, path: 'own-products/' . self::OWN_PRODUCT . '/words', body: ['locale' => 'sa', 'name' => 'سيروم الورد', 'unit_price' => 1, 'current_stock' => 99], market: null)
            ->assertOk()->assertJsonPath('data.words.1.name', 'سيروم الورد')->assertJsonPath('data.words.0.name', 'Rose serum');
        $this->assertSame(array_diff_key($before, ['updated_at' => 1]), array_diff_key((array) DB::table('products')->find(self::OWN_PRODUCT), ['updated_at' => 1]));

        $this->send(token: $this->token, path: 'own-products/' . self::OWN_PRODUCT . '/words', body: ['locale' => 'en', 'name' => 'Rose oil', 'description' => 'New words'], market: null)->assertOk();
        $after = (array) DB::table('products')->find(self::OWN_PRODUCT);
        $this->assertSame(['Rose oil', 'New words'], [$after['name'], $after['details']]);
        $this->assertEquals([$before['unit_price'], $before['current_stock'], $before['status']], [$after['unit_price'], $after['current_stock'], $after['status']]);
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>}> */
    public static function bodiesThatAreRefused(): array
    {
        return [
            'a language the shop has not' => ['words', ['locale' => 'fr', 'name' => 'Sérum']],
            'no words at all' => ['words', ['locale' => 'en']],
            'an empty name' => ['words', ['locale' => 'en', 'name' => '  ']],
            'a name that is too long' => ['words', ['locale' => 'en', 'name' => str_repeat('a', PlatformOwnProducts::NAME_LIMIT + 1)]],
            'a state nobody has' => ['visibility', ['state' => 'published']],
            'a place nobody has' => ['pictures', ['place' => 'cover']],
            'no picture' => ['pictures', ['place' => 'main']],
            'a file that is no picture' => ['pictures', ['place' => 'main', 'picture' => UploadedFile::fake()->create('shell.php', 4, 'text/x-php')]],
            'a drawing that can carry a script' => ['pictures', ['place' => 'main', 'picture' => UploadedFile::fake()->create('drawing.svg', 4, 'image/svg+xml')]],
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('bodiesThatAreRefused')]
    public function test_a_body_that_does_not_say_what_it_should_is_refused_and_nothing_is_kept(string $act, array $body): void
    {
        $before = json_encode(DB::table('products')->get());

        $this->send(token: $this->token, path: 'own-products/' . self::OWN_PRODUCT . '/' . $act, body: $body, market: null)->assertStatus(422);

        $this->assertSame($before, json_encode(DB::table('products')->get()));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_main_picture_is_replaced_and_the_gallery_grows_until_it_is_full(): void
    {
        $path = 'own-products/' . self::OWN_PRODUCT . '/pictures';

        $this->send(token: $this->token, path: $path, body: ['place' => 'main', 'picture' => self::picture()], market: null)->assertOk();
        $this->assertNotSame('main.webp', DB::table('products')->where('id', self::OWN_PRODUCT)->value('thumbnail'));

        $full = array_map(static fn (int $number): array => ['image_name' => "{$number}.webp", 'storage' => 'public'], range(1, PlatformOwnProducts::MOST_PICTURES - 1));
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['images' => json_encode($full)]);
        $this->send(token: $this->token, path: $path, body: ['place' => 'gallery', 'picture' => self::picture()], market: null)->assertOk();
        $this->assertCount(PlatformOwnProducts::MOST_PICTURES, json_decode(DB::table('products')->where('id', self::OWN_PRODUCT)->value('images')));

        $this->send(token: $this->token, path: $path, body: ['place' => 'gallery', 'picture' => self::picture()], market: null)
            ->assertConflict()->assertJsonPath('errors.0.reason', PlatformOwnProducts::TOO_MANY_PICTURES);
    }

    public function test_a_product_without_a_price_or_an_approval_is_not_shown_and_one_that_has_both_is(): void
    {
        $path = 'own-products/' . self::OWN_PRODUCT . '/visibility';
        $shown = static fn (): int => (int) DB::table('products')->where('id', self::OWN_PRODUCT)->value('status');

        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['unit_price' => 0]);
        $this->send(token: $this->token, path: $path, body: ['state' => 'visible'], market: null)->assertConflict()->assertJsonPath('errors.0.reason', PlatformOwnProducts::NO_PRICE);
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['unit_price' => 5, 'request_status' => 0]);
        $this->send(token: $this->token, path: $path, body: ['state' => 'visible'], market: null)->assertConflict()->assertJsonPath('errors.0.reason', PlatformOwnProducts::NOT_APPROVED);
        $this->assertSame(0, $shown());

        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['request_status' => 1]);
        $this->send(token: $this->token, path: $path, body: ['state' => 'visible'], market: null)->assertOk()->assertJsonPath('data.state', 'visible');
        $this->assertSame(1, $shown());
        $this->send(token: $this->token, path: $path, body: ['state' => 'hidden'], market: null)->assertOk();
        $this->assertSame(0, $shown());
    }

    public function test_a_new_product_is_hidden_and_has_no_price_and_no_stock_whatever_its_form_says(): void
    {
        $body = $this->requestOfTheAct(act: 'own_products.draft')['body'];
        $body['words']['sa'] = ['name' => 'كريم الليل'];

        $id = $this->send(token: $this->token, path: 'own-products', body: $body + ['unit_price' => 500, 'current_stock' => 40, 'status' => 1, 'added_by' => 'seller', 'storefront_country' => 'SA'])
            ->assertOk()->assertJsonPath('data.state', 'hidden')->assertJsonPath('data.market', 'KW')->assertJsonPath('data.words.1.name', 'كريم الليل')->assertJsonPath('data.has_price', false)
            ->json('data.id');

        $row = DB::table('products')->find($id);
        $this->assertSame(['admin', 0, 0.0, 0, 'KW', 'NIGHT1', 5], [$row->added_by, (int) $row->status, (float) $row->unit_price, (int) $row->current_stock, $row->storefront_country, $row->code, (int) $row->category_id]);
        $this->send(token: $this->token, path: "own-products/{$id}/visibility", body: ['state' => 'visible'], market: null)->assertConflict();
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function newProductsThatAreRefused(): array
    {
        return [
            'no english name' => [['words' => ['en' => ['name' => '']]], 'words.en.name'],
            'a language the shop has not' => [['words' => ['en' => ['name' => 'Cream'], 'fr' => ['name' => 'Crème']]], 'words'],
            'a code another product has' => [['code' => 'ROSE700'], 'code'],
            'a short code' => [['code' => 'AB1'], 'code'],
            'a category nobody has' => [['category_id' => 99], 'category_id'],
            'no picture' => [['picture' => null], 'picture'],
        ];
    }

    /** @param array<string, mixed> $wrong */
    #[DataProvider('newProductsThatAreRefused')]
    public function test_a_new_product_is_asked_what_the_panel_asks(array $wrong, string $field): void
    {
        $before = DB::table('products')->count();

        $refused = $this->send(token: $this->token, path: 'own-products', body: $wrong + $this->requestOfTheAct(act: 'own_products.draft')['body'])->assertStatus(422);

        $this->assertArrayHasKey($field, $refused->json('errors.0.fields'));
        $this->assertSame($before, DB::table('products')->count());
    }

    /** @param array<string, mixed> $query @return list<int> */
    private function idsOf(array $query): array
    {
        return array_column($this->read(token: $this->token, path: 'own-products', query: ['market' => 'KW'] + $query)->assertOk()->json('data'), 'id');
    }

    private function product(int $id, string $name, string $code, string $market = self::MANAGED_MARKET, int $status = 0, string $addedBy = 'admin'): void
    {
        DB::table('products')->insert([
            'id' => $id, 'name' => $name, 'slug' => "p-{$id}", 'code' => $code, 'added_by' => $addedBy, 'user_id' => 1, 'status' => $status, 'request_status' => 1, 'unit_price' => 5,
            'storefront_country' => $market, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
