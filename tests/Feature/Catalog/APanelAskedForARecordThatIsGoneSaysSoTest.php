<?php

namespace Tests\Feature\Catalog;

use App\Contracts\Repositories\BusinessPageRepositoryInterface;
use App\Contracts\Repositories\CouponRepositoryInterface;
use App\Contracts\Repositories\ShopRepositoryInterface;
use App\Http\Controllers\Admin\ExpenseTransactionReportController;
use App\Http\Controllers\Admin\Promotion\CouponController;
use App\Http\Controllers\Admin\Settings\PagesController;
use App\Http\Controllers\Admin\Settings\VendorRegistrationReasonController;
use App\Http\Controllers\Admin\TransactionReportController as AdminTransactionReportController;
use App\Http\Controllers\Vendor\TransactionReportController as VendorTransactionReportController;
use App\Repositories\VendorRegistrationReasonRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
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

    public static function documents(): array
    {
        return [
            'an order, for the platform' => [AdminTransactionReportController::class, 'pdf_order_wise_transaction'],
            'the expenses of an order, for the platform' => [ExpenseTransactionReportController::class, 'generateOrderWiseExpenseTransactionPdf'],
            'an order, for a shop' => [VendorTransactionReportController::class, 'pdf_order_wise_transaction'],
            'the expenses of an order, for a shop' => [VendorTransactionReportController::class, 'pdf_order_wise_expense_transaction'],
        ];
    }

    #[DataProvider('documents')]
    public function test_the_document_of_an_order_that_is_gone_is_answered_not_found(string $controller, string $method): void
    {
        $tables = [
            'business_settings' => ['type', 'value'],
            'orders' => ['seller_id', 'seller_is'],
            'order_transactions' => ['order_id', 'seller_id', 'seller_is'],
            'order_details' => ['order_id', 'price', 'discount', 'qty'],
        ];
        foreach ($tables as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns): void {
                $table->id();
                array_map(static fn (string $column) => $table->string($column)->nullable(), $columns);
            });
        }

        $this->expectException(ModelNotFoundException::class);

        app($controller)->{$method}(new Request(['id' => 7, 'order_id' => 7]));
    }
}
