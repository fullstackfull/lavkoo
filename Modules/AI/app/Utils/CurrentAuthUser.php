<?php

namespace Modules\AI\app\Utils;

use App\Http\Middleware\SellerApiAuthMiddleware;
use App\Services\Marketplace\SellerPrincipal;
use Illuminate\Support\Facades\Auth;

/**
 * Who asks for a text, told by the sign-in the address itself asks for and by nothing the request says. One browser may hold the sign-in of an employee and of a
 * seller at once: the address decides which of them asks.
 */
class CurrentAuthUser
{
    public const ADMIN = 'admin';

    public const SELLER = 'seller';

    public const CUSTOMER = 'customer';

    /** The middleware of the panels and the shop, each named as the guard it asks. */
    private const DOORS = [self::ADMIN, self::SELLER, self::CUSTOMER];

    public static function kind(): ?string
    {
        return self::signedIn()[0];
    }

    public static function id(): ?int
    {
        return self::model()?->id;
    }

    public static function model(): ?object
    {
        return self::signedIn()[1];
    }

    public static function isAdmin(): bool
    {
        return self::kind() === self::ADMIN;
    }

    public static function isCustomer(): bool
    {
        return self::kind() === self::CUSTOMER;
    }

    /** @return array{0: ?string, 1: ?object} */
    private static function signedIn(): array
    {
        $principal = request()->attributes->get(SellerApiAuthMiddleware::PRINCIPAL);
        if ($principal instanceof SellerPrincipal) {
            return [self::SELLER, $principal->seller];
        }

        $asked = array_intersect(self::DOORS, array_filter(request()->route()?->gatherMiddleware() ?? [], is_string(...)));
        foreach ($asked ?: self::DOORS as $guard) {
            if ($user = Auth::guard($guard)->user()) {
                return [$guard, $user];
            }
        }

        // What is left are the addresses of the customers' app, whose sign-in is the request's own.
        $user = $asked ? null : request()->user();

        return $user ? [self::CUSTOMER, $user] : [null, null];
    }
}
