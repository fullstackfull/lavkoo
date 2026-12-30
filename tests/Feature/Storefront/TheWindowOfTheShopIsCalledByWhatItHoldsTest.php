<?php

namespace Tests\Feature\Storefront;

use App\Services\Theme\LocalisedSettings;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/**
 * The window at the head of the website asks for the country, the currency and the language. In a shop of one country it holds no country, and still it was called
 * "Where do you shop?" (DEF-PORT-162).
 */
class TheWindowOfTheShopIsCalledByWhatItHoldsTest extends TestCase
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

    /** @return array<string, array{0: bool, 1: string, 2: Closure(): string, 3: Closure(): string}> whether several countries are on, how the currencies are kept, what the window is called, and the button */
    public static function shops(): array
    {
        return [
            'one country and several currencies' => [false, 'multi_currency', static fn (): string => translate('currency_and_language'), static fn (): string => translate('currency_and_language')],
            'one country and one currency' => [false, 'single_currency', static fn (): string => translate('language_of_the_shop'), static fn (): string => translate('language_of_the_shop')],
            'several countries' => [
                true, 'multi_currency', static fn (): string => translate('where_do_you_shop'),
                static fn (): string => implode(', ', [translate('store'), translate('currency'), translate('language_of_the_shop')]),
            ],
        ];
    }

    /**
     * @param Closure(): string $window
     * @param Closure(): string $button
     */
    #[DataProvider('shops')]
    public function test_the_window_and_the_button_that_opens_it_say_what_can_be_chosen_there(bool $several, string $currencies, Closure $window, Closure $button): void
    {
        config(['gcc.storefronts.enabled' => $several, 'gcc.storefronts.countries.KW.active' => $several]);
        DB::table('business_settings')->updateOrInsert(['type' => 'currency_model'], ['value' => $currencies]);
        Cache::flush();
        clearWebConfigCacheKeys();
        LocalisedSettings::forget();

        $page = $this->get(route('contacts'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('~<button[^>]*data-lk-open="lk-place"[^>]*aria-label="' . preg_quote(e($button()), '~') . '"~', $page);
        $this->assertMatchesRegularExpression('~id="lk-place".*?<h2[^>]*>\s*' . preg_quote(e($window()), '~') . '~s', $page);
    }
}
