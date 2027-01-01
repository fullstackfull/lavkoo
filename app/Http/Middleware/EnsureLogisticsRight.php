<?php

namespace App\Http\Middleware;

use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Fulfillment\Centre\LogisticsRights;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Asks for the right of a step with the shipping companies. A route that names its rights asks for any one of them, always; a route that names none is a page
 * that stood before, and {@see LogisticsRights::neededFor()} says what it asks for and whether it does.
 */
final readonly class EnsureLogisticsRight
{
    public function __construct(private LogisticsRights $rights)
    {
    }

    /** The middleware string of a route open to whoever holds any one of these rights. */
    public static function for(LogisticsRight ...$rights): string
    {
        return self::class . ':' . implode(',', array_column($rights, 'value'));
    }

    public function handle(Request $request, Closure $next, string ...$named): Response
    {
        $may = $named === []
            ? collect($this->rights->neededFor(request: $request))->every(fn (LogisticsRight $right): bool => $this->rights->may(right: $right))
            : collect($named)->contains(fn (string $right): bool => $this->rights->may(right: LogisticsRight::from($right)));
        if ($may) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            abort(403, translate('this_step_with_a_shipping_company_was_not_given_to_your_role'));
        }
        ToastMagic::error(translate('this_step_with_a_shipping_company_was_not_given_to_your_role'));

        return redirect()->route('admin.fulfillment-providers.index');
    }
}
