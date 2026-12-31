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
 * The two doors at which a customer buys, the website and the app, work out prices in the name of who is signed in. While no wholesale prices are on it does nothing, and
 * nothing asks who is signed in before a price is worked out.
 */
final readonly class SellAtTheCustomersPrices
{
    public const APP = 'app';

    public function __construct(private WholesaleSettings $settings, private WholesaleBuyer $buyer, private WholesaleInAnAnswer $inAnAnswer)
    {
    }

    public function handle(Request $request, Closure $next, string $door = ''): Response
    {
        if (!$this->settings->areOn()) {
            return $next($request);
        }

        $isTheApp = $door === self::APP;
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
