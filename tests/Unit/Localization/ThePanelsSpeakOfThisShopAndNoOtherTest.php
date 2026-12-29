<?php

namespace Tests\Unit\Localization;

use App\Http\Requests\Admin\OperationalCosts\RecordPurchaseCostRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\Support\BuildsBusinessPages;
use Tests\TestCase;

/** Texts of the panels that were true of one shop only: its currency (DEF-PORT-226), what it sells (DEF-PORT-227), its mark (DEF-PORT-228) and where its next version comes from (DEF-PORT-224). */
final class ThePanelsSpeakOfThisShopAndNoOtherTest extends TestCase
{
    use BecomesAShopOfAnotherCountry;
    use BuildsBusinessPages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildBusinessPageTables();
    }

    /** @return array<string, array{0: string}> */
    public static function languages(): array
    {
        $folders = array_map('basename', glob(dirname(__DIR__, 3) . '/resources/lang/*', GLOB_ONLYDIR));

        return array_combine($folders, array_map(static fn (string $folder): array => [$folder], $folders));
    }

    #[DataProvider('languages')]
    public function test_a_mistyped_currency_is_answered_with_that_of_the_shop(string $language): void
    {
        session(['local' => $language]);

        foreach (['SA' => 'SAR', 'IQ' => 'IQD', 'SY' => 'SYP'] as $country => $currency) {
            $this->becomeAShopOf($country);
            $answer = (new RecordPurchaseCostRequest())->messages()['currency.regex'];

            $this->assertStringContainsString($currency, $answer);
            $this->assertDoesNotMatchRegularExpression($currency === 'SAR' ? '/:currency/' : '/:currency|SAR/', $answer);
        }
    }

    #[DataProvider('languages')]
    public function test_goods_that_need_a_licence_are_not_called_a_matter_of_a_pharmacy(string $language): void
    {
        $words = $this->wordsOf($language);

        foreach (['product_has_no_category', 'regulated_product_clearance_help'] as $key) {
            $this->assertArrayHasKey($key, $words);
            $this->assertDoesNotMatchRegularExpression('/pharmac|farmac|صيدل|ফার্ম|फार्म/iu', $words[$key]);
        }
    }

    #[DataProvider('languages')]
    public function test_the_parts_of_the_panel_are_described_by_no_mark_of_a_shop(string $language): void
    {
        $words = $this->wordsOf($language);

        foreach (['two_parts_as_the_two_rings_of_the_name', 'the_two_rings_run_while_something_is_fetched'] as $key) {
            $this->assertDoesNotMatchRegularExpression('/\brings?\b|anillo|anneau|anell|حلقت|বলয়|छल्ल/iu', $words[$key]);
        }
    }

    #[DataProvider('languages')]
    public function test_whoever_updates_is_led_to_no_strange_shop_and_told_which_package_belongs_here(string $language): void
    {
        $page = (string) file_get_contents(resource_path('views/admin-views/system-setup/software-update.blade.php'));

        $this->assertStringNotContainsString('codecanyon.net', $page);
        $this->assertStringContainsString("translate('only_a_package_made_for_this_shop_belongs_here')", $page);
        $this->assertArrayHasKey('only_a_package_made_for_this_shop_belongs_here', $this->wordsOf($language));
    }

    /** @return array<string, string> */
    private function wordsOf(string $language): array
    {
        return (include resource_path("lang/{$language}/new-messages.php")) + (include resource_path("lang/{$language}/messages.php"));
    }
}
