<?php

namespace Tests\Feature\Web;

use App\Services\Seo\StorefrontSeo;
use App\Services\Theme\LocalisedSettings;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\ReadsTheMapOfTheShop;
use Tests\TestCase;

/** A search engine is given an address for each language of a page, so whoever comes by one of them reads the page in that language. */
class APageOpensInTheLanguageItsAddressNamesTest extends TestCase
{
    use OpensTheWholeShop;
    use ReadsTheMapOfTheShop;

    private const PRODUCT = '/product/lamp-' . WholeShop::PRODUCT;

    private const POST = '/blog/a-post';

    private const DIRECTIONS = ['en' => 'ltr', 'ar' => 'rtl'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();

        $language = static fn (string $code, string $direction, int $isShown): array => ['name' => $code, 'code' => $code, 'direction' => $direction, 'status' => $isShown, 'default' => $code === 'en'];
        DB::table('business_settings')->where('type', 'language')->update(['value' => json_encode([$language('bd', 'ltr', 0), $language('en', 'ltr', 1), $language('sa', 'rtl', 1), $language('ae', 'rtl', 1)])]);
        foreach (['sa' => 0, 'bd' => 0, 'ae' => 1] as $code => $isDraft) {
            DB::table('blog_translations')->insert(['translation_type' => 'Modules\Blog\app\Models\Blog', 'translation_id' => 1, 'locale' => $code, 'key' => 'title', 'value' => 'مقال', 'is_draft' => $isDraft]);
        }
        Cache::flush();
        LocalisedSettings::forget();
        $this->bootForAWebRequestAt('http://localhost/');
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function pagesWithAnAddressForEachLanguage(): array
    {
        return ['a product' => [self::PRODUCT], 'a post' => [self::POST]];
    }

    #[DataProvider('pagesWithAnAddressForEachLanguage')]
    public function test_each_address_a_page_names_opens_in_its_language_and_so_does_the_next_page(string $page): void
    {
        $named = $this->alternatesOf($this->get($page));

        $this->assertSame(array_keys(self::DIRECTIONS), array_keys($named));
        foreach ($named as $language => $address) {
            $this->flushSession();
            $this->assertOpensIn($language, $address);
            $this->assertOpensIn($language, '/contacts');
        }
    }

    public function test_the_map_names_the_same_addresses_as_the_page(): void
    {
        $named = $this->alternatesOf($this->get(self::PRODUCT));
        preg_match('~<loc>[^<]*' . self::PRODUCT . '</loc>(.*?)</url>~s', $this->mapOfTheShop(), $entry);
        preg_match_all('/hreflang="([^"]*)" href="([^"]*)"/', $entry[1], $told);

        $this->assertSame($named + ['x-default' => reset($named)], array_combine($told[1], $told[2]));
    }

    public function test_a_product_is_its_own_page_in_each_language_and_at_no_other_address(): void
    {
        $bare = url(self::PRODUCT);

        foreach ($this->alternatesOf($this->get(self::PRODUCT)) as $address) {
            $this->flushSession();
            $this->assertSame([$address], $this->canonicalsOf($this->get($address)));
        }

        foreach (['', '?utm_source=letter', '?language=bd'] as $words) {
            $this->flushSession();
            $this->assertSame([$bare], $this->canonicalsOf($this->get(self::PRODUCT . $words)));
        }
    }

    public function test_an_address_opens_in_its_language_for_a_visitor_who_chose_another_and_he_may_choose_again(): void
    {
        $choose = fn (string $code) => $this->post('/change-language', ['_token' => session()->token(), 'language_code' => $code])->assertOk();

        foreach ([self::PRODUCT, self::POST] as $page) {
            $this->get('/contacts');
            $choose('en');
            $this->assertOpensIn('ar', $page . '?language=sa');
            $choose('en');
            $this->assertOpensIn('en', $page);
        }
    }

    /** @return array<string, array{string}> */
    public static function wordsThatNameNoLanguageOfTheShop(): array
    {
        return [
            'a language that is switched off' => ['?language=bd'],
            'a language it never had' => ['?language=zz'],
            'a way through the folders' => ['?language=../lang/sa'],
            'a list' => ['?language[]=sa'],
            'nothing' => ['?language='],
        ];
    }

    #[DataProvider('wordsThatNameNoLanguageOfTheShop')]
    public function test_a_word_that_names_no_language_of_the_shop_changes_nothing(string $words): void
    {
        $this->assertOpensIn('en', self::PRODUCT . $words);
        $this->assertSame(['en', 'ltr'], [session('local'), session('direction')]);
    }

    public function test_only_a_page_that_is_opened_turns_the_shop_into_its_language(): void
    {
        $this->get('/products?language=sa', ['X-Requested-With' => 'XMLHttpRequest']);
        $this->getJson('/products?language=sa');
        $this->post('/change-language?language=sa', ['_token' => session()->token()])->assertUnprocessable();
        $this->get('/vendor/auth/login?language=sa')->assertOk();

        $this->assertSame('en', session('local'));
    }

    public function test_a_market_names_and_answers_only_in_the_languages_it_presents(): void
    {
        config([
            'gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.language.lists_by_country.KW' => ['en'],
        ]);

        $named = app(StorefrontSeo::class)->alternates(url: url(self::PRODUCT), languageCodes: ['en', 'sa', 'ae'], carriedBy: ['SA', 'KW']);

        $this->assertSame(['en-SA', 'ar-SA', 'en-KW'], array_keys($named));
        $this->assertOpensIn('en', '/contacts?storefront=KW&language=sa');
        $this->assertOpensIn('ar', '/contacts?storefront=SA&language=sa');
    }

    private function assertOpensIn(string $language, string $address): void
    {
        preg_match('/<html lang="([^"]*)" dir="([^"]*)"/', (string) $this->get($address)->assertOk()->getContent(), $said);

        $this->assertSame([$language, self::DIRECTIONS[$language]], array_slice($said, 1), $address);
    }

    /** @return array<string, string> language => address, without the one for everybody else */
    private function alternatesOf(TestResponse $page): array
    {
        preg_match_all('/<link rel="alternate"[^>]* hreflang="([^"]*)" href="([^"]*)"/', (string) $page->assertOk()->getContent(), $found);

        return Arr::except(array_combine($found[1], array_map(html_entity_decode(...), $found[2])), 'x-default');
    }

    /** @return list<string> */
    private function canonicalsOf(TestResponse $page): array
    {
        preg_match_all('/<link rel="canonical" href="([^"]*)"/', (string) $page->assertOk()->getContent(), $found);

        return array_map(html_entity_decode(...), $found[1]);
    }
}
