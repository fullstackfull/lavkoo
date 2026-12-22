<?php

namespace Tests\Support\Loyalty;

use App\Http\Controllers\RestAPI\v1\UserLoyaltyController as ApiUserLoyaltyController;
use App\Http\Controllers\Web\UserLoyaltyController as WebUserLoyaltyController;
use App\Http\Requests\Web\LoyaltyExchangeCurrencyRequest;
use App\Models\User;
use App\Services\Loyalty\PointsToWalletConversion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The two screens a customer turns points into wallet money on, called on the real controllers as that customer. */
final class PointConversions
{
    public static function inTheApp(int $customerId, int $points): JsonResponse
    {
        $request = Request::create('/api/v1/customer/loyalty/loyalty-exchange-currency', 'POST', ['point' => $points]);
        $request->setUserResolver(static fn (): User => User::query()->findOrFail($customerId));

        return app(ApiUserLoyaltyController::class)->loyalty_exchange_currency($request, app(PointsToWalletConversion::class));
    }

    public static function onTheWebsite(int $customerId, int $points): RedirectResponse
    {
        auth('customer')->setUser(User::query()->findOrFail($customerId));

        return app(WebUserLoyaltyController::class)->getLoyaltyExchangeCurrency(
            LoyaltyExchangeCurrencyRequest::create('/loyalty-exchange-currency', 'POST', ['point' => $points]),
        );
    }
}
