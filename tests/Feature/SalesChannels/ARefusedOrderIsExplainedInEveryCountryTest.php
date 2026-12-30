<?php

namespace Tests\Feature\SalesChannels;

use App\Enums\Fulfillment\HoldReason;
use App\Http\Controllers\Admin\SalesChannels\ChannelLabels;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\Support\BuildsBusinessPages;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * An order of a channel that goes where it cannot be delivered, and a parcel held for its telephone number, were explained by Saudi Arabia in every shop: "only destinations in
 * Saudi Arabia are supported" in a shop that delivers in Iraq, "not a valid Saudi number" of a parcel that goes to Damascus (DEF-PORT-159).
 */
class ARefusedOrderIsExplainedInEveryCountryTest extends TestCase
{
    use BecomesAShopOfAnotherCountry;
    use BuildsBusinessPages;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberLanguageFiles();
        $this->buildBusinessPageTables();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function languages(): array
    {
        return ['English' => ['en'], 'the Arabic of Saudi Arabia' => ['sa'], 'the Arabic of the Emirates' => ['ae'], 'the Arabic of Kuwait' => ['ks'], 'Spanish' => ['es']];
    }

    #[DataProvider('languages')]
    public function test_the_reason_is_true_in_a_shop_of_any_country(string $language): void
    {
        $this->becomeAShopOf('IQ');
        app()->setLocale($language);
        session(['local' => $language]);

        $reasons = [app(ChannelLabels::class)->dispatchReason('destination_not_supported'), translate(HoldReason::PHONE_INVALID)];

        foreach ($reasons as $reason) {
            $this->assertDoesNotMatchRegularExpression('/saud|سعودي/iu', $reason);
            $this->assertStringNotContainsString('_', $reason);
        }
    }
}
