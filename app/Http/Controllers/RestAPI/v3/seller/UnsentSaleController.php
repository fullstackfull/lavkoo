<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SellerApiAuthMiddleware;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\Pos\UnsentSaleWriteOff;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** The till sales that the seller app could not send, and the person who may let one go ({@see UnsentSaleWriteOff}). */
class UnsentSaleController extends Controller
{
    #[ApiDoc(
        summary: 'Write off a till sale that was never sent',
        description: 'Send the market the sale was taken in as X-Storefront: the permission is the one held there. 200 means the sale is written off and '
            . 'will never be recorded, so the app may drop it. 409 means it was recorded after all and names its order: drop it as sent. Any other '
            . 'answer leaves the sale on the phone. An API key may not do this, whatever its scopes.',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        idempotent: true,
        group: 'vendors',
    )]
    public function writeOff(Request $request, UnsentSaleWriteOff $writeOff, SellerMarketScope $markets): JsonResponse
    {
        abort_unless(UnsentSaleWriteOff::isOn(), 404);

        /** @var SellerPrincipal $principal */
        $principal = $request->attributes->get(SellerApiAuthMiddleware::PRINCIPAL);
        if ($principal->apiKeyId() !== null) {
            return response()->json(['errors' => [['code' => 'api_key', 'message' => translate('your_role_does_not_allow_this')]]], 403);
        }

        $validator = Validator::make($request->all(), [
            'sale_key' => 'required|string|max:191',
            'amount' => 'required|numeric|min:0',
            'amount_as_shown' => 'nullable|string|max:60',
            'taken_at' => 'nullable|date',
            'taken_by_staff_id' => 'nullable|integer|min:1',
            'reason' => 'required|string|min:3|max:300',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 422);
        }

        $sale = $validator->validated();
        $orderId = $writeOff->writeOff(
            by: $principal,
            key: trim($sale['sale_key']),
            sale: [
                'amount' => (float) $sale['amount'],
                'amount_as_shown' => $sale['amount_as_shown'] ?? null,
                'taken_at' => $sale['taken_at'] ?? null,
                'taken_by_staff_id' => isset($sale['taken_by_staff_id']) ? (int) $sale['taken_by_staff_id'] : null,
                'reason' => $sale['reason'],
            ],
            market: $markets->requestedMarket($request),
        );

        return $orderId === null
            ? response()->json(['written_off' => true], 200)
            : response()->json(['written_off' => false, 'order_id' => $orderId], 409);
    }
}
