<?php

namespace App\Enums;

use App\Http\Middleware\SellerApiAuthMiddleware;
use App\Services\Marketplace\SellerPrincipal;

/** The staff member behind a manual ledger movement: the guard they are signed in under, which is also what the ledger records as the kind of actor. */
enum LedgerActor: string
{
    case Admin = 'admin';
    case Seller = 'seller';

    /**
     * Who is acting right now, as the ledger records them -- the kind of actor, and their id -- or null when nobody is.
     * Never a value the request sent.
     *
     * The seller app logs no guard in: it carries a token the middleware resolves to a principal, so every movement made
     * from the app recorded no actor at all. The principal is read here, and it names a staff member or an issued key as
     * what it is rather than as the shop ({@see SellerPrincipal::actorType()}) -- the same actor the audit trail records
     * for the same request, so one sale is not two different people in two tables.
     *
     * @return array{type: string, id: int|string}|null
     */
    public function signedIn(): ?array
    {
        $signedInId = auth($this->value)->id();

        if ($signedInId !== null) {
            return ['type' => $this->value, 'id' => $signedInId];
        }

        $principal = $this === self::Seller
            ? request()->attributes->get(SellerApiAuthMiddleware::PRINCIPAL)
            : null;

        return $principal instanceof SellerPrincipal
            ? ['type' => $principal->actorType(), 'id' => $principal->actorId()]
            : null;
    }
}
