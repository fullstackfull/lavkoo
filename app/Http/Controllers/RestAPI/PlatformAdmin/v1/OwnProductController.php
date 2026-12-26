<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformFormCheck;
use App\Services\PlatformAdmin\Management\PlatformOwnProducts;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use App\Services\PlatformAdmin\PlatformPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The platform's own products of one market, from the phone (F-036): list, read, a new one as a draft, its words, its pictures and whether customers see it. */
class OwnProductController extends ManagementController
{
    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformOwnProducts $products,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'One market\'s own products of the platform, newest first',
        description: 'For ONE market (`market`, required). `search` looks in the name and matches a code whole, `state` is `visible` or `hidden`. A seller\'s product is not in it, and neither is a price, a stock or a tax: what a product costs and how many there are is `own-products/{id}/figures`. `meta.categories` and `meta.locales` are what the form of a new product is drawn from.',
        idempotent: true,
    )]
    public function index(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $state = in_array($request->query('state'), PlatformOwnProducts::STATES, true) ? $request->query('state') : null;
        $search = is_string($request->query('search')) ? trim(mb_substr($request->query('search'), 0, 100)) : '';

        return $this->page(request: $request, market: $market, module: PlatformPanelHand::CATALOG, rows: 'products', read: fn (PlatformPagination $page): array => $this->products->ofMarket(
            market: $market,
            state: $state,
            search: $search === '' ? null : $search,
            offset: $page->offset(),
            limit: $page->perPage,
        ), meta: ['categories' => $this->products->categories(), 'locales' => $this->products->locales(), 'guide' => $this->products->guide()]);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'One of the platform\'s own products, with what may be edited of it',
        description: 'Its words in each language of the shop, its pictures and whether customers see it. The market is the product\'s own and is never sent.',
        idempotent: true,
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $product = $this->products->read(principal: $this->principal(request: $request), productId: $id);

        return $this->answer(request: $request, market: $product['market'], module: PlatformPanelHand::CATALOG, read: static fn (): array => $product);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Add one of the platform\'s own products as a draft',
        description: 'For ONE market (`market`, required), as a form with a `picture`. The body is `words` (one `name` and `description` for each language, the English name required), `code` and `category_id`. The product is stored HIDDEN, without a price and without stock: somebody at the panel finishes it, and nothing here can show it before it has a price.',
        idempotent: false,
    )]
    public function store(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principal(request: $request);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::CATALOG, act: function () use ($request, $market, $principal): PlatformAdminAct {
            $new = PlatformFormCheck::of(request: $request, rules: $this->products->rulesOfANewOne(market: $market));
            $product = $this->products->draft(principal: $principal, market: $market, new: $new, picture: $request->file('picture'));

            return new PlatformAdminAct(market: $market, answer: $product, before: ['state' => null, 'code' => null], after: ['state' => $product['state'], 'code' => $product['code']], detail: ['product_id' => $product['id']]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Rewrite the name or the description of one of the platform\'s own products',
        description: 'The body is `locale` and one of `name` and `description`, or both. Only that language changes. The audit names the fields and never the words.',
        idempotent: true,
    )]
    public function words(Request $request, int $id): JsonResponse
    {
        $principal = $this->principal(request: $request);
        $market = $this->products->read(principal: $principal, productId: $id)['market'];
        $locale = PlatformAdminBody::oneOf(request: $request, field: 'locale', allowed: $this->products->locales());
        $name = $request->has('name') ? PlatformAdminBody::text(request: $request, field: 'name', limit: PlatformOwnProducts::NAME_LIMIT) : null;
        $description = $request->has('description') ? PlatformAdminBody::text(request: $request, field: 'description', limit: PlatformOwnProducts::DESCRIPTION_LIMIT) : null;

        if ($name === null && $description === null) {
            throw PlatformAdminApiException::invalidField(field: 'name', expected: 'a name, a description, or both');
        }

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::CATALOG, act: function () use ($principal, $id, $locale, $name, $description): PlatformAdminAct {
            $done = $this->products->rewrite(principal: $principal, productId: $id, locale: $locale, name: $name, description: $description);

            return new PlatformAdminAct(
                market: $done['market'],
                answer: $done['product'],
                before: ['rewritten' => []],
                after: ['rewritten' => $done['fields']],
                detail: ['product_id' => $id, 'locale' => $locale],
            );
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Put a picture on one of the platform\'s own products',
        description: 'A form with a `picture` and `place`: `main` replaces the main picture, `gallery` adds one at the end. No picture is removed from here.',
        idempotent: false,
    )]
    public function picture(Request $request, int $id): JsonResponse
    {
        $principal = $this->principal(request: $request);
        $market = $this->products->read(principal: $principal, productId: $id)['market'];
        $place = PlatformAdminBody::oneOf(request: $request, field: 'place', allowed: ['main', 'gallery']);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::CATALOG, act: function () use ($request, $principal, $id, $place): PlatformAdminAct {
            PlatformFormCheck::of(request: $request, rules: ['picture' => PlatformOwnProducts::pictureRules(isRequired: true)]);
            $done = $this->products->picture(principal: $principal, productId: $id, picture: $request->file('picture'), isMain: $place === 'main');

            return new PlatformAdminAct(market: $done['market'], answer: $done['product'], before: [$place => $done['from']], after: [$place => $done['to']], detail: ['product_id' => $id]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Show one of the platform\'s own products to customers, or hide it',
        description: 'The body is `state`: `visible` or `hidden`. A product without a price, or that is not approved, is not shown.',
        idempotent: true,
    )]
    public function visibility(Request $request, int $id): JsonResponse
    {
        $principal = $this->principal(request: $request);
        $market = $this->products->read(principal: $principal, productId: $id)['market'];
        $state = PlatformAdminBody::oneOf(request: $request, field: 'state', allowed: PlatformOwnProducts::STATES);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::CATALOG, act: function () use ($principal, $id, $state): PlatformAdminAct {
            $done = $this->products->show(principal: $principal, productId: $id, isVisible: $state === 'visible');

            return new PlatformAdminAct(market: $done['market'], answer: $done['product'], before: ['state' => $done['from']], after: ['state' => $done['to']], detail: ['product_id' => $id]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Change how one of the platform\'s own products is filed',
        description: 'One or more of `code`, `category_id` (a main category), `unit` and `minimum_order_qty`, by the rules of the panel\'s own form. What is not sent stays as it is.',
        idempotent: true,
    )]
    public function details(Request $request, int $id): JsonResponse
    {
        $principal = $this->principal(request: $request);
        $market = $this->products->read(principal: $principal, productId: $id)['market'];

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::CATALOG, act: function () use ($request, $principal, $id): PlatformAdminAct {
            $details = PlatformFormCheck::of(request: $request, rules: $this->products->rulesOfTheDetails(principal: $principal, productId: $id));
            if ($details === []) {
                throw PlatformAdminApiException::invalidField(field: 'code', expected: 'one or more of: code, category_id, unit, minimum_order_qty');
            }
            $done = $this->products->file(principal: $principal, productId: $id, details: $details);

            return new PlatformAdminAct(market: $done['market'], answer: $done['product'], before: $done['before'], after: $done['after'], detail: ['product_id' => $id]);
        });
    }
}
