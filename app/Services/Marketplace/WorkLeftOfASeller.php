<?php

namespace App\Services\Marketplace;

use App\Models\Order;
use App\Models\RefundRequest;
use App\Models\Seller;
use App\Models\SellerWallet;
use App\Services\Features\ShippedFeatures;
use App\Services\Orders\OrdersByTheirWait;
use Illuminate\Http\Request;

/**
 * What a seller still has to finish after the shop went on to sell alone: open orders, refunds nobody answered and money that is still theirs.
 *
 * Where the owner allows it, whoever has some of it left may sign in and reaches the pages of exactly that work. New products, the till and everything else of a
 * seller stay closed, and so does all of it once nothing is left.
 */
final class WorkLeftOfASeller
{
    /** The way in, which leads nowhere by itself. */
    private const WAY_IN = ['vendor/auth/login', 'vendor/auth/forgot-password/*', 'api/v3/seller/auth/login'];

    /** The pages of the work on the website and what their app asks for it. */
    private const PLACES = [
        'vendor/dashboard', 'vendor/dashboard/*', 'vendor/orders', 'vendor/orders/*', 'vendor/refund/*', 'vendor/transaction/*',
        'vendor/business-settings/withdraw/*', 'vendor/business-settings/payouts', 'vendor/business-settings/payouts/*',
        'api/v3/seller/seller-info', 'api/v3/seller/shop-info', 'api/v3/seller/cm-firebase-token', 'api/v3/seller/language-change', 'api/v3/seller/order-statistics',
        'api/v3/seller/orders/*', 'api/v3/seller/refund/*', 'api/v3/seller/seller-delivery-man', 'api/v3/seller/transactions', 'api/v3/seller/balance-withdraw',
        'api/v3/seller/balance-withdraw-update', 'api/v3/seller/close-withdraw-request', 'api/v3/seller/withdraw-method-list', 'api/v3/seller/payment-information/*',
        'api/v3/seller/seller-center/payouts', 'api/v3/seller/seller-center/payouts/*', 'api/v3/seller/seller-center/returns', 'api/v3/seller/seller-center/returns/*',
        'api/v3/seller/seller-center/statement', 'api/v3/seller/seller-center/statement/*',
    ];

    /** Putting more into an order is a new sale. */
    private const NEW_SALES = ['vendor/orders/edit-order-*', 'vendor/orders/search-for-edit-order-product', 'api/v3/seller/orders/edit-order-*'];

    private const REFUNDS_TO_ANSWER = ['pending', 'approved'];

    public function __construct(private readonly SellerPermissionService $permissions)
    {
    }

    public static function mayBeFinished(): bool
    {
        return ShippedFeatures::isOn(ShippedFeatures::SELLERS_FINISH_THEIR_WORK);
    }

    public function isLeftTo(Seller $seller): bool
    {
        $theirs = Order::query()->withoutGlobalScopes()->where('seller_is', 'seller')->where('seller_id', $seller->id);

        return (clone $theirs)->whereIn('order_status', OrdersByTheirWait::STAGES)->exists()
            || RefundRequest::query()->withoutGlobalScopes()->whereIn('status', self::REFUNDS_TO_ANSWER)->whereIn('order_id', (clone $theirs)->select('id'))->exists()
            || SellerWallet::query()->where('seller_id', $seller->id)->where(static fn ($money) => $money->where('total_earning', '>', 0)->orWhere('pending_withdraw', '>', 0))->exists();
    }

    /** Whether this request belongs to work somebody still has to finish. The door behind it asks who they are as it always did. */
    public function opensTo(Request $request): bool
    {
        if (!self::mayBeFinished()) {
            return false;
        }

        if ($request->is(...self::WAY_IN)) {
            return true;
        }

        if (!$request->is(...self::PLACES) || $request->is(...self::NEW_SALES)) {
            return false;
        }

        $seller = $request->is('api/*') ? $this->permissions->principalFor((string) $request->bearerToken())?->seller : auth('seller')->user();

        return $seller instanceof Seller && $this->isLeftTo($seller);
    }
}
