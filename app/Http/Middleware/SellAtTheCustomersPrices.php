<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Wholesale\WholesaleBuyer;
use App\Services\Wholesale\WholesaleInAnAnswer;
use App\Services\Wholesale\WholesaleSettings;
use App\Utils\Helpers;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The two doors at which a customer buys, the website and the app, work out prices in the name of who is signed in. Nothing asks who that is before a price is worked
 * out, and nobody is asked at all while no wholesale prices are on.
 */
final readonly class SellAtTheCustomersPrices
{
    public const APP = 'app';

    public function __construct(private WholesaleSettings $settings, private WholesaleBuyer $buyer, private WholesaleInAnAnswer $inAnAnswer)
    {
    }

    public function handle(Request $request, Closure $next, string $door = ''): Response
    {
        $isTheApp = $door === self::APP;
        // An app that brings no token is asking for nobody. The website is asked who is signed in only once a price is worked out.
        if ($isTheApp && ($request->bearerToken() === null || !$this->settings->areOn())) {
            return $next($request);
        }

        $this->buyer->isWhoeverIsSignedIn(whoIsSignedIn: static function () use ($request, $isTheApp): ?int {
            $customer = $isTheApp ? auth('api')->user() : Helpers::getCustomerInformation($request);

            return $customer instanceof User ? (int) $customer->id : null;
        });
        $answer = $next($request);

        if ($isTheApp && $answer instanceof JsonResponse && $answer->isSuccessful()) {
            $this->inAnAnswer->addTo(answer: $answer);
        }

        return $answer;
    }
}
