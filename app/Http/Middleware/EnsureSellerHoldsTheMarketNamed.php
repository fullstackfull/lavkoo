<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\AccountsPerMarket;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * The narrower way in beside the gate over the whole shop ({@see EnsureSellerHoldsEveryMarket}, K-V2): an account to be paid into, or a paper, that NAMES a
 * market may be looked after by whoever holds that market. Everything else a request touches is the whole shop's, and the gate answers it as it always did.
 *
 * What it touches is the market the request names and the market of the row it is about, both: a row is not taken out of a market its owner does not hold by
 * naming one they do. With no table named, nothing but the gate is asked.
 *
 * The browser panel has no such gate while the setting is off. With it on the panel refuses what the seller app refuses, on the same acts.
 */
class EnsureSellerHoldsTheMarketNamed
{
    /** The number of the row a request is about, in its path or in its fields. */
    private const ROW = 'id';

    public function __construct(
        private readonly AccountsPerMarket $accounts,
        private readonly EnsureSellerHoldsEveryMarket $wholeShop,
    ) {
    }

    public function handle(Request $request, Closure $next, string $surface, ?string $table = null): Response
    {
        $onThePanel = $surface === 'panel';

        if ($onThePanel && !AccountsPerMarket::isOn()) {
            return $next($request);
        }

        if ($table !== null && AccountsPerMarket::areToldApartIn($table) && $this->holdsAllItTouches(request: $request, table: $table)) {
            return $next($request);
        }

        if (!$onThePanel) {
            return $this->wholeShop->handle($request, $next);
        }

        return $this->accounts->mayServeEveryMarket() ? $next($request) : $this->refusedOnThePanel(request: $request);
    }

    private function holdsAllItTouches(Request $request, string $table): bool
    {
        $row = $request->route(self::ROW) ?? $request->input(self::ROW);
        $touched = $request->has(AccountsPerMarket::FIELD) ? [$this->accounts->countryNamedIn($request)] : [];

        if ($row !== null) {
            $touched[] = DB::table($table)->where('id', $row)->value(AccountsPerMarket::COLUMN);
        } elseif ($touched === [] && !$request->isMethodSafe()) {
            $touched[] = null;
        }

        return $this->accounts->choices() !== []
            && array_filter($touched, fn (?string $country): bool => !$this->accounts->mayChange($country)) === [];
    }

    private function refusedOnThePanel(Request $request): Response
    {
        $message = translate('this_action_covers_every_market_of_the_shop_and_your_account_does_not');

        if ($request->expectsJson()) {
            return response()->json(['status' => false, 'message' => $message], 403);
        }

        ToastMagic::error($message);

        return redirect()->route('vendor.dashboard.index');
    }
}
