<?php

namespace Tests\Feature\Advertising;

use App\Providers\AppServiceProvider;
use App\Services\Advertising\AdEvents;
use App\Services\Advertising\AdvertisedGoods;
use App\Services\Advertising\ProductFeed;
use App\Services\Analytics\EventRecorder;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Analytics\VisitorContext;
use App\Services\Platform\Policy;
use App\Services\Privacy\ConsentRules;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** MKT-15 and MKT-24: what the houses that sell adverts hear of a visit, what they fetch of the catalogue, and what neither ever holds. */
class WhatTheAdvertisersAreToldTest extends TestCase
{
    use OpensTheWholeShop, SetsAnOperatingRule;

    /** 100 less 2 in the shop of this test, in its categories 1, 2 and 3. */
    private const LAMP = '/product/lamp-12';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        Storage::fake('local');
        Storage::fake('public')->put('product/thumbnail/lamp.png', 'a picture');
        $this->operatingRule(key: ConsentRules::RULE, value: '{}');
        DB::table('analytic_scripts')->delete();
        $this->shop->row('analytic_scripts', 'platform', ['type' => 'meta_pixel', 'script_id' => '1234567', 'is_active' => 1, 'server_key' => null]);
        $this->decide(isOn: true, categories: []);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_an_opened_product_waits_for_the_yes_with_what_it_costs(): void
    {
        $told = $this->toldOn(address: self::LAMP, answer: PrivacyGate::ACCEPTED);

        $this->assertCount(1, $told);
        $this->assertSame(['view', 98, [['id' => '12', 'quantity' => 1]]], [$told[0]['name'], $told[0]['value'], $told[0]['items']]);
        $this->assertSame([], $this->toldOn(address: '/contacts', answer: PrivacyGate::ACCEPTED), 'It is told once.');
    }

    public function test_nothing_is_told_without_a_yes_of_goods_kept_out_or_while_it_is_off(): void
    {
        $this->assertSame([], $this->toldOn(address: self::LAMP, answer: null) ?? []);
        $this->assertNull($this->toldOn(address: self::LAMP, answer: PrivacyGate::REFUSED));

        $this->decide(isOn: true, categories: [3]);
        $this->assertSame([], $this->toldOn(address: self::LAMP, answer: PrivacyGate::ACCEPTED));

        $this->decide(isOn: true, categories: null);
        $this->assertNull($this->toldOn(address: self::LAMP, answer: PrivacyGate::ACCEPTED), 'Nobody said yet which goods are medicines.');

        $this->decide(isOn: false, categories: []);
        $this->assertNull($this->toldOn(address: self::LAMP, answer: PrivacyGate::ACCEPTED));
    }

    public function test_the_list_of_the_goods_states_the_price_of_the_page_and_leaves_out_what_is_kept_out(): void
    {
        $this->operatingRule(key: ProductFeed::SWITCH, value: true);
        DB::table('products')->where('id', 12)->update(['barcode' => '4006381333931']);
        $name = $this->theListIsWritten();

        $answer = $this->get("/product-feed/$name.xml")->assertOk();
        $this->assertSame([], $answer->headers->getCookies());
        $items = collect(simplexml_load_file($answer->baseResponse->getFile()->getPathname())->xpath('//item'))
            ->mapWithKeys(static fn ($item): array => [(string) $item->children('g', true)->id => $item->children('g', true)]);
        $lamp = $items['12'];
        $this->assertMatchesRegularExpression('/^100\.00 [A-Z]{3}$/', (string) $lamp->price);
        $this->assertMatchesRegularExpression('/^98\.00 [A-Z]{3}$/', (string) $lamp->sale_price);
        $this->assertSame(['in_stock', '4006381333931'], [(string) $lamp->availability, (string) $lamp->gtin]);
        $this->assertStringContainsString('/product/lamp-12', (string) $lamp->link);

        $this->operatingRule(key: AdvertisedGoods::SETTING, value: ['categories' => [], 'products' => [12]]);
        $this->forgetTheRequest();
        $this->theListIsWritten();
        $this->assertStringNotContainsString('/product/lamp-12<', Storage::disk('local')->get("product-feeds/$name.xml"));

        $this->operatingRule(key: ProductFeed::SWITCH, value: false);
        $this->forgetTheRequest();
        $this->get("/product-feed/$name.xml")->assertNotFound();
    }

    private function theListIsWritten(): string
    {
        $this->artisan('product-feed:write')->assertSuccessful();
        $this->forgetTheRequest();

        return array_key_first(app(ProductFeed::class)->states());
    }

    /** @param list<int>|null $categories null where nobody said it yet */
    private function decide(bool $isOn, ?array $categories): void
    {
        $this->operatingRule(key: AdEvents::SWITCH, value: $isOn);
        DB::table('business_settings')->where('type', AdvertisedGoods::SETTING)->delete();
        if ($categories !== null) {
            $this->operatingRule(key: AdvertisedGoods::SETTING, value: ['categories' => $categories, 'products' => []]);
        }
        Cache::flush();
        (new AppServiceProvider($this->app))->boot();
    }

    /** @return list<array<string, mixed>>|null null where the page brings nothing for the houses to be told with */
    private function toldOn(string $address, ?string $answer): ?array
    {
        $this->forgetTheRequest();
        $this->defaultCookies = $this->unencryptedCookies = [];
        $page = (string) $this->withUnencryptedCookies($answer === null ? [] : [PrivacyGate::CONSENT_COOKIE => $answer])
            ->get($address, ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/126.0'])->assertOk()->getContent();

        return preg_match("~window\.adEvents = JSON\.parse\('(.*?)'\);~s", $page, $found) === 1
            ? json_decode(json_decode('"' . $found[1] . '"'), true)['waiting']
            : null;
    }

    private function forgetTheRequest(): void
    {
        foreach ([AdEvents::class, AdvertisedGoods::class, PrivacyGate::class, VisitorContext::class, EventRecorder::class, Policy::class, ProductFeed::class] as $ofOneRequest) {
            $this->app->forgetInstance($ofOneRequest);
        }
    }
}
