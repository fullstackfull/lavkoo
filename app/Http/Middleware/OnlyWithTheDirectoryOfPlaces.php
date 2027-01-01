<?php

namespace App\Http\Middleware;

use App\Services\Geography\GeographyPermissionService;
use App\Services\Geography\GeographySwitch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The pages of the directory of places are not there while it is switched off, and each asks for its own right. */
final readonly class OnlyWithTheDirectoryOfPlaces
{
    public function __construct(private GeographySwitch $switch, private GeographyPermissionService $rights)
    {
    }

    public function handle(Request $request, Closure $next, string $right = GeographyPermissionService::VIEW): Response
    {
        abort_unless($this->switch->isOn(), 404);
        abort_unless($this->rights->can($right), 403);

        return $next($request);
    }
}
