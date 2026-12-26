<?php

namespace Tests\Feature\Catalog;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Http\Controllers\Admin\Settings\PrioritySetupController;
use Illuminate\Http\Request;
use Mockery;
use Tests\TestCase;

/** Eleven settings order the lists of the shop. The screen where they are chosen answered 500 for a shop that had not saved one of them yet. */
class AScreenOfSettingsOpensBeforeTheyAreSavedTest extends TestCase
{
    public function test_the_order_of_the_lists_can_be_chosen_when_none_was_saved(): void
    {
        $settings = Mockery::mock(BusinessSettingRepositoryInterface::class);
        $settings->shouldReceive('getFirstWhere')->times(11)->andReturnNull();
        $this->app->instance(BusinessSettingRepositoryInterface::class, $settings);

        $screen = $this->app->make(PrioritySetupController::class)->index(null);

        $this->assertSame([null], array_values(array_unique($screen->getData(), SORT_REGULAR)));

        foreach (glob(resource_path('views/admin-views/business-settings/priority-setup/{,*/}*.blade.php'), GLOB_BRACE) as $part) {
            $this->assertDoesNotMatchRegularExpression('/\$\w+Priority(->|\[)/', (string) file_get_contents($part), basename($part));
        }
    }

    public function test_the_smallest_order_can_be_set_when_none_was_saved(): void
    {
        $this->assertStringContainsString(
            "usdToDefaultCurrency(amount: \$minimumOrderAmount['value'] ?? 0)",
            (string) file_get_contents(resource_path('views/admin-views/inhouse-shop/setup.blade.php')),
        );
    }

    public function test_a_shop_without_a_list_of_languages_is_read_as_english(): void
    {
        $this->assertStringContainsString(
            "@php(\$language = \$language->value ?? '[\"en\"]')",
            (string) file_get_contents(resource_path('views/admin-views/push-notification/index.blade.php')),
        );

        preg_match_all('/\$productName = .*/', (string) file_get_contents(app_path('Services/ProductService.php')), $named);
        $request = new Request(['name' => ['Cream']]);

        foreach ($named[0] as $line) {
            $productName = null;
            eval($line);
            $this->assertSame('Cream', $productName);
        }
    }
}
