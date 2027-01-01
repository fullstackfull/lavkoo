<?php

namespace App\Http\Middleware;

use App\Services\Geography\Matching\CarrierPlacesSwitch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The places of the carriers are not there while their switch is off. */
final readonly class OnlyWhileThePlacesAreWorkedWith
{
    public function __construct(private CarrierPlacesSwitch $switch)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->switch->isOn(), 404);

        return $next($request);
    }
}
