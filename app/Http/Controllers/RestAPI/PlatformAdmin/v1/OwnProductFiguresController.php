<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Models\StockMovement;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\Management\PlatformProductFigures;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What one of the platform's own products costs and how many of it there are, from the phone (F-048). */
class OwnProductFiguresController extends ManagementController
{
    private const NOTE_LIMIT = 512;

    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformProductFigures $figures,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'What one of the platform\'s own products costs and how many of it there are',
        description: 'In the money of the product\'s market, as text with that money\'s decimals. `held` is what is promised to orders and not yet off the stock: a new stock cannot go below it. Each variant has figures of its own. `price_is_not_set_here` and `stock_is_not_set_here` say why a figure cannot be changed, or are null.',
        idempotent: true,
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $figures = $this->figures->read(principal: $this->principal(request: $request), productId: $id);

        return $this->answer(request: $request, market: $figures['market'], module: PlatformPanelHand::CATALOG, read: static fn (): array => $figures);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Set what one of the platform\'s own products costs',
        description: 'The body is `price`, `discount`, `discount_type` (`percent` or `flat`) and, for a product with variants, `variants` (a list of `key` and `price`), with `seen`: the same members as they were read. When what stands is neither `seen` nor what is asked for, the answer is 409 `product_price_changed` with `current`. The price an order was placed at does not change.',
        idempotent: true,
    )]
    public function price(Request $request, int $id): JsonResponse
    {
        $principal = $this->principal(request: $request);
        $market = $this->figures->read(principal: $principal, productId: $id)['market'];
        $decimals = $this->figures->decimalsOf(principal: $principal, productId: $id);
        $seen = $this->priceSent(request: $request, under: 'seen.', decimals: $decimals);
        $wanted = $this->priceSent(request: $request, under: '', decimals: $decimals);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::CATALOG, act: function () use ($principal, $id, $seen, $wanted): PlatformAdminAct {
            $done = $this->figures->price(principal: $principal, productId: $id, seen: $seen, wanted: $wanted);

            return new PlatformAdminAct(market: $done['market'], answer: $done['figures'], before: $done['before'], after: $done['after'], detail: ['product_id' => $id, 'currency' => $done['figures']['currency']]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Set how many there are of one of the platform\'s own products',
        description: 'The body is `stock`, `seen` (the stock that was read), `reason` (one of `reasons`), an optional `note`, and `variant` for a product with variants. The difference is written to the inventory ledger. When what stands is neither `seen` nor what is asked for, the answer is 409 `product_stock_changed` with `current`; a stock below what is held is refused with `held`.',
        idempotent: true,
    )]
    public function stock(Request $request, int $id): JsonResponse
    {
        $principal = $this->principal(request: $request);
        $market = $this->figures->read(principal: $principal, productId: $id)['market'];
        $wanted = PlatformAdminBody::count(request: $request, field: 'stock');
        $seen = PlatformAdminBody::count(request: $request, field: 'seen');
        $reason = PlatformAdminBody::oneOf(request: $request, field: 'reason', allowed: StockMovement::REASONS);
        $note = $request->filled('note') ? PlatformAdminBody::text(request: $request, field: 'note', limit: self::NOTE_LIMIT) : null;
        $variant = $request->filled('variant') ? PlatformAdminBody::text(request: $request, field: 'variant') : null;

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::CATALOG, act: function () use ($principal, $id, $variant, $seen, $wanted, $reason, $note): PlatformAdminAct {
            $done = $this->figures->stock(principal: $principal, productId: $id, variant: $variant, seen: $seen, wanted: $wanted, reason: $reason, note: $note);

            return new PlatformAdminAct(
                market: $done['market'],
                answer: $done['figures'],
                before: ['stock' => $done['before']],
                after: ['stock' => $done['after']],
                detail: ['product_id' => $id, 'reason' => $reason] + ($variant === null ? [] : ['variant' => $variant]),
            );
        });
    }

    /** @return array{price: string, discount: string, discount_type: string, variants: array<string, string>} */
    private function priceSent(Request $request, string $under, int $decimals): array
    {
        $type = PlatformAdminBody::oneOf(request: $request, field: $under . 'discount_type', allowed: PlatformProductFigures::DISCOUNT_TYPES);
        $variants = $request->input($under . 'variants', []);
        $expected = 'a list of `key` and `price`, one for each variant';

        if (!is_array($variants) || !array_is_list($variants)) {
            throw PlatformAdminApiException::invalidField(field: $under . 'variants', expected: $expected);
        }

        $prices = [];
        foreach ($variants as $place => $variant) {
            if (!is_array($variant) || !is_string($variant['key'] ?? null)) {
                throw PlatformAdminApiException::invalidField(field: $under . 'variants', expected: $expected);
            }
            $prices[$variant['key']] = PlatformAdminBody::amount(given: $variant['price'] ?? null, field: "{$under}variants.{$place}.price", decimals: $decimals);
        }

        return [
            'price' => PlatformAdminBody::amount(given: $request->input($under . 'price'), field: $under . 'price', decimals: $decimals),
            'discount' => PlatformAdminBody::amount(given: $request->input($under . 'discount'), field: $under . 'discount', decimals: $type === 'flat' ? $decimals : PlatformProductFigures::PERCENT_DECIMALS),
            'discount_type' => $type,
            'variants' => $prices,
        ];
    }
}
