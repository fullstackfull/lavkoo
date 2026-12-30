<?php

namespace Tests\Unit\Localization;

use App\Services\Markets\MarketRegister;
use Illuminate\Support\Facades\File;
use Tests\Support\TheCountryOfThisShop;
use Tests\TestCase;

/**
 * A list of languages shows the flag that goes by the code of the folder, and a list of customers the flag of their country. The Arabic of Kuwait is filed under `ks`, which had
 * none, so both panels showed a broken picture beside it.
 */
final class EveryLanguageAndCountryHasItsFlagTest extends TestCase
{
    public function test_every_language_the_shop_has_texts_in_has_a_flag(): void
    {
        $this->assertSame([], $this->withoutAFlag(array_map(basename(...), File::directories(lang_path()))));
    }

    public function test_every_country_the_platform_can_sell_in_has_a_flag(): void
    {
        $this->assertSame([], $this->withoutAFlag([...array_keys(app(MarketRegister::class)->shippedStorefronts()), TheCountryOfThisShop::SHIPPED]));
    }

    /**
     * @param  array<int, string>  $codes
     * @return array<int, string>
     */
    private function withoutAFlag(array $codes): array
    {
        return array_values(array_filter($codes, static fn (string $code): bool => !is_file(public_path('assets/front-end/img/flags/' . strtolower($code) . '.png'))));
    }
}
