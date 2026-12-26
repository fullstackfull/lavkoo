<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Http\Controllers\Controller;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\MarketSelection;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminPresenter;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformAdminResponses;
use App\Services\PlatformAdmin\PlatformPagination;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the actions of daily management share (F-036, F-037): one market, the employee's own hand in the panel, and the act with its line in the audit.
 */
abstract class ManagementController extends Controller
{
    private const DEFAULT_PER_PAGE = 25;

    private const MAX_PER_PAGE = 50;

    public function __construct(
        private readonly MarketSelector $selector,
        private readonly PlatformPanelHand $hand,
        private readonly PlatformAdminActs $acts,
    ) {
    }

    protected function principal(Request $request): PlatformAdminPrincipal
    {
        return PlatformAdminPrincipal::fromRequest(request: $request);
    }

    /** @return list<string> the markets of this operator in which their own role holds the module */
    protected function marketsHolding(Request $request, string $module): array
    {
        return $this->hand->marketsHolding(request: $request, module: $module);
    }

    /** The caller as the roles of their countries leave them, for a row that several markets share: it is theirs where their own role holds the module in every one of those. */
    protected function principalHolding(Request $request, string $module): PlatformAdminPrincipal
    {
        return $this->principal(request: $request)->within(markets: $this->marketsHolding(request: $request, module: $module));
    }

    /** @throws PlatformAdminApiException when `market` names none, one that is not the operator's, or all of them */
    protected function market(Request $request): string
    {
        $selection = $this->selector->select(request: $request, principal: $this->principal(request: $request));

        return $selection->requested === MarketSelection::ALL ? throw PlatformAdminApiException::oneMarketOnly() : $selection->requested;
    }

    /**
     * @param Closure(): array<string, mixed>|Closure(): list<mixed> $read
     * @param array<string, mixed> $meta
     */
    protected function answer(Request $request, string $market, string $module, Closure $read, array $meta = []): JsonResponse
    {
        return PlatformAdminResponses::data(data: $this->hand->carry(request: $request, market: $market, module: $module, work: $read), meta: self::said(market: $market) + $meta);
    }

    /**
     * A page of rows, with what the page needs to offer next to them.
     *
     * @param Closure(PlatformPagination): array{total: int, ...} $read
     * @param array<string, mixed> $meta
     */
    protected function page(Request $request, string $market, string $module, string $rows, Closure $read, array $meta = []): JsonResponse
    {
        $pagination = PlatformPagination::fromRequest(request: $request, defaultPerPage: self::DEFAULT_PER_PAGE, maxPerPage: self::MAX_PER_PAGE);
        $page = $this->hand->carry(request: $request, market: $market, module: $module, work: static fn (): array => $read($pagination));

        return PlatformAdminResponses::data(data: $page[$rows], meta: self::said(market: $market) + [
            'page' => $pagination->page,
            'per_page' => $pagination->perPage,
            'total' => $page['total'],
            'has_more' => $pagination->offset() + $pagination->perPage < $page['total'],
        ] + $meta);
    }

    /** @param Closure(): PlatformAdminAct $act */
    protected function act(Request $request, string $market, string $module, Closure $act, bool $isPublishing = false): JsonResponse
    {
        return $this->hand->carry(
            request: $request,
            market: $market,
            module: $module,
            work: fn (): JsonResponse => $this->acts->carryOut(request: $request, act: $act),
            isPublishing: $isPublishing,
        );
    }

    /** @return array<string, mixed> */
    private static function said(string $market): array
    {
        return ['market' => $market, 'generated_at' => PlatformAdminPresenter::timestamp(moment: now())];
    }
}
