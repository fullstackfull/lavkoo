<?php

namespace Tests\Feature\DeepLink;

use App\Services\DeepLink\AppLinkService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** What the app is told of a link it was opened by: the page itself, for more pages than an earlier version of it knows. */
class TheAppReadsThePageBehindALinkTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_a_shop_a_list_with_its_filter_and_a_composed_page_are_named(): void
    {
        $shop = DB::table('shops')->where('id', WholeShop::SHOP_ID)->first();

        $this->assertSame('vendor', $this->actionOf('/vendor-shop/' . $shop->slug)['type']);
        $category = $this->actionOf('/products?category_id=1&data_from=category');
        $this->assertSame(['category', 1], [$category['type'], (int) $category['id']]);
        $this->assertSame(['page', 'our-story'], [$this->actionOf('/p/our-story')['type'], $this->actionOf('/p/our-story')['slug']]);
        $this->assertSame('cart', $this->actionOf('/shop-cart')['type']);
    }

    public function test_what_an_earlier_app_reads_of_the_same_link_is_what_it_read_before(): void
    {
        $answer = $this->answerTo('/categories')->json();

        $this->assertSame([false, 'web'], [$answer['resolved'], $answer['target']]);
        $this->assertSame('collection', $answer['action']['type']);
    }

    public function test_the_link_of_a_forgotten_cart_opens_the_cart_of_a_customer_and_is_counted_once(): void
    {
        $signed = $this->linkOfAReminder(id: 5, customerId: WholeShop::CUSTOMER_ID, isGuest: false);

        $this->assertSame('cart', $this->actionAt($signed)['type']);
        $first = DB::table('abandoned_cart_reminders')->where('id', 5)->value('clicked_at');
        $this->assertNotNull($first);
        $this->travel(5)->minutes();
        $this->actionAt($signed);
        $this->assertSame($first, DB::table('abandoned_cart_reminders')->where('id', 5)->value('clicked_at'));
    }

    public function test_a_link_with_another_number_and_the_cart_of_a_guest_stay_with_the_browser(): void
    {
        $changed = str_replace('/recover/5', '/recover/6', $this->linkOfAReminder(id: 5, customerId: WholeShop::CUSTOMER_ID, isGuest: false));
        $ofAGuest = $this->linkOfAReminder(id: 6, customerId: null, isGuest: true);

        $this->assertNotSame('cart', $this->actionAt($changed)['type']);
        $this->assertNotSame('cart', $this->actionAt($ofAGuest)['type']);
        $this->assertNull(DB::table('abandoned_cart_reminders')->where('id', 6)->value('clicked_at'));
    }

    public function test_an_iphone_is_handed_the_other_pages_only_once_the_shop_says_so(): void
    {
        $links = app(AppLinkService::class);

        $this->assertNotContains('/categories', $links->paths(AppLinkService::PLATFORM_IOS, settings: []));
        $this->assertContains('/categories', $links->paths(AppLinkService::PLATFORM_IOS, settings: ['ios_opens_every_page' => true]));
        $this->assertContains('/categories', $links->paths(AppLinkService::PLATFORM_ANDROID, settings: []));
    }

    private function linkOfAReminder(int $id, ?int $customerId, bool $isGuest): string
    {
        DB::table('abandoned_cart_reminders')->where('id', $id)->delete();
        DB::table('abandoned_cart_reminders')->insert(['id' => $id, 'customer_id' => $customerId, 'is_guest' => $isGuest, 'clicked_at' => null] + $this->theRestOfAReminder());
        URL::forceRootUrl((string) config('app.url'));

        return URL::signedRoute('cart.recover', ['reminder' => $id], now()->addDay());
    }

    /** @return array<string, mixed> */
    private function theRestOfAReminder(): array
    {
        return ['cart_group_id' => 'a-cart', 'created_at' => now(), 'updated_at' => now()];
    }

    private function actionOf(string $path): array
    {
        return $this->answerTo($path)->json('action');
    }

    private function actionAt(string $url): array
    {
        return $this->getJson('/api/v1/deep-link/resolve?url=' . urlencode($url))->assertOk()->json('action');
    }

    private function answerTo(string $path): \Illuminate\Testing\TestResponse
    {
        return $this->getJson('/api/v1/deep-link/resolve?url=' . urlencode(rtrim((string) config('app.url'), '/') . $path))->assertOk();
    }
}
