<?php

namespace Tests\Feature\Catalog;

use App\Contracts\Repositories\BusinessPageRepositoryInterface;
use App\Contracts\Repositories\CouponRepositoryInterface;
use App\Contracts\Repositories\ShopRepositoryInterface;
use App\Http\Controllers\Admin\Promotion\CouponController;
use App\Http\Controllers\Admin\Settings\PagesController;
use App\Http\Controllers\Admin\Settings\VendorRegistrationReasonController;
use App\Repositories\VendorRegistrationReasonRepository;
use Illuminate\Http\Request;
use Modules\TaxModule\app\Http\Controllers\Admin\Reports\VendorTaxReportController;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * A panel left open keeps the buttons of a record somebody else has removed meanwhile. Pressing one says that it is not there; each of these
 * answered 500 instead.
 */
class APanelAskedForARecordThatIsGoneSaysSoTest extends TestCase
{
    public static function addresses(): array
    {
        return [
            'the details of a coupon' => [CouponRepositoryInterface::class, CouponController::class, 'quickView'],
            'the text of a page' => [BusinessPageRepositoryInterface::class, PagesController::class, 'getUpdateView'],
            'a reason to sell with us' => [VendorRegistrationReasonRepository::class, VendorRegistrationReasonController::class, 'getUpdateView'],
            'the taxes of a shop' => [ShopRepositoryInterface::class, VendorTaxReportController::class, 'vendorTaxExport'],
        ];
    }

    #[DataProvider('addresses')]
    public function test_a_record_that_is_gone_is_answered_not_found(string $repository, string $controller, string $method): void
    {
        $this->mock($repository)->shouldReceive('getFirstWhere')->once()->andReturnNull();

        $this->expectException(NotFoundHttpException::class);

        app($controller)->{$method}(new Request(['id' => 7, 'slug' => 'gone', 'shop_id' => 7]));
    }
}
