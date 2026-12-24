<?php

namespace App\Http\Middleware;

use App\Exceptions\PlatformAdminApiException;
use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through to an action of a higher LEVEL of the platform admin API only when the grant is at that level (`platform_admin_level:2`).
 *
 * The level and the capability are two different questions and both are asked. The capability says WHICH part of the API an operator holds; the level
 * says which CLASS of act they may make in it. Reading only the capability would mean that adding a daily-operations key to a monitoring grant turned a
 * monitor into an operator, and reading only the level would mean that an operator at level 2 held every level-2 action there will ever be. So a
 * level-2 route carries both, and the capability of such a route is never given by default.
 *
 * **A level this build does not implement is REFUSED here, not treated as a higher one.** The test is membership of
 * {@see PlatformAdminGrant::LEVELS_THAT_MAY_BE_GRANTED} and then whether the level is at least the one asked for -- not `>=` alone. A row carrying
 * level 3 cannot be made by the console or the service, so one exists only where somebody wrote it straight into the table (a restored dump, a SQL
 * client), and such a row buying the daily operations of level 2 would be a grant nobody decided. `LevelsTwoAndThreeAreNotBuiltTest` holds exactly
 * that: a level the build does not implement opens nothing at all, and the day level 3 is authorised it goes in that list and this middleware needs no
 * change.
 *
 * It runs after the CAPABILITY and before the step-up, which is the order the route file sets and explains. The capability first, because an operator
 * who does not hold the key is told which key they lack -- an answer they can act on -- and because every walk of this API's capabilities then keeps
 * meaning what it meant. This gate then refuses the operator who DOES hold the key and is not of the class, which is the case the owner's decision is
 * about: a daily-operations key added to a monitoring grant does not make a monitor an operator. The step-up last, so nobody proves a second factor for
 * an act they may not make at any freshness.
 *
 * The answer is a 403 of its own: the token is good, the grant is good and the key is held; what is missing is the class.
 */
class EnsurePlatformAdminLevel
{
    public function handle(Request $request, Closure $next, string $level): Response
    {
        $asked = (int) $level;
        $held = PlatformAdminPrincipal::fromRequest(request: $request)->level();

        if (!in_array($held, PlatformAdminGrant::LEVELS_THAT_MAY_BE_GRANTED, true) || $held < $asked) {
            throw PlatformAdminApiException::levelNotAllowed(asked: $asked, held: $held);
        }

        return $next($request);
    }
}
