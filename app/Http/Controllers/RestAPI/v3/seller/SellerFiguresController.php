<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SellerApiAuthMiddleware;
use App\Http\Requests\API\v3\SellerFiguresRequest;
use App\Services\Dashboard\GoodsFigures;
use App\Services\Dashboard\SalesFigures;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\Marketplace\ShopInTheGrant;
use Illuminate\Http\JsonResponse;

/**
 * The figures the seller app counts up and draws: the ones of the panel's dashboard, of one shop.
 *
 * The shop is the token's and the markets are the grant's, held by {@see ShopInTheGrant} as in the reports of {@see SellerReportController}.
 */
class SellerFiguresController extends Controller
{
    /** Any one of these opens the reports of the products and of the stock, and so these two parts of the answer. */
    private const OPENS_THE_GOODS = ['products.view', 'products.manage', 'inventory.manage'];

    public function __construct(
        private readonly SalesFigures      $sales,
        private readonly GoodsFigures      $goods,
        private readonly SellerMarketScope $markets,
    )
    {
    }

    #[ApiDoc(
        summary: 'What the shop sold in a period, beside the same length of time before it',
        description: 'The orders and the money of the paid ones with a figure for every hour, day, month or year of the period (null where it has not come yet), what one '
            . 'paid order came to on average, what the orders come to that were returned, canceled or not delivered, the stage each order stands at, the hours people order '
            . 'at, the six products most units were sold of, and the state of the stock now by the limit of the shop. '
            . 'Money is told by currency and never added across two. Accepts period=today|this_week|this_month|this_year|everything|custom_date, with from/to for custom. '
            . '`products` and `stock` are null for a role that opens neither the product report nor the stock report.',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        idempotent: true,
        group: 'vendors',
    )]
    public function index(SellerFiguresRequest $request): JsonResponse
    {
        /** @var SellerPrincipal $principal */
        $principal = $request->attributes->get(SellerApiAuthMiddleware::PRINCIPAL);
        $shop = new ShopInTheGrant(markets: $this->markets, sellerId: $principal->sellerId());
        $period = $request->period(shop: $shop);
        $opensTheGoods = array_filter(self::OPENS_THE_GOODS, $principal->can(...)) !== [];

        return response()->json([
            'period' => $period->described(),
            ...$this->sales->soldIn(period: $period),
            'stages' => $this->sales->namedStagesOf(period: $period),
            'hours' => $this->sales->habitOf(period: $period),
            'products' => $opensTheGoods ? $this->goods->bestProducts(period: $period) : null,
            'stock' => $opensTheGoods ? $this->goods->stock(shop: $shop) : null,
        ], 200);
    }
}
