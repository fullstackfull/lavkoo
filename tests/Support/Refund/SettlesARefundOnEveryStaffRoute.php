<?php

namespace Tests\Support\Refund;

use App\Http\Controllers\Admin\Order\RefundController as AdminRefundController;
use App\Http\Controllers\RestAPI\v2\seller\RefundController as SellerApiV2RefundController;
use App\Http\Controllers\RestAPI\v3\seller\RefundController as SellerApiV3RefundController;
use App\Http\Controllers\Vendor\RefundController as VendorRefundController;
use App\Http\Requests\Admin\RefundStatusRequest as AdminRefundStatusRequest;
use App\Http\Requests\Vendor\RefundStatusRequest;
use App\Models\Seller;
use App\Services\Refund\MarkingARefundRequestPaid;
use App\Services\RefundStatusService;
use App\Services\RefundTransactionService;
use Illuminate\Http\Request;

/** The four routes the staff of the platform and of a shop decide a refund on, for a world built by {@see \Tests\Support\BuildsReferralRewardWorld}. */
trait SettlesARefundOnEveryStaffRoute
{
    /** @return array<string, array{string}> */
    public static function staffRoutes(): array
    {
        return ['the admin panel' => ['admin'], 'the vendor panel' => ['vendor'], 'seller API v2' => ['v2'], 'seller API v3' => ['v3']];
    }

    protected function decideTheRefund(int $refundId, string $route, string $word = 'refunded'): void
    {
        match ($route) {
            'admin' => $this->decideAtTheAdminPanel($refundId, $word),
            'vendor' => $this->decideAtTheVendorPanel($refundId, $word),
            default => $this->decideThroughASellerApi($refundId, $word, $route),
        };
    }

    private function decideAtTheAdminPanel(int $refundId, string $word): void
    {
        $request = AdminRefundStatusRequest::create('/admin/refund-section/refund/refund-status-update', 'POST', [
            'id' => $refundId, 'refund_status' => $word, 'approved_note' => 'the parcel came back', 'payment_method' => 'manual', 'payment_info' => 'paid by hand',
        ]);

        app(AdminRefundController::class)->updateRefundStatus($request, app(RefundStatusService::class), app(RefundTransactionService::class), app(MarkingARefundRequestPaid::class));
    }

    private function decideAtTheVendorPanel(int $refundId, string $word): void
    {
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER_ID, 'f_name' => 'Vendor']), 'seller');

        app(VendorRefundController::class)->updateStatus(RefundStatusRequest::create('/vendor/refund/update-status', 'POST', [
            'id' => $refundId, 'refund_status' => $word, 'approved_note' => 'the parcel came back',
        ]));
    }

    private function decideThroughASellerApi(int $refundId, string $word, string $route): void
    {
        $request = Request::create('/api/seller/refund-status-update', 'PUT', [
            'refund_request_id' => $refundId, 'refund_status' => $word, 'note' => 'the parcel came back',
        ], server: ['HTTP_AUTHORIZATION' => 'Bearer ' . self::SELLER_V2_AUTH_TOKEN]);

        if ($route === 'v3') {
            $request['seller'] = Seller::find(self::SELLER_ID);
        }

        app($route === 'v3' ? SellerApiV3RefundController::class : SellerApiV2RefundController::class)->refund_status_update($request);
    }
}
