<?php

namespace Tests\Feature\Settings;

use App\Http\Requests\Admin\CustomerUpdateSettingsRequest;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** An installation gives no points and keeps 0 as their rate. The page sends that 0 back, and was refused with everything else on it. */
class ACustomerPageWithoutPointsCanBeSavedTest extends TestCase
{
    #[DataProvider('pages')]
    public function test_the_rate_is_asked_for_only_where_points_are_given(array $sent, bool $isAccepted): void
    {
        $request = CustomerUpdateSettingsRequest::create(uri: '/', method: 'POST', parameters: ['customer_wallet' => '1', 'item_purchase_point' => '0', ...$sent]);

        $this->assertSame($isAccepted, Validator::make($request->all(), $request->rules())->passes());
    }

    public static function pages(): array
    {
        return [
            'no points, the rate of the installation' => [['loyalty_point_exchange_rate' => '0'], true],
            'no points, a rate from before' => [['loyalty_point_exchange_rate' => '100'], true],
            'no points, a rate below nothing' => [['loyalty_point_exchange_rate' => '-1'], false],
            'points without a rate' => [['customer_loyalty_point' => '1', 'loyalty_point_exchange_rate' => '0'], false],
            'points with a rate' => [['customer_loyalty_point' => '1', 'loyalty_point_exchange_rate' => '1'], true],
        ];
    }
}
